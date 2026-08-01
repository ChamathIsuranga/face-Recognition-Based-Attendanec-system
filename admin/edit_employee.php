<?php
session_start();
include("../config/db.php");

/* =========================
   SECURITY CHECK
========================= */
if (!isset($_SESSION['role']) || ($_SESSION['role'] != "admin" && $_SESSION['role'] != "manager" && $_SESSION['role'] != "supervisor")) {
    header("Location: ../index.php");
    exit();
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$message = "";
$statusClass = "";

// Fetch employee details
$emp_query = mysqli_query($conn, "SELECT * FROM employees WHERE id='$id' LIMIT 1");
$employee = mysqli_fetch_assoc($emp_query);

if (!$employee) {
    $_SESSION['employee_action_msg'] = "Employee record not found.";
    $_SESSION['employee_action_status_class'] = "alert-danger";
    header("Location: manage_employees.php");
    exit();
}

if (($_SESSION['role'] == 'supervisor' || isset($_SESSION['supervisor_mode'])) && $employee['responsible_admin_id'] != $_SESSION['user_id']) {
    $_SESSION['employee_action_msg'] = "Access Denied: You are not responsible for this employee.";
    $_SESSION['employee_action_status_class'] = "alert-danger";
    header("Location: manage_employees.php");
    exit();
}

$emp_code = $employee['employee_code'];

// Fetch corresponding user credentials details (linked by employee_code)
$user_query = mysqli_query($conn, "SELECT * FROM users WHERE employee_code='$emp_code' LIMIT 1");
$user = mysqli_fetch_assoc($user_query);

/* =========================
   HANDLE UPDATE SUBMISSION
========================= */
if (isset($_POST['update'])) {
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $dept_id = mysqli_real_escape_string($conn, $_POST['department_id']);
    $designation = mysqli_real_escape_string($conn, $_POST['designation']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $phone = mysqli_real_escape_string($conn, $_POST['phone']);
    $role = mysqli_real_escape_string($conn, $_POST['role']);
    $new_password = $_POST['password'];
    $responsible_admin_id = mysqli_real_escape_string($conn, $_POST['responsible_admin_id']);

    // Get department name
    $deptResult = mysqli_query($conn, "SELECT department_name FROM departments WHERE id='$dept_id' LIMIT 1");
    $deptRow = mysqli_fetch_assoc($deptResult);
    $dept_name = $deptRow ? $deptRow['department_name'] : "Unknown";

    // 1. Update employees table
    $updateEmp = mysqli_query($conn, "
        UPDATE employees 
        SET name='$name', department_id='$dept_id', designation='$designation', email='$email', phone='$phone', responsible_admin_id=" . (empty($responsible_admin_id) ? "NULL" : "'$responsible_admin_id'") . " 
        WHERE id='$id'
    ");

    if ($updateEmp) {
        // 2. Update users table (using employee_code)
        if ($user) {
            $user_update_sql = "
                UPDATE users 
                SET name='$name', email='$email', phone='$phone', role='$role', department='$dept_name'
            ";
            
            // If password is changed, include it
            if (!empty($new_password)) {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $user_update_sql .= ", password='$hashed_password'";
            }
            
            $user_update_sql .= " WHERE employee_code='$emp_code'";
            $updateUser = mysqli_query($conn, $user_update_sql);
        } else {
            // If user doesn't exist, create it
            $hashed_password = password_hash(!empty($new_password) ? $new_password : "123456", PASSWORD_DEFAULT);
            $user_insert_sql = "
                INSERT INTO users (employee_code, name, email, password, role, phone, department) 
                VALUES ('$emp_code', '$name', '$email', '$hashed_password', '$role', '$phone', '$dept_name')
            ";
            $updateUser = mysqli_query($conn, $user_insert_sql);
        }

        if ($updateUser) {
            $_SESSION['employee_action_msg'] = "Employee '$name' updated successfully.";
            $_SESSION['employee_action_status_class'] = "alert-success";
            header("Location: manage_employees.php");
            exit();
        } else {
            $message = "User update error: " . mysqli_error($conn);
            $statusClass = "alert-danger";
        }
    } else {
        $message = "Employee update error: " . mysqli_error($conn);
        $statusClass = "alert-danger";
    }

    // Reload info
    $emp_query = mysqli_query($conn, "SELECT * FROM employees WHERE id='$id' LIMIT 1");
    $employee = mysqli_fetch_assoc($emp_query);
    $user_query = mysqli_query($conn, "SELECT * FROM users WHERE employee_code='$emp_code' LIMIT 1");
    $user = mysqli_fetch_assoc($user_query);
}

// Fetch departments for dropdown
$depts = mysqli_query($conn, "SELECT * FROM departments");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Edit Employee | Admin Panel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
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
            text-align: center;
        }
        .form-label {
            font-size: 0.85rem;
            font-weight: 600;
            color: #555;
            margin-bottom: 5px;
        }
        .btn-update {
            background: var(--secondary-blue);
            border: none;
            padding: 0.8rem;
            font-weight: 600;
            color: white;
            transition: 0.3s;
        }
        .btn-update:hover {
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
                    <div class="card-header-custom">
                        <span style="font-size: 2.5rem;">👤</span>
                        <h3 class="fw-bold mb-0">Edit Employee Details</h3>
                        <p class="text-muted small mb-0">Employee Code: <?= htmlspecialchars($emp_code) ?></p>
                    </div>

                    <div class="card-body p-4">
                        <?php if ($message): ?>
                            <div class="alert <?= $statusClass ?> py-2 text-center border-0 mb-4"><?= $message ?></div>
                        <?php endif; ?>

                        <form method="POST">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Employee ID / Code (Read Only)</label>
                                    <input type="text" class="form-control" value="<?= htmlspecialchars($employee['employee_code']) ?>" readonly disabled>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Full Name</label>
                                    <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($employee['name']) ?>" required>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Department</label>
                                    <select name="department_id" class="form-select" required>
                                        <option value="">Select Department</option>
                                        <?php while ($d = mysqli_fetch_assoc($depts)): ?>
                                            <option value="<?= $d['id'] ?>" <?= ($employee['department_id'] == $d['id']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($d['department_name']) ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Designation</label>
                                    <input type="text" name="designation" class="form-control" value="<?= htmlspecialchars($employee['designation']) ?>" required>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Work Email</label>
                                    <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($employee['email']) ?>" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Phone Number</label>
                                    <input type="text" name="phone" class="form-control" value="<?= htmlspecialchars($employee['phone']) ?>" required>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">System Role</label>
                                    <select name="role" class="form-select" required>
                                        <option value="employee" <?= ($user && $user['role'] == 'employee') ? 'selected' : '' ?>>Regular Employee</option>
                                        <option value="manager" <?= ($user && $user['role'] == 'manager') ? 'selected' : '' ?>>Department Manager</option>
                                        <option value="admin" <?= ($user && $user['role'] == 'admin') ? 'selected' : '' ?>>System Administrator</option>
                                        <option value="supervisor" <?= ($user && $user['role'] == 'supervisor') ? 'selected' : '' ?>>Supervisor</option>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Supervisor</label>
                                    <select name="responsible_admin_id" class="form-select" required>
                                        <option value="">Select Supervisor</option>
                                        <?php 
                                        $admins_res = mysqli_query($conn, "SELECT id, name, role FROM users WHERE role IN ('supervisor', 'admin')");
                                        while ($adm = mysqli_fetch_assoc($admins_res)): 
                                        ?>
                                            <option value="<?= $adm['id'] ?>" <?= ($employee['responsible_admin_id'] == $adm['id']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($adm['name']) ?> (<?= ucfirst($adm['role']) ?>)
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-4">
                                    <label class="form-label">Change Password (Leave blank to keep current)</label>
                                    <input type="password" name="password" class="form-control" placeholder="••••••••">
                                </div>
                            </div>

                            <div class="d-grid gap-2">
                                <button type="submit" name="update" class="btn btn-update shadow-sm">Save Changes</button>
                                <a href="manage_employees.php" class="btn btn-light btn-sm text-muted">Cancel and Back</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
