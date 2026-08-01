<?php
session_start();
include("../config/db.php");

/* =========================
   SECURITY CHECK
   ========================= */
if (!isset($_SESSION['role']) || ($_SESSION['role'] != "admin" && $_SESSION['role'] != "manager" && $_SESSION['role'] != "supervisor")) {
    header("Location: ../index.php");
    exit();
}

/* =========================
   FETCH ALL EMPLOYEES
   ========================= */
if ($_SESSION['role'] == 'supervisor' || isset($_SESSION['supervisor_mode'])) {
    $emp_list_query = mysqli_query($conn, "SELECT id, name, employee_code, designation FROM employees WHERE responsible_admin_id = '{$_SESSION['user_id']}' ORDER BY name ASC");
} else {
    $emp_list_query = mysqli_query($conn, "SELECT id, name, employee_code, designation FROM employees ORDER BY name ASC");
}
$all_employees = [];
if ($emp_list_query) {
    while ($row = mysqli_fetch_assoc($emp_list_query)) {
        $all_employees[] = $row;
    }
}

/* =========================
   FILTER PARAMETERS
   ========================= */
$selected_emp_id = intval($_GET['employee_id'] ?? ($all_employees[0]['id'] ?? 0));
$start_date = mysqli_real_escape_string($conn, $_GET['start_date'] ?? date('Y-m-01'));
$end_date = mysqli_real_escape_string($conn, $_GET['end_date'] ?? date('Y-m-d'));
$official_start = mysqli_real_escape_string($conn, $_GET['official_start'] ?? '09:00:00');
$official_end = mysqli_real_escape_string($conn, $_GET['official_end'] ?? '17:00:00');
$expected_hours = floatval($_GET['expected_hours'] ?? 8.0);
$threshold = floatval($_GET['threshold'] ?? 80.0);

// Weekday Counter (Mon-Fri)
function get_workdays_count($start, $end) {
    $startDate = new DateTime($start);
    $endDate = new DateTime($end);
    $endDate->modify('+1 day'); // inclusive
    $interval = new DateInterval('P1D');
    $daterange = new DatePeriod($startDate, $interval, $endDate);
    $workdays = 0;
    foreach ($daterange as $date) {
        $weekday = $date->format('N'); // 1 (Mon) - 7 (Sun)
        if ($weekday < 6) {
            $workdays++;
        }
    }
    return $workdays;
}
$expected_workdays = get_workdays_count($start_date, $end_date);

/* =========================
   CALCULATE SELECTED EMPLOYEE METRICS
   ========================= */
$emp_details = null;
$present_count = 0;
$late_count = 0;
$early_count = 0;
$worked_seconds = 0;
$worked_days_with_hours = 0;
$overtime_days = 0;
$undertime_days = 0;

$attendance_records = [];
$late_records = [];
$early_records = [];
$leave_records = [];

if ($selected_emp_id > 0) {
    // 1. Fetch Profile info
    $emp_details_query = mysqli_query($conn, "
        SELECT emp.*, dept.department_name 
        FROM employees emp
        LEFT JOIN departments dept ON emp.department_id = dept.id
        WHERE emp.id = '$selected_emp_id' 
        LIMIT 1
    ");
    if ($emp_details_query) {
        $emp_details = mysqli_fetch_assoc($emp_details_query);
    }
    
    if ($emp_details) {
        if (($_SESSION['role'] == 'supervisor' || isset($_SESSION['supervisor_mode'])) && $emp_details['responsible_admin_id'] != $_SESSION['user_id']) {
            die("<div class='alert alert-danger text-center'>Access Denied: You are not responsible for this employee.</div>");
        }
        // 2. Fetch attendance logs in period
        $att_res = mysqli_query($conn, "
            SELECT date, check_in_time, check_out_time, status 
            FROM attendance 
            WHERE employee_id = '$selected_emp_id' 
            AND date BETWEEN '$start_date' AND '$end_date'
            ORDER BY date DESC
        ");
        
        if ($att_res) {
            while ($att = mysqli_fetch_assoc($att_res)) {
                $present_count++;
                
                $is_late = false;
                $late_min = 0;
                if ($att['check_in_time'] && $att['check_in_time'] > $official_start) {
                    $is_late = true;
                    $late_count++;
                    $late_min = round((strtotime($att['check_in_time']) - strtotime($official_start)) / 60);
                    $late_records[] = [
                        'date' => $att['date'],
                        'time' => $att['check_in_time'],
                        'minutes' => $late_min
                    ];
                }
                
                $is_early = false;
                $early_min = 0;
                if ($att['check_out_time'] && $att['check_out_time'] < $official_end) {
                    $is_early = true;
                    $early_count++;
                    $early_min = round((strtotime($official_end) - strtotime($att['check_out_time'])) / 60);
                    $early_records[] = [
                        'date' => $att['date'],
                        'time' => $att['check_out_time'],
                        'minutes' => $early_min
                    ];
                }
                
                $worked_hr = 0;
                $hr_status = '-';
                if ($att['check_in_time'] && $att['check_out_time']) {
                    $diff = strtotime($att['check_out_time']) - strtotime($att['check_in_time']);
                    if ($diff > 0) {
                        $worked_seconds += $diff;
                        $worked_days_with_hours++;
                        $worked_hr = round($diff / 3600, 2);
                        if ($worked_hr > $expected_hours) {
                            $overtime_days++;
                            $hr_status = 'Overtime (+' . round($worked_hr - $expected_hours, 2) . ' hr)';
                        } elseif ($worked_hr < $expected_hours) {
                            $undertime_days++;
                            $hr_status = 'Undertime (-' . round($expected_hours - $worked_hr, 2) . ' hr)';
                        } else {
                            $hr_status = 'On Time';
                        }
                    }
                }
                
                $attendance_records[] = [
                    'date' => $att['date'],
                    'check_in' => $att['check_in_time'] ?? '-',
                    'check_out' => $att['check_out_time'] ?? '-',
                    'status' => $att['status'],
                    'worked_hr' => $worked_hr,
                    'hr_status' => $hr_status,
                    'is_late' => $is_late,
                    'late_min' => $late_min,
                    'is_early' => $is_early,
                    'early_min' => $early_min
                ];
            }
        }
        
        // 3. Fetch approved leaves in period
        $leave_res = mysqli_query($conn, "
            SELECT * FROM leave_requests 
            WHERE employee_id = '$selected_emp_id' 
            AND leave_date BETWEEN '$start_date' AND '$end_date'
            AND status = 'approved'
            ORDER BY leave_date DESC
        ");
        if ($leave_res) {
            while ($lr = mysqli_fetch_assoc($leave_res)) {
                $leave_records[] = $lr;
            }
        }
    }
}

$leave_count = count($leave_records);
$absent_count = max(0, $expected_workdays - $present_count - $leave_count);

// Metrics computation
$net_expected_days = max(1, $expected_workdays - $leave_count);
$attendance_pct = min(100, round(($present_count / $net_expected_days) * 100, 1));
$punctuality_pct = $present_count > 0 ? round((($present_count - $late_count) / $present_count) * 100, 1) : 100;
$early_dept_pct = $present_count > 0 ? round(($early_count / $present_count) * 100, 1) : 0;

$avg_daily_hours = $worked_days_with_hours > 0 ? ($worked_seconds / $worked_days_with_hours) / 3600 : 0;
$hours_pct = $expected_hours > 0 ? min(100, ($avg_daily_hours / $expected_hours) * 100) : 100;

// Behavior consistency score
$score = 0.4 * $attendance_pct + 0.3 * $punctuality_pct + 0.2 * (100 - $early_dept_pct) + 0.1 * $hours_pct;
$score = min(100, max(0, round($score)));

if ($score >= 90) {
    $category = "Excellent";
    $badge = "bg-success";
    $print_badge_class = "badge-excellent";
} elseif ($score >= 75) {
    $category = "Good";
    $badge = "bg-primary";
    $print_badge_class = "badge-good";
} elseif ($score >= 50) {
    $category = "Average";
    $badge = "bg-warning text-dark";
    $print_badge_class = "badge-average";
} else {
    $category = "Needs Improvement";
    $badge = "bg-danger";
    $print_badge_class = "badge-poor";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Individual Behavior Analysis Report | Admin Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { 
            --primary-navy: #001f3f; 
            --secondary-blue: #1e3c72; 
            --accent-cyan: #00d2ff;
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
            color: var(--accent-cyan); 
        }
        .main-content { 
            margin-left: 260px; 
            padding: 40px; 
        }
        .card-box {
            background: white; 
            padding: 24px;
            border-radius: 1rem; 
            box-shadow: 0 5px 20px rgba(0,0,0,0.05); 
            margin-bottom: 25px;
        }
        
        /* Metric cards */
        .metric-card {
            border-radius: 1rem;
            color: white;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            border: none;
        }
        .bg-gradient-navy { background: linear-gradient(135deg, #001f3f 0%, #1e3c72 100%); }
        .bg-gradient-success { background: linear-gradient(135deg, #198754 0%, #2bb85d 100%); }
        .bg-gradient-danger { background: linear-gradient(135deg, #dc3545 0%, #f06270 100%); }
        .bg-gradient-warning { background: linear-gradient(135deg, #fd7e14 0%, #ffc107 100%); }
        
        .metric-value {
            font-size: 1.8rem;
            font-weight: 700;
            margin-top: 5px;
        }
        .metric-label {
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.7rem;
            opacity: 0.8;
        }
        
        .table th {
            background-color: #f8f9fa;
            color: var(--primary-navy);
            font-weight: 600;
        }
        
        /* Print rules */
        @media print {
            .sidebar, .filter-card, .btn-print-action, .no-print {
                display: none !important;
            }
            .main-content {
                margin-left: 0 !important;
                padding: 0 !important;
                width: 100% !important;
            }
            body {
                background-color: white !important;
                color: black !important;
                font-size: 11px;
            }
            .card-box {
                box-shadow: none !important;
                border: 1px solid #ccc !important;
                border-radius: 6px !important;
                padding: 15px !important;
                margin-bottom: 15px !important;
                page-break-inside: avoid;
            }
            .metric-card {
                box-shadow: none !important;
                border: 1px solid #ccc !important;
                color: black !important;
                background: none !important;
                padding: 10px !important;
            }
            .metric-value {
                color: black !important;
                font-size: 1.4rem !important;
            }
            .metric-label {
                color: #444 !important;
            }
            .print-header {
                display: block !important;
            }
            .table th {
                background-color: #f2f2f2 !important;
                color: black !important;
                border: 1px solid #ccc !important;
            }
            .table td {
                border: 1px solid #ccc !important;
            }
            .progress {
                border: 1px solid #ccc !important;
                background-color: #e9ecef !important;
            }
        }
        
        @media screen {
            .print-header {
                display: none !important;
            }
        }
        
        /* Consistency print colors */
        .badge-excellent { background-color: #d4edda !important; color: #155724 !important; }
        .badge-good { background-color: #cce5ff !important; color: #004085 !important; }
        .badge-average { background-color: #fff3cd !important; color: #856404 !important; }
        .badge-poor { background-color: #f8d7da !important; color: #721c24 !important; }
    </style>
</head>
<body>

    <!-- SIDEBAR -->
    <div class="sidebar no-print">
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
        <a href="manage_complaints.php" class="nav-link">⚠️ Complaints</a>
        <a href="behavior_analysis.php" class="nav-link active">📈 Behavior Analysis</a>
        <hr>
        <a href="login.php" class="nav-link text-danger">Logout</a>
    </div>

    <!-- MAIN CONTENT -->
    <div class="main-content">
        <?php if (isset($_SESSION['supervisor_mode'])): ?>
            <div class="alert alert-warning text-center fw-bold py-2 mb-4 no-print">
                ⚠️ You are currently in Supervisor View (showing My Team). 
                <a href="admin_view.php" class="alert-link text-decoration-underline ms-2">Switch to Admin View</a>
            </div>
        <?php endif; ?>
        <!-- Print Header -->
        <div class="print-header text-center mb-4 border-bottom pb-2">
            <h1 class="fw-bold">Individual Employee Behavior Report</h1>
            <p class="text-muted mb-0">Period: <?= htmlspecialchars($start_date) ?> to <?= htmlspecialchars($end_date) ?> | Expected Hours: <?= $expected_hours ?> hrs/day</p>
            <small>Generated on: <?= date('Y-m-d H:i:s') ?> | EMS Attendance Portal</small>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-4 no-print">
            <h2 class="fw-bold mb-0">Employee Behavior Report</h2>
            <div class="d-flex gap-2">
                <button class="btn btn-success shadow-sm btn-print-action" onclick="window.print()">🖨️ Download PDF / Print</button>
                <a href="behavior_analysis.php" class="btn btn-outline-secondary shadow-sm btn-print-action">Back to Overview</a>
            </div>
        </div>

        <!-- Filter Card -->
        <div class="card-box p-3 mb-4 filter-card no-print">
            <h5 class="fw-bold mb-3 text-muted">⚙️ Configuration & Employee Selector</h5>
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <label class="form-label small fw-bold">Select Employee</label>
                    <select name="employee_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <?php foreach ($all_employees as $emp): ?>
                            <option value="<?= $emp['id'] ?>" <?= $selected_emp_id == $emp['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($emp['name']) ?> (Code: <?= htmlspecialchars($emp['employee_code']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold">Start Date</label>
                    <input type="date" name="start_date" class="form-control form-control-sm" value="<?= htmlspecialchars($start_date) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold">End Date</label>
                    <input type="date" name="end_date" class="form-control form-control-sm" value="<?= htmlspecialchars($end_date) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold">Start Limit</label>
                    <input type="time" name="official_start" class="form-control form-control-sm" value="<?= htmlspecialchars($official_start) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold">End Limit</label>
                    <input type="time" name="official_end" class="form-control form-control-sm" value="<?= htmlspecialchars($official_end) ?>">
                </div>
                <div class="col-md-2 offset-md-8">
                    <label class="form-label small fw-bold">Expected Hours</label>
                    <input type="number" step="0.5" name="expected_hours" class="form-control form-control-sm" value="<?= htmlspecialchars($expected_hours) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold">Threshold %</label>
                    <input type="number" step="1" name="threshold" class="form-control form-control-sm" value="<?= htmlspecialchars($threshold) ?>">
                </div>
                <div class="col-12 text-end">
                    <button type="submit" class="btn btn-sm btn-primary px-4 shadow-sm">Filter & Recalculate</button>
                </div>
            </form>
        </div>

        <?php if ($emp_details): ?>
            <!-- Employee Profile Summary -->
            <div class="card-box">
                <h4 class="fw-bold mb-3 border-bottom pb-2 text-dark">Staff Profile Summary</h4>
                <div class="row g-3">
                    <div class="col-md-3 col-6">
                        <span class="text-muted small text-uppercase fw-semibold d-block">Full Name</span>
                        <strong class="fs-5 text-dark"><?= htmlspecialchars($emp_details['name']) ?></strong>
                    </div>
                    <div class="col-md-3 col-6">
                        <span class="text-muted small text-uppercase fw-semibold d-block">Employee Code</span>
                        <strong class="fs-5 text-dark"><?= htmlspecialchars($emp_details['employee_code']) ?></strong>
                    </div>
                    <div class="col-md-3 col-6">
                        <span class="text-muted small text-uppercase fw-semibold d-block">Designation</span>
                        <strong class="fs-5 text-dark"><?= htmlspecialchars($emp_details['designation'] ?? 'N/A') ?></strong>
                    </div>
                    <div class="col-md-3 col-6">
                        <span class="text-muted small text-uppercase fw-semibold d-block">Department</span>
                        <strong class="fs-5 text-dark"><?= htmlspecialchars($emp_details['department_name'] ?? 'N/A') ?></strong>
                    </div>
                </div>
            </div>

            <!-- KPI Metric Summary Grid -->
            <div class="row g-4 mb-4">
                <div class="col-md-3 col-6">
                    <div class="metric-card bg-gradient-navy">
                        <span class="metric-label">Behavior Rating</span>
                        <div class="metric-value"><?= $score ?>/100</div>
                        <span class="badge <?= $print_badge_class ?> px-2 py-1 mt-1 d-inline-block"><?= $category ?></span>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="metric-card bg-gradient-success">
                        <span class="metric-label">Attendance Rate</span>
                        <div class="metric-value"><?= $attendance_pct ?>%</div>
                        <span class="small opacity-75"><?= $present_count ?> Pres | <?= $absent_count ?> Abs | <?= $leave_count ?> Lve</span>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="metric-card bg-gradient-danger">
                        <span class="metric-label">Late Arrivals</span>
                        <div class="metric-value"><?= $late_count ?> times</div>
                        <span class="small opacity-75">Punctuality: <?= $punctuality_pct ?>%</span>
                    </div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="metric-card bg-gradient-warning">
                        <span class="metric-label">Early Departures</span>
                        <div class="metric-value"><?= $early_count ?> times</div>
                        <span class="small opacity-75">Early departures rate: <?= $early_dept_pct ?>%</span>
                    </div>
                </div>
            </div>

            <!-- Detailed Breakdowns -->
            <div class="row g-4">
                <!-- Late Arrival Pattern Analysis -->
                <div class="col-md-6">
                    <div class="card-box">
                        <h5 class="fw-bold mb-3 text-danger border-bottom pb-2">⏰ Late Arrival Logs</h5>
                        <div class="table-responsive" style="max-height: 250px; overflow-y: auto;">
                            <table class="table table-hover align-middle table-sm">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Check-In</th>
                                        <th class="text-center">Minutes Late</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($late_records) > 0): ?>
                                        <?php foreach ($late_records as $lr): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($lr['date']) ?></td>
                                                <td><span class="text-danger fw-bold"><?= htmlspecialchars($lr['time']) ?></span></td>
                                                <td class="text-center"><span class="badge bg-danger"><?= $lr['minutes'] ?> min</span></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="3" class="text-center py-4 text-muted small">No late arrivals registered in this period.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Early Departure Analysis -->
                <div class="col-md-6">
                    <div class="card-box">
                        <h5 class="fw-bold mb-3 text-warning border-bottom pb-2">🚶 Early Departure Logs</h5>
                        <div class="table-responsive" style="max-height: 250px; overflow-y: auto;">
                            <table class="table table-hover align-middle table-sm">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Check-Out</th>
                                        <th class="text-center">Minutes Early</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($early_records) > 0): ?>
                                        <?php foreach ($early_records as $er): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($er['date']) ?></td>
                                                <td><span class="text-warning fw-bold"><?= htmlspecialchars($er['time']) ?></span></td>
                                                <td class="text-center"><span class="badge bg-warning text-dark"><?= $er['minutes'] ?> min</span></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="3" class="text-center py-4 text-muted small">No early departures registered in this period.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Approved Leaves -->
                <div class="col-md-6">
                    <div class="card-box">
                        <h5 class="fw-bold mb-3 text-primary border-bottom pb-2">📝 Approved Leaves</h5>
                        <div class="table-responsive" style="max-height: 250px; overflow-y: auto;">
                            <table class="table table-hover align-middle table-sm">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Leave Type</th>
                                        <th>Reason</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($leave_records) > 0): ?>
                                        <?php foreach ($leave_records as $l): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($l['leave_date']) ?></td>
                                                <td><span class="badge bg-info text-dark text-capitalize"><?= htmlspecialchars($l['leave_type']) ?></span></td>
                                                <td><span class="text-muted small"><?= htmlspecialchars($l['reason'] ?: '-') ?></span></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="3" class="text-center py-4 text-muted small">No approved leaves registered in this period.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Daily Hours and Compliance Logs -->
                <div class="col-md-6">
                    <div class="card-box">
                        <h5 class="fw-bold mb-3 text-dark border-bottom pb-2">⏱️ Work Duration Compliance</h5>
                        <div class="table-responsive" style="max-height: 250px; overflow-y: auto;">
                            <table class="table table-hover align-middle table-sm">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th class="text-center">Hours Worked</th>
                                        <th>Compliance Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($attendance_records) > 0): ?>
                                        <?php foreach ($attendance_records as $ar): ?>
                                            <?php if ($ar['worked_hr'] > 0): ?>
                                                <tr>
                                                    <td><?= htmlspecialchars($ar['date']) ?></td>
                                                    <td class="text-center fw-bold"><?= $ar['worked_hr'] ?> hr</td>
                                                    <td>
                                                        <?php if (strpos($ar['hr_status'], 'Overtime') !== false): ?>
                                                            <span class="text-success small"><?= htmlspecialchars($ar['hr_status']) ?></span>
                                                        <?php elseif (strpos($ar['hr_status'], 'Undertime') !== false): ?>
                                                            <span class="text-danger small"><?= htmlspecialchars($ar['hr_status']) ?></span>
                                                        <?php else: ?>
                                                            <span class="text-muted small">On Time (<?= $expected_hours ?> hrs)</span>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="3" class="text-center py-4 text-muted small">No duration logs registered in this period.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Full Attendance Logs List (Entire Period) -->
                <div class="col-12">
                    <div class="card-box">
                        <h5 class="fw-bold mb-3 border-bottom pb-2 text-dark">📑 Period Log Summary</h5>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle table-sm">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Check-In</th>
                                        <th>Check-Out</th>
                                        <th>Worked Hours</th>
                                        <th class="text-center">Lateness</th>
                                        <th class="text-center">Early Departure</th>
                                        <th class="text-center">Log Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($attendance_records) > 0): ?>
                                        <?php foreach ($attendance_records as $ar): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($ar['date']) ?></td>
                                                <td><?= htmlspecialchars($ar['check_in']) ?></td>
                                                <td><?= htmlspecialchars($ar['check_out']) ?></td>
                                                <td><?= $ar['worked_hr'] > 0 ? $ar['worked_hr'] . ' hr' : '-' ?></td>
                                                <td class="text-center">
                                                    <?= $ar['is_late'] ? '<span class="text-danger">+' . $ar['late_min'] . ' min</span>' : '-' ?>
                                                </td>
                                                <td class="text-center">
                                                    <?= $ar['is_early'] ? '<span class="text-warning">-' . $ar['early_min'] . ' min</span>' : '-' ?>
                                                </td>
                                                <td class="text-center">
                                                    <?php 
                                                        $badge_status = 'bg-secondary';
                                                        if ($ar['status'] == 'present') $badge_status = 'bg-success';
                                                        elseif ($ar['status'] == 'late') $badge_status = 'bg-danger';
                                                        elseif ($ar['status'] == 'half_day') $badge_status = 'bg-warning text-dark';
                                                    ?>
                                                    <span class="badge <?= $badge_status ?> text-uppercase" style="font-size: 0.7rem;"><?= htmlspecialchars($ar['status']) ?></span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="7" class="text-center py-4 text-muted">No attendance logs found in this period.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="card-box text-center py-5">
                <p class="text-muted">No employee selected or registered in the system yet.</p>
            </div>
        <?php endif; ?>

        <!-- Footer -->
        <div class="print-header text-center mt-5 pt-3 border-top text-muted small">
            &copy; <?= date('Y') ?> EMS Attendance Portal • Behavior Report Confidential Summary
        </div>
    </div>

    <!-- BOOTSTRAP JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
