<?php
session_start();
include("../config/db.php");

$user_id = $_SESSION['user_id'];

if(isset($_POST['apply'])){

$date = $_POST['date'];
$reason = $_POST['reason'];

mysqli_query($conn,"INSERT INTO leave_requests(user_id,leave_date,reason)
VALUES('$user_id','$date','$reason')");

echo "Leave request submitted!";
}
?>

<h2>Apply Leave</h2>

<form method="POST">

<label>Date</label><br>
<input type="date" name="date" required><br><br>

<label>Reason</label><br>
<textarea name="reason" required></textarea><br><br>

<button name="apply">Submit</button>

</form>

<br>

<a href="dashboard.php">Back</a>