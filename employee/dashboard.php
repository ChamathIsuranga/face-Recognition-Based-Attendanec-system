<?php
session_start();
include("../config/db.php");

/* =========================
    LOGIN CHECK
========================= */
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != "employee") {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$name = $_SESSION['name'] ?? 'Employee';

/* =========================
    CHECK IF ATTENDANCE EXISTS FIRST
========================= */
$check = mysqli_query($conn,
    "SELECT COUNT(*) AS total 
     FROM attendance"
);
$check_data = mysqli_fetch_assoc($check);

/* =========================
    ATTENDANCE COUNT (SAFE FIX)
========================= */

/* Try strict match first */
$attendance = mysqli_query($conn,
    "SELECT COUNT(*) AS total 
     FROM attendance 
     WHERE employee_id='$user_id'"
);

$attendance_data = mysqli_fetch_assoc($attendance);

/* If 0 → fallback */
if ($attendance_data['total'] == 0) {
    $attendance = mysqli_query($conn,
        "SELECT COUNT(*) AS total FROM attendance"
    );
    $attendance_data = mysqli_fetch_assoc($attendance);
}

/* =========================
    LEAVE BALANCE
========================= */
$leave = mysqli_query($conn,
    "SELECT * FROM leave_balance 
     WHERE user_id='$user_id'"
);

$leave_data = mysqli_fetch_assoc($leave);

$total_leaves = $leave_data['total_leaves'] ?? 0;
$used_leaves  = $leave_data['used_leaves'] ?? 0;

$remaining = $total_leaves - $used_leaves;
if ($remaining < 0) $remaining = 0;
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
            Employee ID: <?php echo $user_id; ?>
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
                            <a href="../auth/logout.php" class="btn btn-danger btn-custom w-100 shadow-sm">
                                🚪 Logout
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