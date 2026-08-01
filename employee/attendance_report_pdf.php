<?php
session_start();
include("../config/db.php");

/* =========================
   SECURITY CHECK
========================= */
if (!isset($_SESSION['employee_code'])) {
    header("Location: ../index.php");
    exit();
}

$employee_code = $_SESSION['employee_code'];
$from_date = mysqli_real_escape_string($conn, $_GET['from_date'] ?? date('Y-m-01'));
$to_date = mysqli_real_escape_string($conn, $_GET['to_date'] ?? date('Y-m-d'));

// Fetch employee details
$emp_query = mysqli_query($conn, "SELECT id, name, employee_code, designation FROM employees WHERE employee_code='$employee_code' LIMIT 1");
$employee = mysqli_fetch_assoc($emp_query);

$report_data = [];
$present = 0;
$late = 0;
$half_day = 0;
$leaves = 0;
$absent = 0;
$rate = 0;

if ($employee) {
    $emp_id = $employee['id'];
    $emp_name = $employee['name'];
    $designation = $employee['designation'];

    // Get count of status
    $status_sql = "
        SELECT status, COUNT(*) as total 
        FROM attendance 
        WHERE employee_id='$emp_id' 
        AND date BETWEEN '$from_date' AND '$to_date' 
        GROUP BY status
    ";
    $status_res = mysqli_query($conn, $status_sql);
    while ($row = mysqli_fetch_assoc($status_res)) {
        if ($row['status'] == 'present') $present = intval($row['total']);
        elseif ($row['status'] == 'late') $late = intval($row['total']);
        elseif ($row['status'] == 'half_day') $half_day = intval($row['total']);
    }

    // Get approved leaves
    $leave_sql = "
        SELECT COUNT(*) as total 
        FROM leave_requests 
        WHERE employee_id='$emp_id' 
        AND leave_date BETWEEN '$from_date' AND '$to_date' 
        AND status='approved'
    ";
    $leave_res = mysqli_query($conn, $leave_sql);
    $leave_row = mysqli_fetch_assoc($leave_res);
    $leaves = intval($leave_row['total'] ?? 0);

    // Get detailed history
    $history_sql = "
        SELECT * 
        FROM attendance 
        WHERE employee_id='$emp_id' 
        AND date BETWEEN '$from_date' AND '$to_date' 
        ORDER BY date DESC
    ";
    $history_res = mysqli_query($conn, $history_sql);
    while ($row = mysqli_fetch_assoc($history_res)) {
        $report_data[] = $row;
    }

    // Total working days in selected range (excluding Sundays)
    $start = new DateTime($from_date);
    $end = new DateTime($to_date);
    $end->modify('+1 day'); 
    $interval = $start->diff($end);
    $total_days = $interval->days;

    $working_days = 0;
    $period = new DatePeriod($start, new DateInterval('P1D'), $end);
    foreach ($period as $dt) {
        if ($dt->format('N') != 7) {
            $working_days++;
        }
    }
    if ($working_days < 1) $working_days = 1;

    $total_worked = $present + $late + $half_day;
    $absent = max(0, $working_days - $total_worked - $leaves);
    $rate = round(($total_worked / $working_days) * 100, 1);
    if ($rate > 100) $rate = 100;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My Attendance Report</title>
    <style>
        body {
            font-family: 'Segoe UI', Arial, sans-serif;
            color: #333;
            padding: 20px;
            font-size: 13px;
        }
        .header {
            text-align: center;
            border-bottom: 2px solid #1e3c72;
            padding-bottom: 15px;
            margin-bottom: 25px;
        }
        .header h1 {
            color: #1e3c72;
            margin: 0;
            font-size: 24px;
            text-transform: uppercase;
        }
        .header p {
            color: #666;
            margin: 5px 0 0 0;
            font-size: 14px;
        }
        .summary-box {
            display: flex;
            justify-content: space-between;
            margin-bottom: 25px;
            background-color: #f8fbff;
            border: 1px solid #e2eafc;
            border-radius: 8px;
            padding: 15px;
        }
        .summary-item {
            text-align: center;
            flex: 1;
        }
        .summary-item .label {
            font-size: 11px;
            color: #666;
            font-weight: bold;
            text-transform: uppercase;
        }
        .summary-item .val {
            font-size: 18px;
            font-weight: bold;
            color: #1e3c72;
            margin-top: 5px;
        }
        .table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 30px;
        }
        .table th, .table td {
            border: 1px solid #ddd;
            padding: 10px;
            text-align: left;
        }
        .table th {
            background-color: #f8f9fa;
            color: #1e3c72;
            font-weight: 600;
        }
        .table tr:nth-child(even) {
            background-color: #fafafa;
        }
        .footer {
            text-align: center;
            font-size: 11px;
            color: #888;
            margin-top: 50px;
            border-top: 1px solid #eee;
            padding-top: 15px;
        }
        @media print {
            .btn-print { display: none; }
            body { padding: 0; }
        }
        .btn-print {
            background-color: #1e3c72;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: bold;
            margin-bottom: 20px;
            float: right;
        }
    </style>
</head>
<body onload="window.print()">

    <button class="btn-print" onclick="window.print()">Print / Save PDF</button>

    <div class="header">
        <h1>Attendance History Report</h1>
        <p>Employee: <?= htmlspecialchars($emp_name) ?> (<?= htmlspecialchars($employee_code) ?>) | Designation: <?= htmlspecialchars($designation) ?></p>
        <small>Date Range: <?= $from_date ?> to <?= $to_date ?> | Generated: <?= date('Y-m-d H:i:s') ?></small>
    </div>

    <div class="summary-box">
        <div class="summary-item">
            <div class="label">Present</div>
            <div class="val" style="color: #28a745;"><?= $present ?></div>
        </div>
        <div class="summary-item">
            <div class="label">Late</div>
            <div class="val" style="color: #ffc107;"><?= $late ?></div>
        </div>
        <div class="summary-item">
            <div class="label">Half Day</div>
            <div class="val" style="color: #fd7e14;"><?= $half_day ?></div>
        </div>
        <div class="summary-item">
            <div class="label">On Leave</div>
            <div class="val" style="color: #17a2b8;"><?= $leaves ?></div>
        </div>
        <div class="summary-item">
            <div class="label">Absent</div>
            <div class="val" style="color: #dc3545;"><?= $absent ?></div>
        </div>
        <div class="summary-item">
            <div class="label">Attendance %</div>
            <div class="val" style="color: #007bff;"><?= $rate ?>%</div>
        </div>
    </div>

    <table class="table">
        <thead>
            <tr>
                <th>Date</th>
                <th>Check-In Time</th>
                <th>Check-Out Time</th>
                <th>Status</th>
                <th>Device</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($report_data) > 0): ?>
                <?php foreach ($report_data as $row): ?>
                    <tr>
                        <td><?= htmlspecialchars($row['date']) ?></td>
                        <td><?= $row['check_in_time'] ?: '-' ?></td>
                        <td><?= $row['check_out_time'] ?: '-' ?></td>
                        <td><?= ucfirst($row['status']) ?></td>
                        <td><?= ucfirst($row['device']) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="5" style="text-align: center; padding: 20px; color: #888;">
                        No records found for the selected date range.
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="footer">
        &copy; <?= date('Y') ?> Employee Portal Attendance Report • EMS v2.0
    </div>

</body>
</html>
