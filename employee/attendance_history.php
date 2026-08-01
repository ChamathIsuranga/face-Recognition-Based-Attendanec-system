<?php
session_start();
include("../config/db.php");
include("../config/mailer.php");

/* =========================
   LOGIN CHECK
========================= */
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != "employee") {
    header("Location: ../index.php");
    exit();
}

$user_id = intval($_SESSION['user_id']);
$employee_code = $_SESSION['employee_code'];
$msg = "";

/* =========================
   HANDLE COMPLAINT SUBMISSION
========================= */
if (isset($_POST['send_complain'])) {

    $att_id = intval($_POST['attendance_id']);
    $complain_text = mysqli_real_escape_string($conn, $_POST['message']);

    // Fetch responsible admin email
    $admin_email = "isurangarmc@gmail.com";
    $adm_query = mysqli_query($conn, "
        SELECT u.email 
        FROM employees e
        JOIN users u ON e.responsible_admin_id = u.id
        WHERE e.employee_code = '$employee_code' 
        LIMIT 1
    ");
    if ($adm_query && mysqli_num_rows($adm_query) > 0) {
        $adm_row = mysqli_fetch_assoc($adm_query);
        if (!empty($adm_row['email'])) {
            $admin_email = $adm_row['email'];
        }
    }

    // Check if a complaint already exists for this attendance ID
    $check_exists = mysqli_query($conn, "SELECT id, status FROM attendance_complaints WHERE attendance_id = '$att_id' AND user_id = '$user_id' LIMIT 1");
    if (mysqli_num_rows($check_exists) > 0) {
        $existing = mysqli_fetch_assoc($check_exists);
        if ($existing['status'] == 'pending') {
            $msg = "Error: A complaint has already been submitted and is currently pending review.";
        } else {
            // Update the existing complaint back to pending, overwrite message, and clear admin feedback
            $sql = "UPDATE attendance_complaints 
                    SET status = 'pending', message = '$complain_text', admin_comment = NULL 
                    WHERE attendance_id = '$att_id' AND user_id = '$user_id'";
            if (mysqli_query($conn, $sql)) {
                $subject = "Reopened Attendance Complaint - " . $employee_code;
                $email_body = "
                <div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #eee; border-radius: 10px; max-width: 600px;'>
                    <h2 style='color: #dc3545; margin-top: 0;'>Attendance Dispute Reopened</h2>
                    <p>An employee has re-submitted a dispute regarding their attendance record:</p>
                    <table style='width: 100%; border-collapse: collapse; margin-top: 15px;'>
                        <tr style='background: #f8fbff;'><td style='padding: 8px; font-weight: bold;'>Employee Code:</td><td style='padding: 8px;'>$employee_code</td></tr>
                        <tr><td style='padding: 8px; font-weight: bold;'>Attendance ID:</td><td style='padding: 8px;'>$att_id</td></tr>
                        <tr style='background: #f8fbff;'><td style='padding: 8px; font-weight: bold;'>Previous Status:</td><td style='padding: 8px;'>" . ucfirst($existing['status']) . "</td></tr>
                    </table>
                    <p style='margin-top: 15px;'><strong>New Message from employee:</strong></p>
                    <p style='background: #f8f9fa; padding: 15px; border-radius: 5px; border-left: 3px solid #dc3545;'>\"$complain_text\"</p>
                    <div style='margin-top: 20px;'>
                        <a href='http://localhost/fr-attendance-system%20website/admin/manage_complaints.php' 
                           style='background: #dc3545; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; font-weight: bold; display: inline-block;'>
                           View Disputes Dashboard
                        </a>
                    </div>
                </div>";
                send_email($admin_email, $subject, $email_body);
                
                // Dashboard Notification for Supervisor / Admin
                $title = "Attendance Complaint Reopened";
                $noti_msg = "Employee " . $_SESSION['name'] . " (" . $employee_code . ") reopened a complaint.";
                $link = "manage_complaints.php";
                
                $sup_q = mysqli_query($conn, "SELECT responsible_admin_id FROM employees WHERE employee_code='$employee_code' LIMIT 1");
                $supervisor_id = null;
                if ($sup_q && mysqli_num_rows($sup_q) > 0) {
                    $sup_row = mysqli_fetch_assoc($sup_q);
                    $supervisor_id = $sup_row['responsible_admin_id'];
                }
                if ($supervisor_id) {
                    add_notification($conn, $supervisor_id, $title, $noti_msg, $link);
                } else {
                    notify_role($conn, 'admin', $title, $noti_msg, $link);
                    notify_role($conn, 'manager', $title, $noti_msg, $link);
                }

                $msg = "Complaint resubmitted successfully!";
            } else {
                $msg = "Error resubmitting complaint!";
            }
        }
    } else {
        $sql = "INSERT INTO attendance_complaints
                (attendance_id, user_id, message, status)
                VALUES
                ('$att_id', '$user_id', '$complain_text', 'pending')";

        if (mysqli_query($conn, $sql)) {

            $subject = "New Attendance Complaint - " . $employee_code;

            $email_body = "
            <div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #eee; border-radius: 10px; max-width: 600px;'>
                <h2 style='color: #dc3545; margin-top: 0;'>New Attendance Dispute</h2>
                <p>An employee has filed a dispute regarding their attendance record:</p>
                <table style='width: 100%; border-collapse: collapse; margin-top: 15px;'>
                    <tr style='background: #f8fbff;'><td style='padding: 8px; font-weight: bold;'>Employee Code:</td><td style='padding: 8px;'>$employee_code</td></tr>
                    <tr><td style='padding: 8px; font-weight: bold;'>Attendance ID:</td><td style='padding: 8px;'>$att_id</td></tr>
                </table>
                <p style='margin-top: 15px;'><strong>Message from employee:</strong></p>
                <p style='background: #f8f9fa; padding: 15px; border-radius: 5px; border-left: 3px solid #dc3545;'>\"$complain_text\"</p>
                <div style='margin-top: 20px;'>
                    <a href='http://localhost/fr-attendance-system%20website/admin/manage_complaints.php' 
                       style='background: #dc3545; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; font-weight: bold; display: inline-block;'>
                       View Disputes Dashboard
                    </a>
                </div>
            </div>";

            send_email($admin_email, $subject, $email_body);

            // Dashboard Notification for Supervisor / Admin
            $title = "New Attendance Complaint";
            $noti_msg = "Employee " . $_SESSION['name'] . " (" . $employee_code . ") filed a complaint.";
            $link = "manage_complaints.php";
            
            $sup_q = mysqli_query($conn, "SELECT responsible_admin_id FROM employees WHERE employee_code='$employee_code' LIMIT 1");
            $supervisor_id = null;
            if ($sup_q && mysqli_num_rows($sup_q) > 0) {
                $sup_row = mysqli_fetch_assoc($sup_q);
                $supervisor_id = $sup_row['responsible_admin_id'];
            }
            if ($supervisor_id) {
                add_notification($conn, $supervisor_id, $title, $noti_msg, $link);
            } else {
                notify_role($conn, 'admin', $title, $noti_msg, $link);
                notify_role($conn, 'manager', $title, $noti_msg, $link);
            }

            $msg = "Complaint submitted successfully!";

        } else {

            $msg = "Error submitting complaint!";
        }
    }
}

/* =========================
   FETCH ONLY LOGGED EMPLOYEE ATTENDANCE & COMPLAINTS
========================= */
$result = mysqli_query($conn,
"SELECT a.*, c.status as complaint_status, c.message as complaint_message, c.admin_comment, c.id as complaint_id
 FROM attendance a
 LEFT JOIN (
     SELECT c1.*
     FROM attendance_complaints c1
     INNER JOIN (
         SELECT MAX(id) as max_id
         FROM attendance_complaints
         GROUP BY attendance_id
     ) c2 ON c1.id = c2.max_id
 ) c ON a.id = c.attendance_id
 WHERE a.employee_code='$employee_code'
 ORDER BY a.date DESC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Attendance History</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

<style>

body {
    background: #f4f7fb;
    font-family: Arial, sans-serif;
}

.header {
    background: linear-gradient(135deg,#001f3f,#1e3c72);
    color: white;
    padding: 30px;
    text-align: center;
}

.card-box {
    background: white;
    padding: 20px;
    border-radius: 15px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
}

.complain-btn {
    opacity: 0;
    transition: 0.3s;
}

tr:hover .complain-btn {
    opacity: 1;
}

.table th {
    background: #001f3f;
    color: white;
}

.btn-back {
    background: #1e3c72;
    color: white;
}

.btn-back:hover {
    background: #001f3f;
    color: white;
}

.bg-navy {
    background: #001f3f !important;
}

</style>

</head>

<body>

<!-- HEADER -->
<div class="header">
    <h2>Attendance History</h2>
    <p>View your attendance records</p>
</div>

<div class="container mt-4">

<?php if($msg){ ?>
<div class="alert alert-success">
    <?php echo $msg; ?>
</div>
<?php } ?>

<div class="card-box">

<table class="table table-bordered table-hover">

<thead>
<tr>
<th>Date</th>
<th>Check In</th>
<th>Check Out</th>
<th>Status</th>
<th>Action</th>
</tr>
</thead>

<tbody>

<?php
if(mysqli_num_rows($result) > 0){

    while($row = mysqli_fetch_assoc($result)){
?>

<tr>

<td><?php echo htmlspecialchars($row['date']); ?></td>

<td>
<?php echo htmlspecialchars($row['check_in_time']); ?>
</td>

<td>
<?php echo htmlspecialchars($row['check_out_time']); ?>
</td>

<td>
<?php echo ucfirst(htmlspecialchars($row['status'])); ?>
</td>

<td>
<?php if (is_null($row['complaint_id'])): ?>
    <button
    class="btn btn-sm btn-danger complain-btn"
    onclick="openModal(
    '<?php echo $row['id']; ?>',
    '<?php echo $row['date']; ?>'
    )">
    Complain
    </button>
<?php else: ?>
    <?php if ($row['complaint_status'] == 'pending'): ?>
        <span class="badge bg-warning text-dark px-2 py-1">Pending Review</span>
    <?php elseif ($row['complaint_status'] == 'resolved'): ?>
        <span class="badge bg-success px-2 py-1 mb-1 d-inline-block">Resolved</span>
        <button class="btn btn-sm btn-link p-0 text-primary d-block mx-auto text-decoration-none" style="font-size: 0.8rem;"
                data-bs-toggle="modal" 
                data-bs-target="#feedbackModal"
                data-date="<?php echo $row['date']; ?>"
                data-message="<?php echo htmlspecialchars($row['complaint_message']); ?>"
                data-status="<?php echo htmlspecialchars($row['complaint_status']); ?>"
                data-comment="<?php echo htmlspecialchars($row['admin_comment']); ?>">
            Feedback
        </button>
        <button class="btn btn-xs btn-outline-danger mt-1 d-block mx-auto" style="font-size: 0.75rem; padding: 2px 6px;"
                onclick="openModal('<?php echo $row['id']; ?>', '<?php echo $row['date']; ?>')">
            Complain Again
        </button>
    <?php elseif ($row['complaint_status'] == 'dismissed'): ?>
        <span class="badge bg-secondary px-2 py-1 mb-1 d-inline-block">Dismissed</span>
        <button class="btn btn-sm btn-link p-0 text-secondary d-block mx-auto text-decoration-none" style="font-size: 0.8rem;"
                data-bs-toggle="modal" 
                data-bs-target="#feedbackModal"
                data-date="<?php echo $row['date']; ?>"
                data-message="<?php echo htmlspecialchars($row['complaint_message']); ?>"
                data-status="<?php echo htmlspecialchars($row['complaint_status']); ?>"
                data-comment="<?php echo htmlspecialchars($row['admin_comment']); ?>">
            Feedback
        </button>
        <button class="btn btn-xs btn-outline-danger mt-1 d-block mx-auto" style="font-size: 0.75rem; padding: 2px 6px;"
                onclick="openModal('<?php echo $row['id']; ?>', '<?php echo $row['date']; ?>')">
            Complain Again
        </button>
    <?php endif; ?>
<?php endif; ?>
</td>

</tr>

<?php
    }

} else {
?>

<tr>
<td colspan="5" class="text-center">
No attendance records found
</td>
</tr>

<?php } ?>

</tbody>
</table>

<a href="dashboard.php" class="btn btn-back">
Back
</a>

</div>
</div>

<!-- =========================
     COMPLAINT MODAL
========================= -->
<div class="modal fade" id="complainModal">

<div class="modal-dialog">

<form method="POST" class="modal-content">

<div class="modal-header">

<h5 class="modal-title">
Submit Complaint
</h5>

<button
type="button"
class="btn-close"
data-bs-dismiss="modal">
</button>

</div>

<div class="modal-body">

<input
type="hidden"
name="attendance_id"
id="att_id">

<p>
Complaint for date:
<strong id="att_date"></strong>
</p>

<textarea
name="message"
class="form-control"
rows="4"
placeholder="Explain the issue..."
required></textarea>

</div>

<div class="modal-footer">

<button
type="submit"
name="send_complain"
class="btn btn-danger">
Send Complaint
</button>

</div>

</form>
</div>
</div>    <!-- =========================
         FEEDBACK MODAL
    ========================= -->
    <div class="modal fade" id="feedbackModal" tabindex="-1" aria-labelledby="feedbackModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-navy text-white p-3">
                    <h5 class="modal-title fw-bold" id="feedbackModalLabel">Complaint Feedback</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted text-uppercase small">Dispute Date</label>
                        <div id="fb_date" class="p-2 bg-light rounded border fw-bold"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted text-uppercase small">Your Dispute Message</label>
                        <div id="fb_message" class="p-2 bg-light rounded border fst-italic text-muted"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted text-uppercase small">Status</label>
                        <div>
                            <span id="fb_status" class="badge px-3 py-2 text-uppercase fw-semibold"></span>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold text-muted text-uppercase small">Admin Response / Comment</label>
                        <div id="fb_comment" class="p-3 bg-light rounded border-start border-3 fw-normal"></div>
                    </div>
                </div>
                <div class="modal-footer bg-light p-3 border-top">
                    <button type="button" class="btn btn-secondary px-4" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<script>
function openModal(id, date){
    document.getElementById('att_id').value = id;
    document.getElementById('att_date').innerText = date;

    var modal = new bootstrap.Modal(
        document.getElementById('complainModal')
    );
    modal.show();
}

const feedbackModal = document.getElementById('feedbackModal');
if (feedbackModal) {
    feedbackModal.addEventListener('show.bs.modal', event => {
        const button = event.relatedTarget;
        
        const date = button.getAttribute('data-date');
        const message = button.getAttribute('data-message');
        const status = button.getAttribute('data-status');
        const comment = button.getAttribute('data-comment');
        
        feedbackModal.querySelector('#fb_date').textContent = date;
        feedbackModal.querySelector('#fb_message').textContent = `"${message}"`;
        
        const statusBadge = feedbackModal.querySelector('#fb_status');
        statusBadge.textContent = status.toUpperCase();
        
        statusBadge.className = 'badge px-3 py-2 text-uppercase fw-semibold';
        if (status === 'resolved') {
            statusBadge.classList.add('bg-success');
        } else {
            statusBadge.classList.add('bg-secondary');
        }
        
        const commentBox = feedbackModal.querySelector('#fb_comment');
        commentBox.textContent = comment ? comment : 'No comments provided.';
        
        commentBox.className = 'p-3 bg-light rounded border-start border-3';
        if (status === 'resolved') {
            commentBox.classList.add('border-success');
        } else {
            commentBox.classList.add('border-secondary');
        }
    });
}
</script>

</body>
</html>