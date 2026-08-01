<?php
session_start();
include("../config/db.php");
include("../config/mailer.php");

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] != "admin" && $_SESSION['role'] != "manager" && $_SESSION['role'] != "supervisor")) {
    header("Location: ../index.php");
    exit();
}

$user_id = $_SESSION['user_id'];
if (!isset($_SESSION['employee_code']) || empty($_SESSION['employee_code'])) {
    $user_query = mysqli_query($conn, "SELECT employee_code FROM users WHERE id='$user_id' LIMIT 1");
    $user_data = mysqli_fetch_assoc($user_query);
    $employee_code = $user_data['employee_code'] ?? '';
    if (empty($employee_code)) {
        $employee_code = "EMP-ADM" . $user_id;
        mysqli_query($conn, "UPDATE users SET employee_code='$employee_code' WHERE id='$user_id'");
    }
    $_SESSION['employee_code'] = $employee_code;
} else {
    $employee_code = $_SESSION['employee_code'];
}

$error = "";
$success = "";

/* =========================
    GET EMPLOYEE DETAILS
========================= */
$emp_res = mysqli_query($conn, "SELECT * FROM employees WHERE employee_code='$employee_code' LIMIT 1");
$emp = mysqli_fetch_assoc($emp_res);

if (!$emp) {
    $user_query = mysqli_query($conn, "SELECT name, email, phone FROM users WHERE id='$user_id' LIMIT 1");
    $user_data = mysqli_fetch_assoc($user_query);
    $name = $user_data['name'] ?? 'Admin';
    $email = $user_data['email'];
    $phone = $user_data['phone'] ?? '';
    mysqli_query($conn, "INSERT INTO employees (employee_code, name, email, phone, face_registered) VALUES ('$employee_code', '$name', '$email', '$phone', 0)");
    $emp_res = mysqli_query($conn, "SELECT * FROM employees WHERE employee_code='$employee_code' LIMIT 1");
    $emp = mysqli_fetch_assoc($emp_res);
}

$emp_id = $emp['id'];
$emp_name = $emp['name'];
$emp_email = $emp['email'];

/* =========================
    GET LEAVE BALANCE
========================= */
$leave_res = mysqli_query($conn, "SELECT * FROM leave_balance WHERE user_id='$emp_id' LIMIT 1");
$leave_data = mysqli_fetch_assoc($leave_res);

// If no leave balance record exists, initialize it on-the-fly
if (!$leave_data) {
    mysqli_query($conn, "INSERT INTO leave_balance (user_id, total_leaves, used_leaves) VALUES ('$emp_id', 20, 0)");
    $total_leaves = 20;
    $used_leaves = 0;
} else {
    $total_leaves = $leave_data['total_leaves'];
    $used_leaves = $leave_data['used_leaves'];
}

$remaining = $total_leaves - $used_leaves;
if ($remaining < 0) $remaining = 0;

/* =========================
    HANDLE LEAVE APPLICATION
========================= */
if (isset($_POST['apply'])) {
    $date = mysqli_real_escape_string($conn, $_POST['date']);
    $leave_type = mysqli_real_escape_string($conn, $_POST['leave_type']);
    $reason = mysqli_real_escape_string($conn, $_POST['reason']);

    // Validations
    $today = date('Y-m-d');
    if ($date < $today) {
        $error = "Cannot apply for leave on a past date.";
    } elseif ($remaining <= 0) {
        $error = "Your leave balance is exhausted.";
    } else {
        // Check if leave already requested for this date
        $check_query = mysqli_query($conn, "SELECT id FROM leave_requests WHERE employee_id='$emp_id' AND leave_date='$date' AND status != 'rejected' LIMIT 1");
        if (mysqli_num_rows($check_query) > 0) {
            $error = "You have already requested leave for this date.";
        } else {
            // Insert leave request
            $sql = "INSERT INTO leave_requests (employee_id, leave_date, leave_type, reason, status) 
                    VALUES ('$emp_id', '$date', '$leave_type', '$reason', 'pending')";
            
            if (mysqli_query($conn, $sql)) {
                $success = "Leave request submitted successfully!";
                
                // Smart Notification - Email Admin
                $admin_email = "isurangarmc@gmail.com"; 
                $adm_query = mysqli_query($conn, "
                    SELECT u.email 
                    FROM employees e
                    JOIN users u ON e.responsible_admin_id = u.id
                    WHERE e.id = '$emp_id' 
                    LIMIT 1
                ");
                if ($adm_query && mysqli_num_rows($adm_query) > 0) {
                    $adm_row = mysqli_fetch_assoc($adm_query);
                    if (!empty($adm_row['email'])) {
                        $admin_email = $adm_row['email'];
                    }
                }
                $subject = "New Leave Request - " . $emp_name;
                $email_body = "
                <div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #eee; border-radius: 10px; max-width: 600px;'>
                    <h2 style='color: #1e3c72; margin-top: 0;'>Leave Request Submitted</h2>
                    <p>A new leave request has been submitted by an employee:</p>
                    <table style='width: 100%; border-collapse: collapse;'>
                        <tr style='background: #f8fbff;'><td style='padding: 8px; font-weight: bold;'>Employee Name:</td><td style='padding: 8px;'>$emp_name</td></tr>
                        <tr><td style='padding: 8px; font-weight: bold;'>Employee Code:</td><td style='padding: 8px;'>$employee_code</td></tr>
                        <tr style='background: #f8fbff;'><td style='padding: 8px; font-weight: bold;'>Leave Date:</td><td style='padding: 8px;'>$date</td></tr>
                        <tr><td style='padding: 8px; font-weight: bold;'>Leave Type:</td><td style='padding: 8px;'>".ucfirst($leave_type)."</td></tr>
                        <tr style='background: #f8fbff;'><td style='padding: 8px; font-weight: bold;'>Reason:</td><td style='padding: 8px;'>$reason</td></tr>
                    </table>
                    <div style='margin-top: 20px;'>
                        <a href='http://localhost/fr-attendance-system%20website/admin/manage_leaves.php' 
                           style='background: #1e3c72; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; font-weight: bold; display: inline-block;'>
                           Review Leave Request
                        </a>
                    </div>
                </div>";
                
                send_email($admin_email, $subject, $email_body);
                
                // Dashboard Notification for Supervisor / Admin
                $title = "New Leave Request";
                $noti_msg = "Leave request from " . $emp_name . " for " . $date . ".";
                $link = "manage_leaves.php";
                
                $supervisor_id = $emp['responsible_admin_id'];
                if ($supervisor_id) {
                    add_notification($conn, $supervisor_id, $title, $noti_msg, $link);
                } else {
                    notify_role($conn, 'admin', $title, $noti_msg, $link);
                    notify_role($conn, 'manager', $title, $noti_msg, $link);
                }
                
                // Refresh balance values
                $leave_res = mysqli_query($conn, "SELECT * FROM leave_balance WHERE user_id='$emp_id' LIMIT 1");
                $leave_data = mysqli_fetch_assoc($leave_res);
                $total_leaves = $leave_data['total_leaves'];
                $used_leaves = $leave_data['used_leaves'];
                $remaining = $total_leaves - $used_leaves;
                if ($remaining < 0) $remaining = 0;
            } else {
                $error = "Database error: Failed to submit request.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Apply for Leave</title>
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
            min-height: 100vh;
        }

        .header-gradient {
            background: linear-gradient(135deg, var(--primary-navy) 0%, var(--secondary-blue) 100%);
            color: white;
            padding: 3rem 0 5rem 0;
            margin-bottom: -3rem;
            text-align: center;
        }

        .dashboard-card {
            background: white;
            border: none;
            border-radius: 1.25rem;
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
            padding: 2rem;
            margin-bottom: 2rem;
        }

        .stat-box {
            border-radius: 0.75rem;
            padding: 1.5rem;
            background: #f8fbff;
            text-align: center;
            border: 1px solid #e2eafc;
            height: 100%;
        }

        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary-navy);
        }

        .form-label {
            font-weight: 600;
            color: var(--primary-navy);
        }

        .btn-custom {
            background: linear-gradient(135deg, var(--primary-navy) 0%, var(--secondary-blue) 100%);
            color: white;
            border: none;
            border-radius: 0.75rem;
            padding: 0.8rem;
            font-weight: 600;
            transition: all 0.3s;
        }

        .btn-custom:hover {
            opacity: 0.9;
            transform: translateY(-2px);
            color: white;
            box-shadow: 0 5px 15px rgba(30, 60, 114, 0.3);
        }

        .btn-back {
            border-radius: 0.75rem;
            padding: 0.8rem;
        }
    </style>
</head>
<body>

<div class="header-gradient">
    <div class="container">
        <h1 class="fw-bold">Request Leave</h1>
        <p class="mb-0 text-white-50">Submit leave requests and check your balance</p>
    </div>
</div>

<div class="container mt-4 mb-5">
    <div class="row justify-content-center">
        <div class="col-lg-8">

            <!-- LEAVE BALANCE CARDS -->
            <div class="row g-3 mb-4">
                <div class="col-4">
                    <div class="stat-box">
                        <div class="text-muted small fw-bold">TOTAL LEAVES</div>
                        <div class="stat-value text-secondary"><?= $total_leaves ?></div>
                    </div>
                </div>
                <div class="col-4">
                    <div class="stat-box">
                        <div class="text-muted small fw-bold">USED LEAVES</div>
                        <div class="stat-value text-danger"><?= $used_leaves ?></div>
                    </div>
                </div>
                <div class="col-4">
                    <div class="stat-box">
                        <div class="text-muted small fw-bold">REMAINING</div>
                        <div class="stat-value text-success"><?= $remaining ?></div>
                    </div>
                </div>
            </div>

            <!-- APPLICATION CARD -->
            <div class="card dashboard-card">
                <div class="card-body">
                    <h4 class="fw-bold mb-4" style="color: var(--primary-navy);">Leave Application Form</h4>

                    <?php if ($error): ?>
                        <div class="alert alert-danger border-0 shadow-sm py-2 mb-4"><?= $error ?></div>
                    <?php endif; ?>

                    <?php if ($success): ?>
                        <div class="alert alert-success border-0 shadow-sm py-2 mb-4"><?= $success ?></div>
                    <?php endif; ?>

                    <form method="POST">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Leave Date</label>
                                <input type="date" name="date" class="form-control form-control-lg" required value="<?= date('Y-m-d', strtotime('+1 day')) ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Leave Type</label>
                                <select name="leave_type" class="form-select form-select-lg" required>
                                    <option value="casual">Casual Leave</option>
                                    <option value="sick">Sick Leave</option>
                                    <option value="annual">Annual Leave</option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label">Reason for Leave</label>
                            <textarea name="reason" rows="4" class="form-control" placeholder="Please provide details about your leave request..." required></textarea>
                        </div>

                        <div class="row g-2">
                            <div class="col-sm-6">
                                <button type="submit" name="apply" class="btn btn-custom w-100 fs-5 shadow-sm">Submit Request</button>
                            </div>
                            <div class="col-sm-6">
                                <a href="mydetails.php" class="btn btn-light btn-back w-100 fs-5 text-muted border">Back to Dashboard</a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </div>
</div>

<footer class="text-center text-muted py-4 small mt-5">
    &copy; <?= date('Y') ?> EMS Attendance Portal • Secure Access
</footer>

</body>
</html>
