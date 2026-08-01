from flask import Flask, request, jsonify
import os
import cv2
import numpy as np
from datetime import datetime
import mysql.connector
from flask_cors import CORS
from insightface.app import FaceAnalysis
from numpy.linalg import norm

app = Flask(__name__)
CORS(app)

UPLOAD_FOLDER = "uploads"

if not os.path.exists(UPLOAD_FOLDER):
    os.makedirs(UPLOAD_FOLDER)

# -----------------------------
# Database Config
# -----------------------------
DB_CONFIG = {
    "host": "localhost",
    "user": "root",
    "password": "",
    "database": "face_attendance2"
}

def get_db_connection():
    return mysql.connector.connect(**DB_CONFIG)

# -----------------------------
# InsightFace Model
# -----------------------------
face_app = FaceAnalysis(name="buffalo_l")
face_app.prepare(ctx_id=0)

# -----------------------------
# Cosine Similarity
# -----------------------------
def cosine_similarity(a, b):
    return np.dot(a, b) / (norm(a) * norm(b))


@app.route('/')
def home():
    return "Employee Face Attendance Backend Running"


# --------------------------------------------------
# Initialize Face Table
# --------------------------------------------------
@app.route('/init_face_table')
def init_face_table():

    conn = get_db_connection()
    cursor = conn.cursor()

    cursor.execute("""
    CREATE TABLE IF NOT EXISTS employee_face (
        id INT AUTO_INCREMENT PRIMARY KEY,
        employee_id INT,
        face_encoding LONGBLOB,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (employee_id) REFERENCES employees(id)
    )
    """)

    conn.commit()
    conn.close()

    return "Face table ready"


# --------------------------------------------------
# Register Face
# --------------------------------------------------
@app.route('/register', methods=['POST'])
def register():

    try:
        employee_code = request.form['employee_code']
        file = request.files['image']

        conn = get_db_connection()
        cursor = conn.cursor(dictionary=True)

        cursor.execute(
            "SELECT * FROM employees WHERE employee_code=%s",
            (employee_code,)
        )

        employee = cursor.fetchone()

        if not employee:
            return jsonify({
                "status": "error",
                "message": "Employee not found"
            })

        employee_id = employee['id']

        image_path = os.path.join(UPLOAD_FOLDER, file.filename)
        file.save(image_path)

        img = cv2.imread(image_path)
        faces = face_app.get(img)

        if len(faces) != 1:
            return jsonify({
                "status": "error",
                "message": "Upload image with exactly one face"
            })

        embedding = faces[0].embedding

        cursor.execute(
            "INSERT INTO employee_face(employee_id,face_encoding) VALUES(%s,%s)",
            (employee_id, embedding.tobytes())
        )

        cursor.execute(
            "UPDATE employees SET face_registered=1 WHERE id=%s",
            (employee_id,)
        )

        conn.commit()
        conn.close()

        return jsonify({
            "status": "success",
            "message": "Face registered successfully"
        })

    except Exception as e:
        return jsonify({"status": "error", "message": str(e)})


# --------------------------------------------------
# Recognize Face & Smart Attendance
# --------------------------------------------------
@app.route('/recognize', methods=['POST'])
def recognize():

    try:
        file = request.files['image']
        device = request.form.get('device', 'mobile')

        image_path = os.path.join(UPLOAD_FOLDER, file.filename)
        file.save(image_path)

        img = cv2.imread(image_path)
        faces = face_app.get(img)

        if len(faces) != 1:
            return jsonify({
                "status": "error",
                "message": "Exactly one face required"
            })

        face_encoding = faces[0].embedding

        conn = get_db_connection()
        cursor = conn.cursor(dictionary=True)

        cursor.execute("""
        SELECT employees.id,
               employees.name,
               employees.employee_code,
               employee_face.face_encoding
        FROM employee_face
        JOIN employees ON employee_face.employee_id = employees.id
        """)

        employees = cursor.fetchall()

        if len(employees) == 0:
            return jsonify({
                "status": "error",
                "message": "No registered faces"
            })

        best_score = 0
        best_employee = None

        for emp in employees:
            db_encoding = np.frombuffer(emp['face_encoding'], dtype=np.float32)
            score = cosine_similarity(db_encoding, face_encoding)

            if score > best_score:
                best_score = score
                best_employee = emp

        THRESHOLD = 0.5

        if best_score < THRESHOLD:
            return jsonify({
                "status": "error",
                "message": "Face not recognized"
            })

        employee_id = best_employee['id']
        name = best_employee['name']

        now = datetime.now()
        today = now.date()
        current_time = now.time()
        cutoff_time = datetime.strptime("16:00:00", "%H:%M:%S").time()

        # Check today's attendance
        cursor.execute(
            "SELECT * FROM attendance WHERE employee_id=%s AND date=%s",
            (employee_id, today)
        )

        existing = cursor.fetchone()

        # -----------------------------------
        # EXISTING RECORD LOGIC
        # -----------------------------------
        if existing:

            check_in = existing['check_in_time']
            check_out = existing['check_out_time']

            # Case 1: Already completed
            if check_in and check_out:
                conn.close()
                return jsonify({
                    "status": "already_marked",
                    "message": "Attendance already completed for today",
                    "employeeName": name
                })

            # Case 2: Before 4PM → block
            if check_in and not check_out and current_time < cutoff_time:
                conn.close()
                return jsonify({
                    "status": "already_marked",
                    "message": "Check-in already done. Come after 4 PM for check-out",
                    "employeeName": name
                })

            # Case 3: After 4PM → allow checkout
            if check_in and not check_out and current_time >= cutoff_time:

                cursor.execute(
                    "UPDATE attendance SET check_out_time=%s WHERE id=%s",
                    (now.strftime("%H:%M:%S"), existing['id'])
                )

                conn.commit()
                conn.close()

                return jsonify({
                    "status": "success",
                    "message": "Check-out marked",
                    "employeeName": name
                })

        # -----------------------------------
        # NEW CHECK-IN
        # -----------------------------------
        # Determine status (late vs present)
        # Shift start cutoff is 09:00:00 AM
        late_time = datetime.strptime("09:00:00", "%H:%M:%S").time()
        status = "late" if current_time > late_time else "present"

        cursor.execute("""
        INSERT INTO attendance(
            employee_id,
            date,
            check_in_time,
            status,
            device,
            created_at
        ) VALUES(%s,%s,%s,%s,%s,NOW())
        """,
        (
            employee_id,
            today,
            now.strftime("%H:%M:%S"),
            status,
            device
        ))

        # Create notifications for late check-in
        if status == "late":
            # 1. Notify Employee
            cursor.execute("SELECT id FROM users WHERE employee_code = %s LIMIT 1", (best_employee['employee_code'],))
            emp_user = cursor.fetchone()
            if emp_user:
                emp_user_id = emp_user['id']
                cursor.execute("""
                    INSERT INTO notifications (user_id, title, message, link, is_read, created_at)
                    VALUES (%s, %s, %s, %s, 0, NOW())
                """, (
                    emp_user_id,
                    "Late Attendance",
                    f"You checked in late today at {now.strftime('%H:%M:%S')}.",
                    "attendance_history.php"
                ))

            # 2. Notify Supervisor / Admins
            cursor.execute("SELECT responsible_admin_id FROM employees WHERE id = %s LIMIT 1", (employee_id,))
            emp_info = cursor.fetchone()
            if emp_info:
                supervisor_id = emp_info['responsible_admin_id']
                title = "Employee Checked In Late"
                msg = f"{name} ({best_employee['employee_code']}) checked in late at {now.strftime('%H:%M:%S')}."
                link = "late_attendance_details.php"
                if supervisor_id:
                    cursor.execute("""
                        INSERT INTO notifications (user_id, title, message, link, is_read, created_at)
                        VALUES (%s, %s, %s, %s, 0, NOW())
                    """, (supervisor_id, title, msg, link))
                else:
                    # Notify all admins and managers
                    cursor.execute("SELECT id FROM users WHERE role IN ('admin', 'manager')")
                    admin_users = cursor.fetchall()
                    for admin in admin_users:
                        cursor.execute("""
                            INSERT INTO notifications (user_id, title, message, link, is_read, created_at)
                            VALUES (%s, %s, %s, %s, 0, NOW())
                        """, (admin['id'], title, msg, link))

        conn.commit()
        conn.close()

        return jsonify({
            "status": "success",
            "message": "Check-in marked",
            "employeeName": name
        })

    except Exception as e:
        return jsonify({"status": "error", "message": str(e)})


# --------------------------------------------------
# View Attendance
# --------------------------------------------------
@app.route('/view_attendance')
def view_attendance():

    conn = get_db_connection()
    cursor = conn.cursor(dictionary=True)

    cursor.execute("""
    SELECT 
        employees.employee_code,
        employees.name,
        attendance.date,
        attendance.check_in_time,
        attendance.check_out_time,
        attendance.status,
        attendance.device
    FROM attendance
    JOIN employees
    ON attendance.employee_id = employees.id
    ORDER BY attendance.date DESC
    """)

    records = cursor.fetchall()

    conn.close()

    return jsonify(records)


# --------------------------------------------------
# RUN SERVER
# --------------------------------------------------
if __name__ == '__main__':
    app.run(host='0.0.0.0', port=5000, debug=True)