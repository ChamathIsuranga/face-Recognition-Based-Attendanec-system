<?php
session_start();
include("../config/db.php");

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] != "admin" && $_SESSION['role'] != "manager" && $_SESSION['role'] != "supervisor")) {
    header("Location: ../admin/dashboard.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Get user data
$user_query = mysqli_query($conn, "SELECT * FROM users WHERE id='$user_id' LIMIT 1");
$user_data = mysqli_fetch_assoc($user_query);
$name = $user_data['name'] ?? 'Admin';
$employee_code = $user_data['employee_code'] ?? '';

// If employee_code is empty, generate one
if (empty($employee_code)) {
    $employee_code = "EMP-ADM" . $user_id;
    mysqli_query($conn, "UPDATE users SET employee_code='$employee_code' WHERE id='$user_id'");
}

// Ensure entry in employees table
$emp_query = mysqli_query($conn, "SELECT * FROM employees WHERE employee_code='$employee_code' LIMIT 1");
if (mysqli_num_rows($emp_query) == 0) {
    $email = $user_data['email'];
    $phone = $user_data['phone'] ?? '';
    mysqli_query($conn, "INSERT INTO employees (employee_code, name, email, phone, face_registered) VALUES ('$employee_code', '$name', '$email', '$phone', 0)");
    $emp_data = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM employees WHERE employee_code='$employee_code' LIMIT 1"));
} else {
    $emp_data = mysqli_fetch_assoc($emp_query);
}

$emp_id = $emp_data['id'];

// Put employee_code in session so that sub-pages can access it
$_SESSION['employee_code'] = $employee_code;

// Ensure entry in leave_balance table
$leave_query = mysqli_query($conn, "SELECT * FROM leave_balance WHERE user_id='$emp_id' LIMIT 1");
if (mysqli_num_rows($leave_query) == 0) {
    mysqli_query($conn, "INSERT INTO leave_balance (user_id, total_leaves, used_leaves) VALUES ('$emp_id', 20, 0)");
    $leave_data = ['total_leaves' => 20, 'used_leaves' => 0];
} else {
    $leave_data = mysqli_fetch_assoc($leave_query);
}

$total_leaves = $leave_data['total_leaves'] ?? 20;
$used_leaves  = $leave_data['used_leaves'] ?? 0;
$remaining = $total_leaves - $used_leaves;
if ($remaining < 0) $remaining = 0;

// Get attendance count based on employee_code
$attendance = mysqli_query($conn,
    "SELECT COUNT(*) AS total
     FROM attendance
     WHERE employee_code='$employee_code'"
);
$attendance_data = mysqli_fetch_assoc($attendance);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary-navy: #001f3f;
            --secondary-blue: #1e3c72;
            --bg-light: #f8fbff;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg-light);
            margin: 0;
        }

        /* Hero Section */
        .header-gradient {
            background: linear-gradient(135deg, var(--primary-navy) 0%, var(--secondary-blue) 100%);
            color: white;
            padding: 4rem 0 6rem 0;
            margin-bottom: -4rem;
        }

        .dashboard-card {
            background: white;
            border: none;
            border-radius: 1.25rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
            transition: transform 0.3s ease;
        }

        .dashboard-card:hover {
            transform: translateY(-5px);
        }

        .id-badge {
            background: rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(5px);
            padding: 5px 15px;
            border-radius: 50px;
            font-size: 0.85rem;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .stat-value {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary-navy);
        }

        .btn-custom {
            border-radius: 0.75rem;
            padding: 0.8rem 1.2rem;
            font-weight: 600;
            transition: 0.3s;
        }

        .action-grid .btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
    </style>
</head>

<body>

<div class="header-gradient text-center">
    <div class="container">
        <h1 class="fw-bold">Welcome, <?php echo htmlspecialchars($name); ?>!</h1>
        <div class="d-inline-block id-badge mt-2">
            Employee ID: <?php echo $emp_id; ?>
        </div>
    </div>
</div>

<div class="container mb-5">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            
            <div class="row g-4 mb-5">
                <div class="col-md-6">
                    <div class="card dashboard-card text-center p-4">
                        <div class="card-body">
                            <h5 class="text-muted text-uppercase small fw-bold mb-3">Total Attendance</h5>
                            <div class="stat-value"><?php echo $attendance_data['total'] ?? 0; ?></div>
                            <p class="mb-0 text-secondary">Present days recorded</p>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="card dashboard-card text-center p-4">
                        <div class="card-body">
                            <h5 class="text-muted text-uppercase small fw-bold mb-3">Remaining Leaves</h5>
                            <div class="stat-value text-primary"><?php echo $remaining; ?></div>
                            <p class="mb-0 text-secondary">Available leave balance</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card dashboard-card p-4">
                <div class="card-body">
                    <h4 class="fw-bold mb-4">Quick Actions</h4>
                    <div class="row g-3 action-grid">
                        <div class="col-sm-6 col-md-3">
                            <a href="attendance_history.php" class="btn btn-primary btn-custom w-100 shadow-sm">
                                📊 History
                            </a>
                        </div>
                        <div class="col-sm-6 col-md-3">
                            <a href="profile.php" class="btn btn-info btn-custom w-100 text-white shadow-sm">
                                👤 Profile
                            </a>
                        </div>
                        <div class="col-sm-6 col-md-3">
                            <a href="apply_leave.php" class="btn btn-warning btn-custom w-100 text-white shadow-sm">
                                📝 Leave
                            </a>
                        </div>
                        <div class="col-sm-6 col-md-3">
                            <a href="dashboard.php" class="btn btn-danger btn-custom w-100 shadow-sm">
                                🚪 Back To Admin PAnel
                            </a>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<footer class="text-center text-muted py-4 small">
    &copy; <?php echo date('Y'); ?> EMS Attendance Portal • All Rights Reserved
</footer>

</body>
</html>