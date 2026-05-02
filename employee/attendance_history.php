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

$user_id = intval($_SESSION['user_id']);
$msg = "";

/* =========================
   HANDLE COMPLAINT SUBMISSION
========================= */
if (isset($_POST['send_complain'])) {

    $att_id = intval($_POST['attendance_id']);
    $complain_text = mysqli_real_escape_string($conn, $_POST['message']);

    // Insert into DB
    $sql = "INSERT INTO attendance_complaints 
            (attendance_id, user_id, message, status) 
            VALUES ('$att_id', '$user_id', '$complain_text', 'pending')";

    if (mysqli_query($conn, $sql)) {

        /* =========================
           SEND EMAIL TO ADMIN
        ========================== */
        $admin_email = "admin@gmail.com"; // 🔴 CHANGE THIS
        $subject = "New Attendance Complaint";

        $email_message = "A new complaint has been submitted:\n\n";
        $email_message .= "User ID: $user_id\n";
        $email_message .= "Attendance ID: $att_id\n\n";
        $email_message .= "Message:\n$complain_text\n";

        $headers = "From: noreply@yourwebsite.com";

        @mail($admin_email, $subject, $email_message, $headers);

        $msg = "Complaint submitted successfully!";
    } else {
        $msg = "Error submitting complaint!";
    }
}

/* =========================
   FETCH ATTENDANCE
========================= */
$result = mysqli_query($conn,
    "SELECT * 
     FROM attendance 
     WHERE employee_id='$user_id'
     ORDER BY date DESC"
);

/* fallback if mismatch */
if (mysqli_num_rows($result) == 0) {
    $result = mysqli_query($conn,
        "SELECT * FROM attendance ORDER BY date DESC"
    );
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Attendance History</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

<style>
body { background: #f8fbff; }
.header { background: #001f3f; color: white; padding: 30px; text-align: center; }
.card-box { background: white; padding: 20px; border-radius: 10px; box-shadow: 0 5px 15px rgba(0,0,0,0.1); }

.complain-btn {
    opacity: 0;
    transition: 0.3s;
}

tr:hover .complain-btn {
    opacity: 1;
}
</style>

</head>

<body>

<div class="header">
    <h2>Attendance History</h2>
    <p>Hover row → click complain</p>
</div>

<div class="container mt-4">

<?php if($msg){ ?>
<div class="alert alert-success"><?php echo $msg; ?></div>
<?php } ?>

<div class="card-box">

<table class="table table-bordered">
<thead class="table-dark">
<tr>
<th>Date</th>
<th>Check In</th>
<th>Check Out</th>
<th>Status</th>
<th>Action</th>
</tr>
</thead>

<tbody>

<?php if(mysqli_num_rows($result) > 0){ 
while($row = mysqli_fetch_assoc($result)){ ?>

<tr>
<td><?php echo $row['date']; ?></td>
<td><?php echo $row['check_in_time']; ?></td>
<td><?php echo $row['check_out_time']; ?></td>
<td><?php echo ucfirst($row['status']); ?></td>

<td>
<button class="btn btn-sm btn-danger complain-btn"
onclick="openModal('<?php echo $row['id']; ?>','<?php echo $row['date']; ?>')">
Complain
</button>
</td>
</tr>

<?php }} else { ?>

<tr>
<td colspan="5" class="text-center">No attendance found</td>
</tr>

<?php } ?>

</tbody>
</table>

<a href="dashboard.php" class="btn btn-secondary">Back</a>

</div>
</div>

<!-- =========================
     MODAL
========================= -->
<div class="modal fade" id="complainModal">
<div class="modal-dialog">
<form method="POST" class="modal-content">

<div class="modal-header">
<h5 class="modal-title">Submit Complaint</h5>
<button type="button" class="btn-close" data-bs-dismiss="modal"></button>
</div>

<div class="modal-body">

<input type="hidden" name="attendance_id" id="att_id">

<p>Complaint for date: <strong id="att_date"></strong></p>

<textarea name="message" class="form-control" rows="4"
placeholder="Explain the issue (wrong time, missed check-out...)" required></textarea>

</div>

<div class="modal-footer">
<button type="submit" name="send_complain" class="btn btn-danger">Send</button>
</div>

</form>
</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<script>
function openModal(id, date){
    document.getElementById('att_id').value = id;
    document.getElementById('att_date').innerText = date;

    var modal = new bootstrap.Modal(document.getElementById('complainModal'));
    modal.show();
}
</script>

</body>
</html>