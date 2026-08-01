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

$type = $_GET['type'] ?? '';
$filename = "attendance_report_" . date('Ymd_His') . ".csv";

header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$output = fopen('php://output', 'w');

/* =========================
   DAILY REPORT EXPORT
========================= */
if ($type == 'daily') {
    $date = mysqli_real_escape_string($conn, $_GET['date'] ?? date('Y-m-d'));
    
    fputcsv($output, ["Daily Attendance Report", $date]);
    fputcsv($output, []);
    fputcsv($output, ["Employee Code", "Employee Name", "Designation", "Check-In", "Check-Out", "Status", "Device"]);

    $emp_sql = "SELECT id, name, employee_code, designation FROM employees ORDER BY employee_code ASC";
    $emp_res = mysqli_query($conn, $emp_sql);

    while ($emp = mysqli_fetch_assoc($emp_res)) {
        $emp_id = $emp['id'];
        $emp_code = $emp['employee_code'];
        $emp_name = $emp['name'];
        $designation = $emp['designation'];

        $att_sql = "SELECT * FROM attendance WHERE employee_id='$emp_id' AND date='$date' LIMIT 1";
        $att_res = mysqli_query($conn, $att_sql);
        $att = mysqli_fetch_assoc($att_res);

        $check_in = '-';
        $check_out = '-';
        $device = '-';
        $status = 'Absent';

        if ($att) {
            $check_in = $att['check_in_time'] ?: '-';
            $check_out = $att['check_out_time'] ?: '-';
            $status = ucfirst($att['status']);
            $device = ucfirst($att['device'] ?? '-');
        } else {
            $leave_sql = "SELECT id FROM leave_requests WHERE employee_id='$emp_id' AND leave_date='$date' AND status='approved' LIMIT 1";
            $leave_res = mysqli_query($conn, $leave_sql);
            if (mysqli_num_rows($leave_res) > 0) {
                $status = 'On Leave';
            }
        }

        fputcsv($output, [$emp_code, $emp_name, $designation, $check_in, $check_out, $status, $device]);
    }
}

/* =========================
   MONTHLY REPORT EXPORT
========================= */
elseif ($type == 'monthly') {
    $year = mysqli_real_escape_string($conn, $_GET['year'] ?? date('Y'));
    $month = mysqli_real_escape_string($conn, $_GET['month'] ?? date('m'));
    
    $month_name = date('F', mktime(0, 0, 0, intval($month), 1));
    fputcsv($output, ["Monthly Attendance Report", "$month_name $year"]);
    fputcsv($output, []);
    fputcsv($output, ["Employee Code", "Employee Name", "Designation", "Present", "Late", "Half Day", "Approved Leaves", "Absent", "Attendance Rate %"]);

    $emp_sql = "SELECT id, name, employee_code, designation FROM employees ORDER BY employee_code ASC";
    $emp_res = mysqli_query($conn, $emp_sql);

    while ($emp = mysqli_fetch_assoc($emp_res)) {
        $emp_id = $emp['id'];
        $emp_code = $emp['employee_code'];
        $emp_name = $emp['name'];
        $designation = $emp['designation'];

        $sql = "SELECT status, COUNT(*) AS total FROM attendance WHERE employee_id='$emp_id' AND YEAR(date)='$year' AND MONTH(date)='$month' GROUP BY status";
        $res = mysqli_query($conn, $sql);

        $present = 0;
        $late = 0;
        $half_day = 0;

        while ($row = mysqli_fetch_assoc($res)) {
            if ($row['status'] == 'present') $present = intval($row['total']);
            elseif ($row['status'] == 'late') $late = intval($row['total']);
            elseif ($row['status'] == 'half_day') $half_day = intval($row['total']);
        }

        $leave_sql = "SELECT COUNT(*) as total FROM leave_requests WHERE employee_id='$emp_id' AND YEAR(leave_date)='$year' AND MONTH(leave_date)='$month' AND status='approved'";
        $leave_res = mysqli_query($conn, $leave_sql);
        $leave_row = mysqli_fetch_assoc($leave_res);
        $leaves = intval($leave_row['total'] ?? 0);

        $working_days_estimate = 26;
        $total_worked = $present + $late + $half_day;
        $absent = max(0, $working_days_estimate - $total_worked - $leaves);

        $rate = $working_days_estimate > 0 ? round(($total_worked / $working_days_estimate) * 100, 1) : 0;
        if ($rate > 100) $rate = 100;

        fputcsv($output, [$emp_code, $emp_name, $designation, $present, $late, $half_day, $leaves, $absent, "$rate%"]);
    }
}

/* =========================
   EMPLOYEE REPORT EXPORT
========================= */
elseif ($type == 'employee') {
    $employee_id = isset($_GET['employee_id']) ? intval($_GET['employee_id']) : 0;
    $from_date = mysqli_real_escape_string($conn, $_GET['from_date'] ?? date('Y-m-01'));
    $to_date = mysqli_real_escape_string($conn, $_GET['to_date'] ?? date('Y-m-d'));

    $emp_query = mysqli_query($conn, "SELECT name, employee_code, designation FROM employees WHERE id='$employee_id' LIMIT 1");
    $employee = mysqli_fetch_assoc($emp_query);

    if ($employee) {
        $emp_code = $employee['employee_code'];
        $emp_name = $employee['name'];
        $designation = $employee['designation'];

        fputcsv($output, ["Employee Attendance Report"]);
        fputcsv($output, ["Employee Code", $emp_code]);
        fputcsv($output, ["Employee Name", $emp_name]);
        fputcsv($output, ["Designation", $designation]);
        fputcsv($output, ["Date Range", "$from_date to $to_date"]);
        fputcsv($output, []);
        fputcsv($output, ["Date", "Check-In Time", "Check-Out Time", "Status", "Device"]);

        $history_sql = "SELECT * FROM attendance WHERE employee_id='$employee_id' AND date BETWEEN '$from_date' AND '$to_date' ORDER BY date DESC";
        $history_res = mysqli_query($conn, $history_sql);

        while ($row = mysqli_fetch_assoc($history_res)) {
            fputcsv($output, [
                $row['date'], 
                $row['check_in_time'] ?: '-', 
                $row['check_out_time'] ?: '-', 
                ucfirst($row['status']), 
                ucfirst($row['device'])
            ]);
        }
    }
}

fclose($output);
exit();
?>
