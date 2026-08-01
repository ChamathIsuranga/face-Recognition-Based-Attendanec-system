<?php
session_start();
include("../config/db.php");

/* =========================
   SECURITY CHECK
========================= */
if (!isset($_SESSION['role']) || ($_SESSION['role'] != "admin" && $_SESSION['role'] != "manager")) {
    header("Location: ../index.php");
    exit();
}

$year = mysqli_real_escape_string($conn, $_GET['year'] ?? date('Y'));
$month = mysqli_real_escape_string($conn, $_GET['month'] ?? date('m'));

// Fetch all employees
$emp_sql = "SELECT id, name, employee_code, designation FROM employees ORDER BY employee_code ASC";
$emp_res = mysqli_query($conn, $emp_sql);

$report_data = [];

while ($emp = mysqli_fetch_assoc($emp_res)) {
    $emp_id = $emp['id'];
    $emp_code = $emp['employee_code'];
    $emp_name = $emp['name'];
    $designation = $emp['designation'];

    // Query presents, lates, half-days for this employee in this month
    $sql = "
        SELECT status, COUNT(*) AS total
        FROM attendance
        WHERE employee_id='$emp_id'
        AND YEAR(date)='$year'
        AND MONTH(date)='$month'
        GROUP BY status
    ";
    $res = mysqli_query($conn, $sql);

    $present = 0;
    $late = 0;
    $half_day = 0;

    while ($row = mysqli_fetch_assoc($res)) {
        if ($row['status'] == 'present') $present = intval($row['total']);
        elseif ($row['status'] == 'late') $late = intval($row['total']);
        elseif ($row['status'] == 'half_day') $half_day = intval($row['total']);
    }

    // Leaves approved for this month
    $leave_sql = "
        SELECT COUNT(*) as total 
        FROM leave_requests 
        WHERE employee_id='$emp_id' 
        AND YEAR(leave_date)='$year' 
        AND MONTH(leave_date)='$month' 
        AND status='approved'
    ";
    $leave_res = mysqli_query($conn, $leave_sql);
    $leave_row = mysqli_fetch_assoc($leave_res);
    $leaves = intval($leave_row['total'] ?? 0);

    $total_days = cal_days_in_month(CAL_GREGORIAN, intval($month), intval($year));
    // Estimate working days excluding Sundays
    $working_days_estimate = 26; // Standard base in system

    $total_worked = $present + $late + $half_day;
    $absent = max(0, $working_days_estimate - $total_worked - $leaves);

    $rate = $working_days_estimate > 0 ? round(($total_worked / $working_days_estimate) * 100, 1) : 0;
    if ($rate > 100) $rate = 100;

    $report_data[] = [
        'code' => $emp_code,
        'name' => $emp_name,
        'designation' => $designation,
        'present' => $present,
        'late' => $late,
        'half_day' => $half_day,
        'leaves' => $leaves,
        'absent' => $absent,
        'rate' => $rate
    ];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Monthly Attendance Report | Admin Portal</title>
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
            margin-bottom: 25px;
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
        <a href="../admin/dashboard.php" class="nav-link">📊 Overview</a>
        <a href="../admin/add_employee.php" class="nav-link">➕ Add Staff</a>
        <a href="../admin/manage_employees.php" class="nav-link">👥 Manage Records</a>
        <a href="../admin/attendance_logs.php" class="nav-link">📑 View Logs</a>
        <a href="../admin/manage_leaves.php" class="nav-link">📝 Manage Leaves</a>
        <a href="../admin/manage_complaints.php" class="nav-link">⚠️ Complaints</a>
        <a href="../admin/behavior_analysis.php" class="nav-link">📈 Behavior Analysis</a>
        <hr>
        <a href="../auth/logout.php" class="nav-link text-danger">Logout</a>
    </div>

    <!-- MAIN CONTENT -->
    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="fw-bold mb-0">Monthly Attendance Report</h2>
            <a href="../admin/dashboard.php" class="btn btn-secondary shadow-sm">← Back to Panel</a>
        </div>

        <!-- Filters Box -->
        <div class="card-box">
            <form method="GET" class="row align-items-end g-3">
                <div class="col-md-3">
                    <label class="form-label fw-semibold text-secondary">Year</label>
                    <select name="year" class="form-select">
                        <?php 
                        $cur_year = date('Y');
                        for ($y = $cur_year - 5; $y <= $cur_year; $y++): ?>
                            <option value="<?= $y ?>" <?= ($year == $y) ? 'selected' : '' ?>><?= $y ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold text-secondary">Month</label>
                    <select name="month" class="form-select">
                        <?php for ($m = 1; $m <= 12; $m++): 
                            $m_val = str_pad($m, 2, '0', STR_PAD_LEFT);
                            $m_name = date('F', mktime(0, 0, 0, $m, 1));
                        ?>
                            <option value="<?= $m_val ?>" <?= ($month == $m_val) ? 'selected' : '' ?>><?= $m_name ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100 shadow-sm">Generate</button>
                </div>
                <div class="col-md-4 d-flex gap-2">
                    <a href="export_excel.php?type=monthly&year=<?= $year ?>&month=<?= $month ?>" class="btn btn-success w-100 shadow-sm">📥 Export Excel</a>
                    <a href="export_pdf.php?type=monthly&year=<?= $year ?>&month=<?= $month ?>" target="_blank" class="btn btn-danger w-100 shadow-sm">🖨️ Export PDF</a>
                </div>
            </form>
        </div>

        <!-- Summary Table -->
        <div class="card-box">
            <h4 class="fw-bold mb-3" style="color: var(--primary-navy);">
                Report for: <?= date('F, Y', mktime(0, 0, 0, intval($month), 1, intval($year))) ?>
            </h4>
            <div class="table-responsive">
                <table class="table align-middle table-hover">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Employee Name</th>
                            <th>Designation</th>
                            <th class="text-center text-success">Present</th>
                            <th class="text-center text-warning">Late</th>
                            <th class="text-center text-orange">Half Day</th>
                            <th class="text-center text-info">Approved Leaves</th>
                            <th class="text-center text-danger">Absent</th>
                            <th class="text-center text-primary">Attendance %</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($report_data as $row): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($row['code']) ?></strong></td>
                                <td><?= htmlspecialchars($row['name']) ?></td>
                                <td><?= htmlspecialchars($row['designation'] ?? 'N/A') ?></td>
                                <td class="text-center fw-bold text-success"><?= $row['present'] ?></td>
                                <td class="text-center fw-bold text-warning"><?= $row['late'] ?></td>
                                <td class="text-center fw-bold text-orange"><?= $row['half_day'] ?></td>
                                <td class="text-center fw-bold text-info"><?= $row['leaves'] ?></td>
                                <td class="text-center fw-bold text-danger"><?= $row['absent'] ?></td>
                                <td class="text-center fw-bold text-primary"><?= $row['rate'] ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
