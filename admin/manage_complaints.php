<?php
session_start();
include("../config/db.php");
include("../config/mailer.php");

// 1. SECURITY: Only Admin, Manager, or Supervisor allowed
if (!isset($_SESSION['role']) || ($_SESSION['role'] != "admin" && $_SESSION['role'] != "manager" && $_SESSION['role'] != "supervisor")) {
    header("Location: ../index.php");
    exit();
}

// 2. HANDLE ACTIONS (Resolve/Dismiss)
$msg = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_action']) && isset($_POST['complaint_id'])) {
    $complaint_id = mysqli_real_escape_string($conn, $_POST['complaint_id']);
    $action_type = $_POST['submit_action']; // 'resolve' or 'dismiss'
    $status = ($action_type == 'resolve') ? 'resolved' : 'dismissed';
    $admin_comment_raw = $_POST['admin_comment'] ?? '';
    $admin_comment = mysqli_real_escape_string($conn, $admin_comment_raw);
    
    // Check-in and check-out and status from POST
    $check_in = trim($_POST['check_in_time'] ?? '');
    $check_out = trim($_POST['check_out_time'] ?? '');
    $att_status = mysqli_real_escape_string($conn, $_POST['status']);
    
    $check_in_sql = (!empty($check_in)) ? "'" . mysqli_real_escape_string($conn, $check_in) . "'" : "NULL";
    $check_out_sql = (!empty($check_out)) ? "'" . mysqli_real_escape_string($conn, $check_out) . "'" : "NULL";
    
    // Fetch complaint details and user email
    $comp_query = mysqli_query($conn, "
        SELECT c.*, u.email as employee_email, u.name as employee_name, a.date as att_date, a.id as attendance_record_id 
        FROM attendance_complaints c
        JOIN users u ON c.user_id = u.id
        JOIN attendance a ON c.attendance_id = a.id
        WHERE c.id = '$complaint_id' LIMIT 1
    ");
    $comp = mysqli_fetch_assoc($comp_query);
    
    if ($comp) {
        $emp_email = $comp['employee_email'];
        $emp_name = $comp['employee_name'];
        $att_date = $comp['att_date'];
        $att_rec_id = $comp['attendance_record_id'];
        
        // 1. Update attendance_complaints table (status, admin_comment)
        $update_complaint = mysqli_query($conn, "
            UPDATE attendance_complaints 
            SET status='$status', admin_comment='$admin_comment' 
            WHERE id='$complaint_id'
        ");
        
        // 2. Update attendance record (check_in_time, check_out_time, status)
        $update_attendance = mysqli_query($conn, "
            UPDATE attendance 
            SET check_in_time=$check_in_sql, check_out_time=$check_out_sql, status='$att_status' 
            WHERE id='$att_rec_id'
        ");
        
        if ($update_complaint && $update_attendance) {
            $msg = "Complaint marked as $status. Employee attendance record updated successfully.";
            
            // Notify employee via email with the admin comment
            if ($emp_email) {
                $subject = "Attendance Complaint Status Updated - EMS";
                $color = ($status == 'resolved') ? '#28a745' : '#6c757d';
                $body = "
                <div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #eee; border-radius: 10px; max-width: 600px;'>
                    <h2 style='color: $color; margin-top: 0;'>Complaint ".ucfirst($status)."</h2>
                    <p>Dear $emp_name,</p>
                    <p>Your attendance complaint regarding the record on <strong>$att_date</strong> has been marked as <strong>$status</strong>.</p>
                    <p><strong>Admin Feedback/Comments:</strong></p>
                    <p style='background: #f8f9fa; padding: 15px; border-radius: 5px; border-left: 3px solid $color; font-style: italic;'>\"" . nl2br(htmlspecialchars($admin_comment_raw)) . "\"</p>
                    <p>If you have any further questions, please contact the management.</p>
                    <p style='margin-top: 20px; color: #666; font-size: 13px;'>EMS Portal Automatic Notification</p>
                </div>";
                send_email($emp_email, $subject, $body);
            }

            // Dashboard Notification for Employee
            $recipient_id = $comp['user_id'];
            $noti_title = "Complaint " . ucfirst($status);
            $noti_msg = "Your attendance complaint for " . $att_date . " has been " . $status . ".";
            $noti_link = "attendance_history.php";
            add_notification($conn, $recipient_id, $noti_title, $noti_msg, $noti_link);
        } else {
            $msg = "Error updating records: " . mysqli_error($conn);
        }
    }
}

// 3. FETCH COMPLAINTS: Join with users and attendance for complete info
if ($_SESSION['role'] == 'supervisor' || isset($_SESSION['supervisor_mode'])) {
    $sql = "SELECT c.*, u.name as employee_name, u.employee_code, a.date as att_date, a.check_in_time, a.check_out_time, a.status as att_status
            FROM attendance_complaints c
            JOIN users u ON c.user_id = u.id
            JOIN attendance a ON c.attendance_id = a.id
            JOIN employees e ON u.employee_code = e.employee_code
            WHERE e.responsible_admin_id = '{$_SESSION['user_id']}'
            ORDER BY c.created_at DESC";
} else {
    $sql = "SELECT c.*, u.name as employee_name, u.employee_code, a.date as att_date, a.check_in_time, a.check_out_time, a.status as att_status
            FROM attendance_complaints c
            JOIN users u ON c.user_id = u.id
            JOIN attendance a ON c.attendance_id = a.id
            ORDER BY c.created_at DESC";
}

$result = mysqli_query($conn, $sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Complaints | Admin Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --primary-navy: #001f3f; --secondary-blue: #1e3c72; }
        body { font-family: 'Inter', sans-serif; background-color: #f4f7f6; margin: 0; }
        
        .sidebar { height: 100vh; width: 260px; position: fixed; background: linear-gradient(180deg,#001f3f,#1e3c72); color: white; padding-top: 20px; }
        .nav-link { color: #ccc; padding: 12px 20px; display: block; text-decoration: none; }
        .nav-link:hover, .nav-link.active { background: #ffffff22; color: #00d2ff; }
        .main-content { margin-left: 260px; padding: 40px; }
        
        .complaint-card { border: none; border-radius: 1rem; box-shadow: 0 5px 20px rgba(0,0,0,0.05); background: white; margin-bottom: 1.5rem; }
        .badge-pending { background: #fff3cd; color: #856404; }
        .badge-resolved { background: #d4edda; color: #155724; }
        .badge-dismissed { background: #e2e3e5; color: #383d41; }
        
        .att-info { background: #f8f9fa; padding: 10px; border-radius: 8px; font-size: 0.85rem; border-left: 4px solid var(--secondary-blue); }
        .feedback-box { background: #fdfdfd; border: 1px dashed #ced4da; border-left: 4px solid #198754; border-radius: 8px; padding: 12px 16px; font-size: 0.9rem; margin-top: 15px; }
        .feedback-box.dismissed { border-left-color: #6c757d; }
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
        <a href="manage_leaves.php" class="nav-link">📝 Manage Leaves</a>
        <a href="manage_complaints.php" class="nav-link active">⚠️ Complaints</a>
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
        <h2 class="fw-bold mb-4">Attendance Disputes</h2>
        
        <?php if($msg): ?>
            <div class="alert alert-success border-0 shadow-sm"><?php echo $msg; ?></div>
        <?php endif; ?>

        <?php if (mysqli_num_rows($result) > 0): ?>
            <?php while ($row = mysqli_fetch_assoc($result)): ?>
                <div class="card complaint-card">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <h5 class="fw-bold mb-1"><?php echo htmlspecialchars($row['employee_name']); ?> <span class="text-muted small fw-normal">(Code: <?php echo htmlspecialchars($row['employee_code'] ?? 'N/A'); ?>)</span></h5>
                                <?php
                                    $badge_class = 'badge-pending';
                                    if ($row['status'] == 'resolved') {
                                        $badge_class = 'badge-resolved';
                                    } elseif ($row['status'] == 'dismissed') {
                                        $badge_class = 'badge-dismissed';
                                    }
                                ?>
                                <span class="badge <?php echo $badge_class; ?> mb-3">
                                    Status: <?php echo ucfirst($row['status']); ?>
                                </span>
                            </div>
                            <div class="text-end small text-muted">
                                Received: <?php echo date('M d, h:i A', strtotime($row['created_at'] ?? 'now')); ?>
                            </div>
                        </div>

                        <div class="att-info mb-3">
                            <strong>Target Record:</strong> <?php echo $row['att_date']; ?> 
                            | <strong>IN:</strong> <?php echo $row['check_in_time'] ? htmlspecialchars($row['check_in_time']) : '-'; ?> 
                            | <strong>OUT:</strong> <?php echo $row['check_out_time'] ? htmlspecialchars($row['check_out_time']) : '-'; ?>
                            | <strong>Record Status:</strong> <span class="text-uppercase fw-semibold"><?php echo htmlspecialchars($row['att_status']); ?></span>
                        </div>

                        <p class="mb-4"><strong>Dispute Message:</strong> "<?php echo htmlspecialchars($row['message']); ?>"</p>

                        <?php if ($row['status'] == 'pending'): ?>
                            <?php 
                                $check_in_val = $row['check_in_time'] ? date('H:i', strtotime($row['check_in_time'])) : '';
                                $check_out_val = $row['check_out_time'] ? date('H:i', strtotime($row['check_out_time'])) : '';
                            ?>
                            <button class="btn btn-primary btn-sm px-4" 
                                    data-bs-toggle="modal" 
                                    data-bs-target="#actionModal"
                                    data-complaint-id="<?php echo $row['id']; ?>"
                                    data-emp-name="<?php echo htmlspecialchars($row['employee_name']); ?>"
                                    data-emp-code="<?php echo htmlspecialchars($row['employee_code'] ?? 'N/A'); ?>"
                                    data-att-date="<?php echo $row['att_date']; ?>"
                                    data-check-in="<?php echo $check_in_val; ?>"
                                    data-check-out="<?php echo $check_out_val; ?>"
                                    data-att-status="<?php echo $row['att_status']; ?>"
                                    data-message="<?php echo htmlspecialchars($row['message']); ?>">
                                Review & Take Action
                            </button>
                        <?php else: ?>
                            <?php if (!empty($row['admin_comment'])): ?>
                                <div class="feedback-box <?php echo ($row['status'] == 'dismissed') ? 'dismissed' : ''; ?>">
                                    <strong>Admin Feedback Comment:</strong>
                                    <p class="mb-0 mt-1 text-muted fst-italic">"<?php echo htmlspecialchars($row['admin_comment']); ?>"</p>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div class="text-center py-5">
                <p class="text-muted">No attendance complaints at this time.</p>
            </div>
        <?php endif; ?>
    </div>

    <!-- =========================
         ACTION MODAL (ADMIN)
    ========================= -->
    <div class="modal fade" id="actionModal" tabindex="-1" aria-labelledby="actionModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-dark text-white p-3">
                    <h5 class="modal-title fw-bold" id="actionModalLabel">Resolve Attendance Dispute</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" name="complaint_id" id="modal_complaint_id">
                    
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted text-uppercase small">Employee Details</label>
                        <div class="p-2 bg-light rounded border">
                            <span class="fw-bold" id="modal_emp_name"></span> 
                            <span class="text-muted" id="modal_emp_code"></span>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted text-uppercase small">Dispute Date</label>
                        <div id="modal_att_date" class="p-2 bg-light rounded border fw-bold"></div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted text-uppercase small">Employee Message</label>
                        <div id="modal_message" class="p-2 bg-light rounded border fst-italic text-muted"></div>
                    </div>
                    
                    <div class="card border-primary mb-3">
                        <div class="card-header bg-primary text-white py-2 small fw-bold">EDIT ATTENDANCE RECORD</div>
                        <div class="card-body py-3">
                            <div class="row g-2 mb-2">
                                <div class="col">
                                    <label class="form-label small fw-bold">Check-In</label>
                                    <input type="time" name="check_in_time" id="modal_check_in" class="form-control form-control-sm">
                                </div>
                                <div class="col">
                                    <label class="form-label small fw-bold">Check-Out</label>
                                    <input type="time" name="check_out_time" id="modal_check_out" class="form-control form-control-sm">
                                </div>
                            </div>
                            <div>
                                <label class="form-label small fw-bold">Attendance Status</label>
                                <select name="status" id="modal_att_status" class="form-select form-select-sm" required>
                                    <option value="present">Present</option>
                                    <option value="late">Late</option>
                                    <option value="half_day">Half Day</option>
                                    <option value="absent">Absent</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted text-uppercase small">Admin Comment & Feedback</label>
                        <textarea name="admin_comment" class="form-control" rows="3" placeholder="Provide feedback to the employee (this will be emailed)..." required></textarea>
                    </div>
                </div>
                <div class="modal-footer bg-light p-3 border-top">
                    <button type="button" class="btn btn-secondary px-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="submit_action" value="dismiss" class="btn btn-outline-danger px-3">Dismiss Complaint</button>
                    <button type="submit" name="submit_action" value="resolve" class="btn btn-success px-3">Resolve & Update</button>
                </div>
            </form>
        </div>
    </div>

    <!-- BOOTSTRAP JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        const actionModal = document.getElementById('actionModal');
        if (actionModal) {
            actionModal.addEventListener('show.bs.modal', event => {
                const button = event.relatedTarget;
                
                // Extract info from data-bs-* attributes
                const complaintId = button.getAttribute('data-complaint-id');
                const empName = button.getAttribute('data-emp-name');
                const empCode = button.getAttribute('data-emp-code');
                const attDate = button.getAttribute('data-att-date');
                const checkIn = button.getAttribute('data-check-in');
                const checkOut = button.getAttribute('data-check-out');
                const attStatus = button.getAttribute('data-att-status');
                const message = button.getAttribute('data-message');
                
                // Update the modal's content.
                actionModal.querySelector('#modal_complaint_id').value = complaintId;
                actionModal.querySelector('#modal_emp_name').textContent = empName;
                actionModal.querySelector('#modal_emp_code').textContent = `(Code: ${empCode})`;
                actionModal.querySelector('#modal_att_date').textContent = attDate;
                actionModal.querySelector('#modal_check_in').value = checkIn;
                actionModal.querySelector('#modal_check_out').value = checkOut;
                actionModal.querySelector('#modal_att_status').value = attStatus;
                actionModal.querySelector('#modal_message').textContent = `"${message}"`;
            });
        }
    </script>
</body>
</html>