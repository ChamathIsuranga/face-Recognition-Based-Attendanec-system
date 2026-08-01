<?php
session_start();
include("../config/db.php");

// Security: Check if admin or supervisor
if (!isset($_SESSION['role']) || ($_SESSION['role'] != "admin" && $_SESSION['role'] != "supervisor")) {
    die("<div style='color:white; background:red; padding:20px; text-align:center;'>Access Denied: Admin or Supervisor Privileges Required.</div>");
}

$message = "";
$statusClass = "";

if (isset($_POST['add'])) {

    // Sanitize inputs
    $emp_code   = mysqli_real_escape_string($conn, $_POST['employee_code']);
    $name       = mysqli_real_escape_string($conn, $_POST['name']);
    $dept_id    = mysqli_real_escape_string($conn, $_POST['department_id']);
    $designation = mysqli_real_escape_string($conn, $_POST['designation']);
    $email      = mysqli_real_escape_string($conn, $_POST['email']);
    $phone      = mysqli_real_escape_string($conn, $_POST['phone']);
    $password   = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $role       = mysqli_real_escape_string($conn, $_POST['role']);
    $responsible_admin_id = mysqli_real_escape_string($conn, $_POST['responsible_admin_id']);

    // Check duplicates
    $check = mysqli_query($conn, "SELECT id FROM employees WHERE email='$email' OR employee_code='$emp_code' LIMIT 1");

    // Get department name from ID
    $deptResult = mysqli_query($conn, "SELECT department_name FROM departments WHERE id='$dept_id'");
    if ($deptResult && mysqli_num_rows($deptResult) > 0) {
        $deptRow = mysqli_fetch_assoc($deptResult);
        $dept_name = $deptRow['department_name'];
    } else {
        $dept_name = "Unknown";
    }

    if (mysqli_num_rows($check) > 0) {
        $message = "Error: Employee or Email already exists!";
        $statusClass = "alert-danger";
    } else {
        // 1️⃣ Insert into employees (NO role here)
        $empQuery = "INSERT INTO employees 
        (employee_code, name, department_id, designation, email, phone, responsible_admin_id) 
        VALUES 
        ('$emp_code', '$name', '$dept_id', '$designation', '$email', '$phone', " . (empty($responsible_admin_id) ? "NULL" : "'$responsible_admin_id'") . ")";

        if (mysqli_query($conn, $empQuery)) {
            $emp_id = mysqli_insert_id($conn);

            // Initialize leave balance (20 total, 0 used)
            mysqli_query($conn, "INSERT INTO leave_balance (user_id, total_leaves, used_leaves) VALUES ('$emp_id', 20, 0)");

            // 2️⃣ Insert into users (WITH password & role)
            $userQuery = "INSERT INTO users 
            (employee_code, name, email, password, role, phone, department) 
            VALUES 
            ('$emp_code', '$name', '$email', '$password', '$role', '$phone', '$dept_name')";

            if (mysqli_query($conn, $userQuery)) {
                $message = "Employee '$name' added successfully!";
                $statusClass = "alert-success";
            } else {
                $message = "User insert error: " . mysqli_error($conn);
                $statusClass = "alert-danger";
            }

        } else {
            $message = "Employee insert error: " . mysqli_error($conn);
            $statusClass = "alert-danger";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EMS Admin | Add Employee</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-navy: #001f3f;
            --secondary-blue: #1e3c72;
        }
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, var(--primary-navy) 0%, var(--secondary-blue) 100%);
            min-height: 100vh;
            padding: 40px 0;
        }
        .admin-card {
            background: #ffffff;
            border: none;
            border-radius: 1.5rem;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.5);
        }
        .card-header-custom {
            background: #f8f9fa;
            border-bottom: 1px solid #eee;
            padding: 1.5rem;
            border-radius: 1.5rem 1.5rem 0 0;
        }
        .form-label {
            font-size: 0.85rem;
            font-weight: 600;
            color: #555;
            margin-bottom: 5px;
        }
        .form-control, .form-select {
            border-radius: 0.5rem;
            padding: 0.6rem 1rem;
            border: 1px solid #ddd;
        }
        .btn-add {
            background: var(--secondary-blue);
            border: none;
            padding: 0.8rem;
            font-weight: 600;
            color: white;
            transition: 0.3s;
        }
        .btn-add:hover {
            background: #00d2ff;
            color: #001f3f;
            transform: translateY(-2px);
        }
    </style>
</head>
<body>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            
            <div class="card admin-card">
                <div class="card-header-custom text-center">
                    <span style="font-size: 2.5rem;">👷‍♂️</span>
                    <h3 class="fw-bold mb-0">Add New Employee</h3>
                    <p class="text-muted small mb-0">System Administration Panel</p>
                </div>

                <div class="card-body p-4">
                    <?php if ($message): ?>
                        <div class="alert <?= $statusClass ?> py-2 text-center border-0 mb-4"><?= $message ?></div>
                    <?php endif; ?>

                    <form method="POST">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Employee ID / Code</label>
                                <input type="text" name="employee_code" class="form-control" placeholder="EMP-1001" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Full Name</label>
                                <input type="text" name="name" class="form-control" placeholder="Chamath Isuranga" required>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Department ID</label>
                                <select name="department_id" class="form-select" required>
                                 <option value="">Select Department</option>
                                 <option value="1" >IT</option>
                                 <option value="2" >HR</option>
                                 <option value="3" >Finance</option>
                                 <option value="4" >Support</option>

                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Designation</label>
                                <input type="text" name="designation" class="form-control" placeholder="Software Engineer" required>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Work Email</label>
                                <input type="email" name="email" class="form-control" placeholder="Chamath@gmail.com" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Phone Number</label>
                                <input type="text" name="phone" class="form-control" placeholder="+94 70 0000 000" required>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Account Password</label>
                                <input type="password" name="password" class="form-control" placeholder="••••••••" required>
                            </div>
                            <div class="col-md-6 mb-4">
                                <label class="form-label">System Role</label>
                                <select name="role" class="form-select" required>
                                    <option value="employee">Regular Employee</option>
                                    <option value="manager">Department Manager</option>
                                    <option value="admin">System Administrator</option>
                                    <option value="supervisor">Supervisor</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-4">
                                <label class="form-label">Supervisor</label>
                                <select name="responsible_admin_id" class="form-select" required>
                                    <option value="">Select Supervisor</option>
                                    <?php
                                    $admins_res = mysqli_query($conn, "SELECT id, name, role FROM users WHERE role IN ('supervisor', 'admin')");
                                    while ($adm = mysqli_fetch_assoc($admins_res)) {
                                        echo "<option value='{$adm['id']}'>" . htmlspecialchars($adm['name']) . " (" . ucfirst($adm['role']) . ")</option>";
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>

                        <div class="d-grid gap-2">
                            <button type="submit" name="add" class="btn btn-add shadow-sm">
                                Register Employee into System
                            </button>
                            <a href="dashboard.php" class="btn btn-light btn-sm text-muted">Cancel and Back to Dashboard</a>
                        </div>
                    </form>
                </div>
            </div>

            <p class="text-center text-white-50 mt-4 small">
                Authorized Admin Session &bull; EMS Secure Portal
            </p>
            
        </div>
    </div>
</div>

</body>
</html>