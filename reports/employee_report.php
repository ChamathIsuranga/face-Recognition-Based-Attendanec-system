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

$employee_id = isset($_GET['employee_id']) ? intval($_GET['employee_id']) : 0;
$from_date = mysqli_real_escape_string($conn, $_GET['from_date'] ?? date('Y-m-01'));
$to_date = mysqli_real_escape_string($conn, $_GET['to_date'] ?? date('Y-m-d'));

// Fetch all employees for dropdown
$emp_dropdown = mysqli_query($conn, "SELECT id, name, employee_code FROM employees ORDER BY name ASC");

// Fetch employee details if selected
$employee = null;
$report_data = [];
$present = 0;
$late = 0;
$half_day = 0;
$leaves = 0;
$absent = 0;
$rate = 0;

if ($employee_id > 0) {
    $emp_query = mysqli_query($conn, "SELECT * FROM employees WHERE id='$employee_id' LIMIT 1");
    $employee = mysqli_fetch_assoc($emp_query);

    if ($employee) {
        $emp_code = $employee['employee_code'];

        // Get count of status
        $status_sql = "
            SELECT status, COUNT(*) as total 
            FROM attendance 
            WHERE employee_id='$employee_id' 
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
            WHERE employee_id='$employee_id' 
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
            WHERE employee_id='$employee_id' 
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
        $end->modify('+1 day'); // include end date
        $interval = $start->diff($end);
        $total_days = $interval->days;

        $working_days = 0;
        $period = new DatePeriod($start, new DateInterval('P1D'), $end);
        foreach ($period as $dt) {
            // Exclude Sunday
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
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Employee Attendance Report | Admin Portal</title>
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
        .stat-card {
            text-align: center;
            padding: 15px;
            border-radius: 10px;
            background-color: #f8fbff;
            border: 1px solid #e2eafc;
        }
        .stat-value {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--primary-navy);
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
            <h2 class="fw-bold mb-0">Individual Employee Report</h2>
            <a href="../admin/dashboard.php" class="btn btn-secondary shadow-sm">← Back to Panel</a>
        </div>

        <!-- Filter Panel -->
        <div class="card-box">
            <form method="GET" class="row align-items-end g-3">
                <div class="col-md-3">
                    <label class="form-label fw-semibold text-secondary">Select Employee</label>
                    <select name="employee_id" class="form-select" required>
                        <option value="">Choose employee...</option>
                        <?php while ($e = mysqli_fetch_assoc($emp_dropdown)): ?>
                            <option value="<?= $e['id'] ?>" <?= ($employee_id == $e['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($e['name']) ?> (<?= htmlspecialchars($e['employee_code']) ?>)
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold text-secondary">From Date</label>
                    <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($from_date) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold text-secondary">To Date</label>
                    <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($to_date) ?>">
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary w-100 shadow-sm">Generate Report</button>
                </div>
            </form>
            
            <?php if ($employee): ?>
                <div class="d-flex gap-2 mt-3">
                    <a href="export_excel.php?type=employee&employee_id=<?= $employee_id ?>&from_date=<?= $from_date ?>&to_date=<?= $to_date ?>" class="btn btn-success px-4">📥 Export Excel</a>
                    <a href="export_pdf.php?type=employee&employee_id=<?= $employee_id ?>&from_date=<?= $from_date ?>&to_date=<?= $to_date ?>" target="_blank" class="btn btn-danger px-4">🖨️ Export PDF</a>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($employee): ?>
            <!-- Statistics Summary -->
            <div class="card-box">
                <h4 class="fw-bold mb-3" style="color: var(--primary-navy);">Summary: <?= htmlspecialchars($employee['name']) ?> (<?= htmlspecialchars($employee['employee_code']) ?>)</h4>
                <div class="row g-3">
                    <div class="col-md-2 col-6">
                        <div class="stat-card">
                            <div class="text-muted small fw-bold text-success">PRESENT</div>
                            <div class="stat-value text-success"><?= $present ?></div>
                        </div>
                    </div>
                    <div class="col-md-2 col-6">
                        <div class="stat-card">
                            <div class="text-muted small fw-bold text-warning">LATE</div>
                            <div class="stat-value text-warning"><?= $late ?></div>
                        </div>
                    </div>
                    <div class="col-md-2 col-6">
                        <div class="stat-card">
                            <div class="text-muted small fw-bold text-orange">HALF DAY</div>
                            <div class="stat-value text-orange"><?= $half_day ?></div>
                        </div>
                    </div>
                    <div class="col-md-2 col-6">
                        <div class="stat-card">
                            <div class="text-muted small fw-bold text-danger">ABSENT</div>
                            <div class="stat-value text-danger"><?= $absent ?></div>
                        </div>
                    </div>
                    <div class="col-md-2 col-6">
                        <div class="stat-card">
                            <div class="text-muted small fw-bold text-info">APPROVED LEAVES</div>
                            <div class="stat-value text-info"><?= $leaves ?></div>
                        </div>
                    </div>
                    <div class="col-md-2 col-6">
                        <div class="stat-card">
                            <div class="text-muted small fw-bold text-primary">ATTENDANCE RATE</div>
                            <div class="stat-value text-primary"><?= $rate ?>%</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Detailed History -->
            <div class="card-box">
                <h5 class="fw-bold mb-3" style="color: var(--primary-navy);">Detailed Attendance Log</h5>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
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
                                    <?php 
                                        $badge_class = 'bg-secondary text-white';
                                        if ($row['status'] == 'present') $badge_class = 'bg-success text-white';
                                        elseif ($row['status'] == 'late') $badge_class = 'bg-warning text-dark';
                                        elseif ($row['status'] == 'half_day') $badge_class = 'bg-danger text-white';
                                    ?>
                                    <tr>
                                        <td><?= htmlspecialchars($row['date']) ?></td>
                                        <td><?= $row['check_in_time'] ? htmlspecialchars($row['check_in_time']) : '-' ?></td>
                                        <td><?= $row['check_out_time'] ? htmlspecialchars($row['check_out_time']) : '-' ?></td>
                                        <td><span class="badge <?= $badge_class ?> px-3 py-2"><?= ucfirst($row['status']) ?></span></td>
                                        <td class="text-capitalize text-muted small"><?= htmlspecialchars($row['device']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-muted">No attendance logs found in this date range.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-info text-center py-4 border-0 shadow-sm">
                Please select an employee and date range above to generate their attendance report.
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
