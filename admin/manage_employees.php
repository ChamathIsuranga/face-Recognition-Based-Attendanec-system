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

$msg = "";
$statusClass = "";
if (isset($_SESSION['employee_action_msg'])) {
    $msg = $_SESSION['employee_action_msg'];
    $statusClass = $_SESSION['employee_action_status_class'] ?? 'alert-success';
    unset($_SESSION['employee_action_msg']);
    unset($_SESSION['employee_action_status_class']);
}

// Fetch employees joined with department name
if ($_SESSION['role'] == 'supervisor' || isset($_SESSION['supervisor_mode'])) {
    $query = "
        SELECT emp.*, dept.department_name 
        FROM employees emp
        LEFT JOIN departments dept ON emp.department_id = dept.id
        WHERE emp.responsible_admin_id = '{$_SESSION['user_id']}'
        ORDER BY emp.created_at DESC
    ";
} else {
    $query = "
        SELECT emp.*, dept.department_name 
        FROM employees emp
        LEFT JOIN departments dept ON emp.department_id = dept.id
        ORDER BY emp.created_at DESC
    ";
}
$result = mysqli_query($conn, $query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Employees | Admin Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        :root { 
            --primary-navy: #001f3f; 
            --secondary-blue: #1e3c72; 
        }
        body { 
            font-family: 'Inter', sans-serif; 
            background-color: #f4f7f6; 
            margin: 0; 
        }
        .sidebar { 
            height: 100vh; 
            width: 260px; 
            position: fixed; 
            background: linear-gradient(180deg,#001f3f,#1e3c72); 
            color: white; 
            padding-top: 20px; 
        }
        .nav-link { 
            color: #ccc; 
            padding: 12px 20px; 
            display: block; 
            text-decoration: none;
        }
        .nav-link:hover, .nav-link.active { 
            background: #ffffff22; 
            color: #00d2ff; 
        }
        .main-content { 
            margin-left: 260px; 
            padding: 40px; 
        }
        .card-box {
            background: white; 
            padding: 24px;
            border-radius: 12px; 
            box-shadow: 0 5px 15px rgba(0,0,0,0.05); 
        }
        .table th {
            background-color: #f8f9fa;
            color: var(--primary-navy);
            font-weight: 600;
        }
        .badge-success { background-color: #d4edda; color: #155724; }
        .badge-warning { background-color: #fff3cd; color: #856404; }
    </style>
</head>
<body>

    <!-- SIDEBAR -->
    <div class="sidebar">
        <h4 class="text-center p-3 border-bottom">EMS PANEL</h4>
        <a href="dashboard.php" class="nav-link">📊 Overview</a>
        <?php if ($_SESSION['role'] == 'admin' || $_SESSION['role'] == 'manager'): ?>
            <a href="<?= isset($_SESSION['supervisor_mode']) ? 'admin_view.php' : 'my_team.php' ?>" class="nav-link text-warning fw-bold">
                <?= isset($_SESSION['supervisor_mode']) ? '💼 Admin View' : '👥 My Team' ?>
            </a>
        <?php endif; ?>
        <a href="add_employee.php" class="nav-link">➕ Add Staff</a>
        <a href="manage_employees.php" class="nav-link active">👥 Manage Records</a>
        <a href="attendance_logs.php" class="nav-link">📑 View Logs</a>
        <a href="manage_leaves.php" class="nav-link">📝 Manage Leaves</a>
        <a href="manage_complaints.php" class="nav-link">⚠️ Complaints</a>
        <a href="behavior_analysis.php" class="nav-link">📈 Behavior Analysis</a>
        <hr>
        <a href="login.php" class="nav-link text-danger">Logout</a>
    </div>

    <!-- MAIN CONTENT -->
    <div class="main-content">
        <?php if (isset($_SESSION['supervisor_mode'])): ?>
            <div class="alert alert-warning text-center fw-bold py-2 mb-4">
                ⚠️ You are currently in Supervisor View (showing My Team). 
                <a href="admin_view.php" class="alert-link text-decoration-underline ms-2">Switch to Admin View</a>
            </div>
        <?php endif; ?>
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="fw-bold mb-0">Employee Records</h2>
            <a href="add_employee.php" class="btn btn-primary shadow-sm">+ Add New Employee</a>
        </div>

        <?php if($msg): ?>
            <div class="alert <?= $statusClass ?> border-0 shadow-sm"><?= $msg ?></div>
        <?php endif; ?>

        <div class="card-box">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Name</th>
                            <th>Department</th>
                            <th>Designation</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Face Recognition</th>
                            <th class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($result) > 0): ?>
                            <?php while ($row = mysqli_fetch_assoc($result)): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($row['employee_code']) ?></strong></td>
                                    <td><?= htmlspecialchars($row['name']) ?></td>
                                    <td><?= htmlspecialchars($row['department_name'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars($row['designation'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars($row['email'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars($row['phone'] ?? 'N/A') ?></td>
                                    <td>
                                        <?php if ($row['face_registered'] == 1): ?>
                                            <span class="badge badge-success px-3 py-2">Registered</span>
                                        <?php else: ?>
                                            <span class="badge badge-warning px-3 py-2">Not Registered</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <div class="btn-group">
                                            <a href="edit_employee.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                            <a href="delete_employee.php?id=<?= $row['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Are you sure you want to delete this employee and all their associated records?')">Delete</a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted py-4">No employee records found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
