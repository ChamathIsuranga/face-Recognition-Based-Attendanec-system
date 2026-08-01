<?php
session_start();
include("../config/db.php");
include("../config/mailer.php");

/* =========================
   SECURITY CHECK
========================= */
if (!isset($_SESSION['role']) || ($_SESSION['role'] != "admin" && $_SESSION['role'] != "manager" && $_SESSION['role'] != "supervisor")) {
    header("Location: ../index.php");
    exit();
}

$msg = "";
$statusClass = "";

/* =========================
   HANDLE ACTIONS (Approve/Reject)
========================= */
if (isset($_GET['action']) && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $action = $_GET['action'];

    // Fetch the leave request details first
    $req_res = mysqli_query($conn, "
        SELECT lr.*, emp.name as employee_name, emp.email as employee_email, emp.employee_code 
        FROM leave_requests lr
        JOIN employees emp ON lr.employee_id = emp.id
        WHERE lr.id = '$id' LIMIT 1
    ");
    $req = mysqli_fetch_assoc($req_res);

    if ($req) {
        $emp_id = $req['employee_id'];
        $emp_name = $req['employee_name'];
        $emp_email = $req['employee_email'];
        $leave_date = $req['leave_date'];
        $leave_type = ucfirst($req['leave_type']);
        $current_status = $req['status'];

        if ($action == 'approve' && $current_status == 'pending') {
            // Update status to approved
            $update = mysqli_query($conn, "UPDATE leave_requests SET status='approved' WHERE id='$id'");
            
            if ($update) {
                // Update leave balance
                // Check if balance record exists, if not initialize then update
                $bal_check = mysqli_query($conn, "SELECT * FROM leave_balance WHERE user_id='$emp_id'");
                if (mysqli_num_rows($bal_check) > 0) {
                    mysqli_query($conn, "UPDATE leave_balance SET used_leaves = used_leaves + 1 WHERE user_id='$emp_id'");
                } else {
                    mysqli_query($conn, "INSERT INTO leave_balance (user_id, total_leaves, used_leaves) VALUES ('$emp_id', 20, 1)");
                }

                $msg = "Leave request for $emp_name on $leave_date was approved.";
                $statusClass = "alert-success";

                // Notify Employee
                if ($emp_email) {
                    $subject = "Leave Request Approved - EMS";
                    $body = "
                    <div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #eee; border-radius: 10px; max-width: 600px;'>
                        <h2 style='color: #28a745; margin-top: 0;'>Leave Request Approved</h2>
                        <p>Dear $emp_name,</p>
                        <p>We are pleased to inform you that your request for leave has been <strong>approved</strong>.</p>
                        <table style='width: 100%; border-collapse: collapse; margin-top: 15px;'>
                            <tr style='background: #f8fbff;'><td style='padding: 8px; font-weight: bold;'>Leave Date:</td><td style='padding: 8px;'>$leave_date</td></tr>
                            <tr><td style='padding: 8px; font-weight: bold;'>Leave Type:</td><td style='padding: 8px;'>$leave_type</td></tr>
                        </table>
                        <p style='margin-top: 20px; color: #666; font-size: 13px;'>EMS Portal Automatic Notification</p>
                    </div>";
                    send_email($emp_email, $subject, $body);
                }

                // Dashboard Notification for Employee
                $emp_code = $req['employee_code'];
                $user_q = mysqli_query($conn, "SELECT id FROM users WHERE employee_code='$emp_code' LIMIT 1");
                if ($user_q && mysqli_num_rows($user_q) > 0) {
                    $user_row = mysqli_fetch_assoc($user_q);
                    $emp_user_id = $user_row['id'];
                    add_notification($conn, $emp_user_id, "Leave Request Approved", "Your leave request for " . $leave_date . " has been approved.", "apply_leave.php");
                }
            } else {
                $msg = "Error updating leave request.";
                $statusClass = "alert-danger";
            }
        } elseif ($action == 'reject' && $current_status == 'pending') {
            // Update status to rejected
            $update = mysqli_query($conn, "UPDATE leave_requests SET status='rejected' WHERE id='$id'");
            
            if ($update) {
                $msg = "Leave request for $emp_name on $leave_date was rejected.";
                $statusClass = "alert-warning";

                // Notify Employee
                if ($emp_email) {
                    $subject = "Leave Request Rejected - EMS";
                    $body = "
                    <div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #eee; border-radius: 10px; max-width: 600px;'>
                        <h2 style='color: #dc3545; margin-top: 0;'>Leave Request Rejected</h2>
                        <p>Dear $emp_name,</p>
                        <p>We regret to inform you that your request for leave has been <strong>rejected</strong>.</p>
                        <table style='width: 100%; border-collapse: collapse; margin-top: 15px;'>
                            <tr style='background: #f8fbff;'><td style='padding: 8px; font-weight: bold;'>Leave Date:</td><td style='padding: 8px;'>$leave_date</td></tr>
                            <tr><td style='padding: 8px; font-weight: bold;'>Leave Type:</td><td style='padding: 8px;'>$leave_type</td></tr>
                        </table>
                        <p style='margin-top: 20px;'>If you have any questions, please contact your department manager.</p>
                        <p style='margin-top: 20px; color: #666; font-size: 13px;'>EMS Portal Automatic Notification</p>
                    </div>";
                    send_email($emp_email, $subject, $body);
                }

                // Dashboard Notification for Employee
                $emp_code = $req['employee_code'];
                $user_q = mysqli_query($conn, "SELECT id FROM users WHERE employee_code='$emp_code' LIMIT 1");
                if ($user_q && mysqli_num_rows($user_q) > 0) {
                    $user_row = mysqli_fetch_assoc($user_q);
                    $emp_user_id = $user_row['id'];
                    add_notification($conn, $emp_user_id, "Leave Request Rejected", "Your leave request for " . $leave_date . " has been rejected.", "apply_leave.php");
                }
            } else {
                $msg = "Error updating leave request.";
                $statusClass = "alert-danger";
            }
        }
    }
}

/* =========================
   FETCH LEAVE REQUESTS
========================= */
if ($_SESSION['role'] == 'supervisor' || isset($_SESSION['supervisor_mode'])) {
    $sql_pending = "SELECT lr.*, emp.name as employee_name, emp.employee_code 
                    FROM leave_requests lr
                    JOIN employees emp ON lr.employee_id = emp.id
                    WHERE lr.status='pending' AND emp.responsible_admin_id='{$_SESSION['user_id']}' ORDER BY lr.leave_date ASC";
    
    $sql_approved = "SELECT lr.*, emp.name as employee_name, emp.employee_code 
                     FROM leave_requests lr
                     JOIN employees emp ON lr.employee_id = emp.id
                     WHERE lr.status='approved' AND emp.responsible_admin_id='{$_SESSION['user_id']}' ORDER BY lr.leave_date DESC LIMIT 15";
    
    $sql_rejected = "SELECT lr.*, emp.name as employee_name, emp.employee_code 
                     FROM leave_requests lr
                     JOIN employees emp ON lr.employee_id = emp.id
                     WHERE lr.status='rejected' AND emp.responsible_admin_id='{$_SESSION['user_id']}' ORDER BY lr.leave_date DESC LIMIT 15";
} else {
    $sql_pending = "SELECT lr.*, emp.name as employee_name, emp.employee_code 
                    FROM leave_requests lr
                    JOIN employees emp ON lr.employee_id = emp.id
                    WHERE lr.status='pending' ORDER BY lr.leave_date ASC";
    
    $sql_approved = "SELECT lr.*, emp.name as employee_name, emp.employee_code 
                     FROM leave_requests lr
                     JOIN employees emp ON lr.employee_id = emp.id
                     WHERE lr.status='approved' ORDER BY lr.leave_date DESC LIMIT 15";
    
    $sql_rejected = "SELECT lr.*, emp.name as employee_name, emp.employee_code 
                     FROM leave_requests lr
                     JOIN employees emp ON lr.employee_id = emp.id
                     WHERE lr.status='rejected' ORDER BY lr.leave_date DESC LIMIT 15";
}
$result_pending = mysqli_query($conn, $sql_pending);
$result_approved = mysqli_query($conn, $sql_approved);
$result_rejected = mysqli_query($conn, $sql_rejected);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Leaves | Admin Portal</title>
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
            margin-bottom: 30px;
        }
        .table th {
            background-color: #f8f9fa;
            color: var(--primary-navy);
            font-weight: 600;
        }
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
        <a href="manage_employees.php" class="nav-link">👥 Manage Records</a>
        <a href="attendance_logs.php" class="nav-link">📑 View Logs</a>
        <a href="manage_leaves.php" class="nav-link active">📝 Manage Leaves</a>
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
        <h2 class="fw-bold mb-4">Leave Management</h2>

        <?php if($msg): ?>
            <div class="alert <?= $statusClass ?> border-0 shadow-sm"><?= $msg ?></div>
        <?php endif; ?>

        <!-- PENDING REQUESTS -->
        <div class="card-box">
            <h4 class="fw-bold mb-3" style="color: var(--primary-navy);">Pending Requests</h4>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Employee Name</th>
                            <th>Leave Date</th>
                            <th>Type</th>
                            <th>Reason</th>
                            <th class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($result_pending) > 0): ?>
                            <?php while ($row = mysqli_fetch_assoc($result_pending)): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($row['employee_code']) ?></strong></td>
                                    <td><?= htmlspecialchars($row['employee_name']) ?></td>
                                    <td><?= htmlspecialchars($row['leave_date']) ?></td>
                                    <td><span class="badge bg-secondary"><?= ucfirst(htmlspecialchars($row['leave_type'])) ?></span></td>
                                    <td><?= htmlspecialchars($row['reason']) ?></td>
                                    <td class="text-center">
                                        <a href="?action=approve&id=<?= $row['id'] ?>" class="btn btn-success btn-sm px-3 shadow-sm">Approve</a>
                                        <a href="?action=reject&id=<?= $row['id'] ?>" class="btn btn-danger btn-sm px-3 ms-1 shadow-sm">Reject</a>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">No pending leave requests found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- APPROVED REQUESTS -->
        <div class="card-box">
            <h5 class="fw-bold mb-3 text-success">Recently Approved Leaves (Max 15)</h5>
            <div class="table-responsive">
                <table class="table table-sm align-middle text-muted">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Employee Name</th>
                            <th>Leave Date</th>
                            <th>Type</th>
                            <th>Reason</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($result_approved) > 0): ?>
                            <?php while ($row = mysqli_fetch_assoc($result_approved)): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['employee_code']) ?></td>
                                    <td><?= htmlspecialchars($row['employee_name']) ?></td>
                                    <td><?= htmlspecialchars($row['leave_date']) ?></td>
                                    <td><?= ucfirst(htmlspecialchars($row['leave_type'])) ?></td>
                                    <td><?= htmlspecialchars($row['reason']) ?></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="text-center py-3">No approved leaves recorded.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- REJECTED REQUESTS -->
        <div class="card-box">
            <h5 class="fw-bold mb-3 text-danger">Recently Rejected Leaves (Max 15)</h5>
            <div class="table-responsive">
                <table class="table table-sm align-middle text-muted">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Employee Name</th>
                            <th>Leave Date</th>
                            <th>Type</th>
                            <th>Reason</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($result_rejected) > 0): ?>
                            <?php while ($row = mysqli_fetch_assoc($result_rejected)): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['employee_code']) ?></td>
                                    <td><?= htmlspecialchars($row['employee_name']) ?></td>
                                    <td><?= htmlspecialchars($row['leave_date']) ?></td>
                                    <td><?= ucfirst(htmlspecialchars($row['leave_type'])) ?></td>
                                    <td><?= htmlspecialchars($row['reason']) ?></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="text-center py-3">No rejected leaves recorded.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</body>
</html>
