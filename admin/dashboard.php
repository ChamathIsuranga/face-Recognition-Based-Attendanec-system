<?php
session_start();
require_once "../config/db.php";

/* =========================
   SECURITY CHECK
========================= */
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header("Location: ../login.php");
    exit();
}

$current_user = $_SESSION['name'];
$today = date('Y-m-d');

/* =========================
   TOTAL EMPLOYEES
========================= */
$total_staff_query = mysqli_query($conn, "SELECT id FROM employees");
$total_employees = mysqli_num_rows($total_staff_query);

/* =========================
   PRESENT TODAY
========================= */
$present_query = mysqli_query($conn,
"SELECT DISTINCT employee_id 
 FROM attendance 
 WHERE date='$today' AND status='present'");

$total_present = mysqli_num_rows($present_query);

/* =========================
   ABSENT + RATE
========================= */
$total_absent = max(0, $total_employees - $total_present);
$attendance_rate = ($total_employees > 0) 
    ? round(($total_present / $total_employees) * 100) 
    : 0;

/* =========================
   COMPLAINT COUNT (NEW)
========================= */
$complain_query = mysqli_query($conn,
"SELECT COUNT(*) AS total 
 FROM attendance_complaints 
 WHERE status='pending'");

$complain_data = mysqli_fetch_assoc($complain_query);
$total_complaints = $complain_data['total'] ?? 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>EMS Admin Dashboard</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

<style>
body { background:#f4f7f6; }
.sidebar {
    height:100vh; width:260px; position:fixed;
    background:linear-gradient(180deg,#001f3f,#1e3c72);
    color:white;
}
.nav-link { color:#ccc; padding:12px 20px; display:block; }
.nav-link:hover { background:#ffffff22; color:#00d2ff; }

.main { margin-left:260px; padding:40px; }

.card-box {
    background:white; padding:20px;
    border-radius:10px; box-shadow:0 5px 15px rgba(0,0,0,0.1);
}
</style>

</head>

<body>

<!-- ================= SIDEBAR ================= -->
<div class="sidebar">

<h4 class="text-center p-3 border-bottom">EMS PANEL</h4>

<a href="dashboard.php" class="nav-link">📊 Overview</a>
<a href="add_employee.php" class="nav-link">➕ Add Staff</a>
<a href="manage_employees.php" class="nav-link">👥 Manage Records</a>
<a href="attendance_logs.php" class="nav-link">📑 View Logs</a>

<!-- ✅ NEW BUTTON -->
<a href="manage_complaints.php" class="nav-link">
⚠️ Complaints
<?php if($total_complaints > 0){ ?>
<span class="badge bg-danger ms-2"><?php echo $total_complaints; ?></span>
<?php } ?>
</a>

<hr>

<!-- FIXED logout -->
<a href="../auth/logout.php" class="nav-link text-danger">Logout</a>

</div>

<!-- ================= MAIN ================= -->
<div class="main">

<h2>Hello, <?php echo htmlspecialchars($current_user); ?></h2>
<p><?php echo date('l, F j, Y'); ?></p>

<div class="row mt-4">

<div class="col-md-4">
<div class="card-box">
<h6>Total Employees</h6>
<h2><?php echo $total_employees; ?></h2>
</div>
</div>

<div class="col-md-4">
<div class="card-box">
<h6>Present Today</h6>
<h2 class="text-success"><?php echo $total_present; ?></h2>
<p><?php echo $attendance_rate; ?>%</p>
</div>
</div>

<div class="col-md-4">
<div class="card-box">
<h6>Absent Today</h6>
<h2 class="text-danger"><?php echo $total_absent; ?></h2>
</div>
</div>

</div>

<!-- ================= QUICK ACTIONS ================= -->
<div class="card-box mt-5">
<h5>Quick Actions</h5>

<div class="row">

<div class="col-md-4">
<a href="add_employee.php" class="btn btn-primary w-100">Add Employee</a>
</div>

<div class="col-md-4">
<a href="manage_employees.php" class="btn btn-dark w-100">Reports</a>
</div>

<!-- ✅ NEW BUTTON -->
<div class="col-md-4">
<a href="manage_complaints.php" class="btn btn-danger w-100">
View Complaints (<?php echo $total_complaints; ?>)
</a>
</div>

</div>
</div>

</div>

</body>
</html>