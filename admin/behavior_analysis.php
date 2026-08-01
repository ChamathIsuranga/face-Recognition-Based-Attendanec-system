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
   DATE RANGE & CONFIG FILTER HANDLING
   ========================= */
$start_date = mysqli_real_escape_string($conn, $_GET['start_date'] ?? date('Y-m-01')); // Default to first day of current month
$end_date = mysqli_real_escape_string($conn, $_GET['end_date'] ?? date('Y-m-d')); // Default to today
$official_start = mysqli_real_escape_string($conn, $_GET['official_start'] ?? '09:00:00');
$official_end = mysqli_real_escape_string($conn, $_GET['official_end'] ?? '17:00:00');
$expected_hours = floatval($_GET['expected_hours'] ?? 8.0);
$threshold = floatval($_GET['threshold'] ?? 80.0);

// Helper function to calculate exact weekdays (Mon-Fri) in the date range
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
   COMPILING STATISTICS PER EMPLOYEE
   ========================= */
if ($_SESSION['role'] == 'supervisor' || isset($_SESSION['supervisor_mode'])) {
    $emp_query = mysqli_query($conn, "SELECT id, name, employee_code, designation FROM employees WHERE responsible_admin_id = '{$_SESSION['user_id']}' ORDER BY name ASC");
} else {
    $emp_query = mysqli_query($conn, "SELECT id, name, employee_code, designation FROM employees ORDER BY name ASC");
}
$employees_behavior = [];

$total_present_days = 0;
$total_absent_days = 0;
$total_leave_days = 0;
$total_late_arrivals = 0;
$total_early_departures = 0;
$total_duration_seconds = 0;
$total_duration_count = 0;
$total_consistency_score = 0;
$employee_count = 0;

$low_attendance_users = [];
$frequent_late_users = [];
$frequent_early_users = [];

if ($emp_query) {
    while ($emp = mysqli_fetch_assoc($emp_query)) {
        $emp_id = $emp['id'];
        $emp_code = $emp['employee_code'];
        $emp_name = $emp['name'];
        
        // 1. Fetch presents and punch times in period
        $att_res = mysqli_query($conn, "
            SELECT date, check_in_time, check_out_time, status 
            FROM attendance 
            WHERE employee_id = '$emp_id' 
            AND date BETWEEN '$start_date' AND '$end_date'
        ");
        
        $present_count = 0;
        $late_count = 0;
        $early_count = 0;
        $worked_seconds = 0;
        $worked_days_with_hours = 0;
        $overtime_days = 0;
        $undertime_days = 0;
        
        while ($att = mysqli_fetch_assoc($att_res)) {
            $present_count++;
            
            // Late check-in
            if ($att['check_in_time'] && $att['check_in_time'] > $official_start) {
                $late_count++;
            }
            
            // Early departure
            if ($att['check_out_time'] && $att['check_out_time'] < $official_end) {
                $early_count++;
            }
            
            // Working hours calculation
            if ($att['check_in_time'] && $att['check_out_time']) {
                $diff = strtotime($att['check_out_time']) - strtotime($att['check_in_time']);
                if ($diff > 0) {
                    $worked_seconds += $diff;
                    $worked_days_with_hours++;
                    $hours = $diff / 3600;
                    if ($hours > $expected_hours) {
                        $overtime_days++;
                    } elseif ($hours < $expected_hours) {
                        $undertime_days++;
                    }
                }
            }
        }
        
        // 2. Fetch approved leaves in period
        $leave_res = mysqli_query($conn, "
            SELECT COUNT(*) as total 
            FROM leave_requests 
            WHERE employee_id = '$emp_id' 
            AND leave_date BETWEEN '$start_date' AND '$end_date'
            AND status = 'approved'
        ");
        $leave_row = mysqli_fetch_assoc($leave_res);
        $leave_count = intval($leave_row['total'] ?? 0);
        
        // 3. Absent days calculation
        $absent_count = max(0, $expected_workdays - $present_count - $leave_count);
        
        // 4. Rate computations
        $net_expected_days = max(1, $expected_workdays - $leave_count);
        $attendance_pct = min(100, round(($present_count / $net_expected_days) * 100, 1));
        
        $punctuality_pct = $present_count > 0 ? round((($present_count - $late_count) / $present_count) * 100, 1) : 100;
        $early_dept_pct = $present_count > 0 ? round(($early_count / $present_count) * 100, 1) : 0;
        
        $avg_daily_hours = $worked_days_with_hours > 0 ? ($worked_seconds / $worked_days_with_hours) / 3600 : 0;
        $hours_pct = $expected_hours > 0 ? min(100, ($avg_daily_hours / $expected_hours) * 100) : 100;
        
        // 5. Behavior Consistency Score calculation
        $score = 0.4 * $attendance_pct + 0.3 * $punctuality_pct + 0.2 * (100 - $early_dept_pct) + 0.1 * $hours_pct;
        $score = min(100, max(0, round($score)));
        
        // 6. Classification
        if ($score >= 90) {
            $category = "Excellent";
            $badge = "bg-success";
        } elseif ($score >= 75) {
            $category = "Good";
            $badge = "bg-primary";
        } elseif ($score >= 50) {
            $category = "Average";
            $badge = "bg-warning text-dark";
        } else {
            $category = "Needs Improvement";
            $badge = "bg-danger";
        }
        
        // Add to critical alerts if filters are met
        if ($attendance_pct < $threshold) {
            $low_attendance_users[] = ['name' => $emp_name, 'pct' => $attendance_pct, 'code' => $emp_code];
        }
        if ($late_count >= 3) {
            $frequent_late_users[] = ['name' => $emp_name, 'count' => $late_count, 'code' => $emp_code];
        }
        if ($early_count >= 3) {
            $frequent_early_users[] = ['name' => $emp_name, 'count' => $early_count, 'code' => $emp_code];
        }
        
        // Accumulate overall numbers
        $total_present_days += $present_count;
        $total_absent_days += $absent_count;
        $total_leave_days += $leave_count;
        $total_late_arrivals += $late_count;
        $total_early_departures += $early_count;
        $total_duration_seconds += $worked_seconds;
        $total_duration_count += $worked_days_with_hours;
        $total_consistency_score += $score;
        $employee_count++;
        
        $employees_behavior[] = [
            'name' => $emp_name,
            'code' => $emp_code,
            'designation' => $emp['designation'],
            'present' => $present_count,
            'absent' => $absent_count,
            'leave' => $leave_count,
            'attendance_pct' => $attendance_pct,
            'punctuality_pct' => $punctuality_pct,
            'early_dept_pct' => $early_dept_pct,
            'avg_hours' => round($avg_daily_hours, 1),
            'score' => $score,
            'category' => $category,
            'badge' => $badge,
            'overtime' => $overtime_days,
            'undertime' => $undertime_days
        ];
    }
}

// Global averages
$avg_attendance_pct = $employee_count > 0 ? round(array_sum(array_column($employees_behavior, 'attendance_pct')) / $employee_count, 1) : 0;
$avg_consistency_score = $employee_count > 0 ? round($total_consistency_score / $employee_count) : 0;
$avg_working_hours = $total_duration_count > 0 ? round(($total_duration_seconds / $total_duration_count) / 3600, 1) : 0;

/* =========================
   TREND CHARTS DATA QUERY
   ========================= */
// 1. Weekly checkins, lates, and earlies
$weekly_trend_query = mysqli_query($conn, "
    SELECT DAYNAME(date) as day_name, WEEKDAY(date) as weekday_index, 
           COUNT(*) as total_checkins,
           SUM(CASE WHEN check_in_time > '$official_start' THEN 1 ELSE 0 END) as late_checkins,
           SUM(CASE WHEN check_out_time < '$official_end' AND check_out_time IS NOT NULL THEN 1 ELSE 0 END) as early_checkouts
    FROM attendance 
    WHERE date BETWEEN '$start_date' AND '$end_date'
    GROUP BY day_name, weekday_index
    ORDER BY weekday_index ASC
");
$weekly_chart_labels = [];
$weekly_chart_checkins = [];
$weekly_chart_lates = [];
$weekly_chart_earlies = [];
$days_map = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
$weekly_temp = [];
foreach ($days_map as $d) {
    $weekly_temp[$d] = ['checkins' => 0, 'lates' => 0, 'earlies' => 0];
}
while ($row = mysqli_fetch_assoc($weekly_trend_query)) {
    $weekly_temp[$row['day_name']] = [
        'checkins' => intval($row['total_checkins']),
        'lates' => intval($row['late_checkins']),
        'earlies' => intval($row['early_checkouts'])
    ];
}
foreach ($weekly_temp as $d => $vals) {
    $weekly_chart_labels[] = $d;
    $weekly_chart_checkins[] = $vals['checkins'];
    $weekly_chart_lates[] = $vals['lates'];
    $weekly_chart_earlies[] = $vals['earlies'];
}

// 2. Monthly checkins, lates, and earlies (last 6 months)
$monthly_trend_query = mysqli_query($conn, "
    SELECT DATE_FORMAT(date, '%Y-%m') as ym, DATE_FORMAT(date, '%M %Y') as month_name,
           COUNT(*) as total_checkins,
           SUM(CASE WHEN check_in_time > '$official_start' THEN 1 ELSE 0 END) as late_checkins,
           SUM(CASE WHEN check_out_time < '$official_end' AND check_out_time IS NOT NULL THEN 1 ELSE 0 END) as early_checkouts
    FROM attendance 
    WHERE date >= DATE_SUB('$end_date', INTERVAL 6 MONTH)
    GROUP BY ym, month_name
    ORDER BY ym ASC
");
$monthly_chart_labels = [];
$monthly_chart_checkins = [];
$monthly_chart_lates = [];
$monthly_chart_earlies = [];
while ($row = mysqli_fetch_assoc($monthly_trend_query)) {
    $monthly_chart_labels[] = $row['month_name'];
    $monthly_chart_checkins[] = intval($row['total_checkins']);
    $monthly_chart_lates[] = intval($row['late_checkins']);
    $monthly_chart_earlies[] = intval($row['early_checkouts']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Behavior & Consistency Analysis | Admin Portal</title>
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
        
        /* Premium Gradient Metric Cards */
        .metric-card {
            border-radius: 1rem;
            color: white;
            padding: 24px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.08);
            position: relative;
            overflow: hidden;
            border: none;
            transition: transform 0.3s ease;
        }
        .metric-card:hover {
            transform: translateY(-5px);
        }
        .metric-card::after {
            content: '';
            position: absolute;
            width: 100px;
            height: 100px;
            background: rgba(255,255,255,0.05);
            border-radius: 50%;
            top: -20px;
            right: -20px;
        }
        .bg-gradient-navy { background: linear-gradient(135deg, #001f3f 0%, #1e3c72 100%); }
        .bg-gradient-success { background: linear-gradient(135deg, #198754 0%, #2bb85d 100%); }
        .bg-gradient-danger { background: linear-gradient(135deg, #dc3545 0%, #f06270 100%); }
        .bg-gradient-warning { background: linear-gradient(135deg, #fd7e14 0%, #ffc107 100%); }
        
        .metric-value {
            font-size: 2.3rem;
            font-weight: 700;
            margin-top: 10px;
        }
        .metric-label {
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.75rem;
            opacity: 0.8;
            letter-spacing: 0.5px;
        }
        
        /* Tabs styling */
        .nav-tabs {
            border-bottom: 2px solid #dee2e6;
        }
        .nav-tabs .nav-link {
            border: none;
            color: #495057;
            font-weight: 600;
            padding: 12px 20px;
            transition: 0.3s;
            border-radius: 0;
            border-bottom: 3px solid transparent;
        }
        .nav-tabs .nav-link:hover {
            background: none;
            color: var(--secondary-blue);
        }
        .nav-tabs .nav-link.active {
            background: none;
            color: var(--secondary-blue);
            border-bottom: 3px solid var(--secondary-blue);
        }
        
        .table th {
            background-color: #f8f9fa;
            color: var(--primary-navy);
            font-weight: 600;
            border-bottom: 2px solid #dee2e6;
        }
        
        /* Collapsible Filters */
        .filter-header {
            cursor: pointer;
            user-select: none;
        }
        
        /* Consistency Badges */
        .badge-excellent { background-color: #d4edda; color: #155724; }
        .badge-good { background-color: #cce5ff; color: #004085; }
        .badge-average { background-color: #fff3cd; color: #856404; }
        .badge-poor { background-color: #f8d7da; color: #721c24; }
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
        <a href="manage_complaints.php" class="nav-link">⚠️ Complaints</a>
        <a href="behavior_analysis.php" class="nav-link active">📈 Behavior Analysis</a>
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
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="fw-bold mb-0">Behavior Analysis Dashboard</h2>
            <a href="employee_behavior_report.php" class="btn btn-primary shadow-sm">Employee Behavior Report</a>
        </div>

        <!-- Collapsible Settings & Filters -->
        <div class="card-box p-3 mb-4">
            <div class="d-flex justify-content-between align-items-center filter-header" data-bs-toggle="collapse" data-bs-target="#filterPanel">
                <h5 class="fw-bold mb-0 text-muted">⚙️ Settings & Period Filter</h5>
                <span class="text-secondary small">Click to Expand/Collapse</span>
            </div>
            
            <div class="collapse show mt-3" id="filterPanel">
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">Start Date</label>
                        <input type="date" name="start_date" class="form-control form-control-sm" value="<?= htmlspecialchars($start_date) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">End Date</label>
                        <input type="date" name="end_date" class="form-control form-control-sm" value="<?= htmlspecialchars($end_date) ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold">Start Time Limit</label>
                        <input type="time" name="official_start" class="form-control form-control-sm" value="<?= htmlspecialchars($official_start) ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold">End Time Limit</label>
                        <input type="time" name="official_end" class="form-control form-control-sm" value="<?= htmlspecialchars($official_end) ?>">
                    </div>
                    <div class="col-md-1">
                        <label class="form-label small fw-bold">Work Hours</label>
                        <input type="number" step="0.5" name="expected_hours" class="form-control form-control-sm" value="<?= htmlspecialchars($expected_hours) ?>">
                    </div>
                    <div class="col-md-1">
                        <label class="form-label small fw-bold">Threshold %</label>
                        <input type="number" step="1" name="threshold" class="form-control form-control-sm" value="<?= htmlspecialchars($threshold) ?>">
                    </div>
                    <div class="col-12 text-end">
                        <a href="behavior_analysis.php" class="btn btn-sm btn-outline-secondary px-3 me-2">Reset Defaults</a>
                        <button type="submit" class="btn btn-sm btn-primary px-4 shadow-sm">Apply Configuration</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- 8 Metric Cards Overview Grid -->
        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="metric-card bg-gradient-navy">
                    <span class="metric-label">Total Present Days</span>
                    <div class="metric-value"><?= $total_present_days ?></div>
                    <span class="small opacity-75">Checked-in days</span>
                </div>
            </div>
            <div class="col-md-3">
                <div class="metric-card bg-gradient-danger">
                    <span class="metric-label">Total Absent Days</span>
                    <div class="metric-value"><?= $total_absent_days ?></div>
                    <span class="small opacity-75">Workdays missed</span>
                </div>
            </div>
            <div class="col-md-3">
                <div class="metric-card bg-gradient-warning">
                    <span class="metric-label">Total Leave Days</span>
                    <div class="metric-value"><?= $total_leave_days ?></div>
                    <span class="small opacity-75">Approved leaves</span>
                </div>
            </div>
            <div class="col-md-3">
                <div class="metric-card bg-gradient-success">
                    <span class="metric-label">Attendance Rate</span>
                    <div class="metric-value"><?= $avg_attendance_pct ?>%</div>
                    <span class="small opacity-75">Roster average</span>
                </div>
            </div>
            <div class="col-md-3">
                <div class="metric-card bg-gradient-danger">
                    <span class="metric-label">Late Arrivals</span>
                    <div class="metric-value"><?= $total_late_arrivals ?></div>
                    <span class="small opacity-75">Check-ins past <?= substr($official_start, 0, 5) ?></span>
                </div>
            </div>
            <div class="col-md-3">
                <div class="metric-card bg-gradient-warning">
                    <span class="metric-label">Early Departures</span>
                    <div class="metric-value"><?= $total_early_departures ?></div>
                    <span class="small opacity-75">Check-outs before <?= substr($official_end, 0, 5) ?></span>
                </div>
            </div>
            <div class="col-md-3">
                <div class="metric-card bg-gradient-navy">
                    <span class="metric-label">Avg Daily Hours</span>
                    <div class="metric-value"><?= $avg_working_hours ?> hr</div>
                    <span class="small opacity-75">Expected: <?= $expected_hours ?> hrs</span>
                </div>
            </div>
            <div class="col-md-3">
                <div class="metric-card bg-gradient-success">
                    <span class="metric-label">Consistency Score</span>
                    <div class="metric-value"><?= $avg_consistency_score ?>/100</div>
                    <span class="small opacity-75">Punctuality rating</span>
                </div>
            </div>
        </div>

        <!-- Warnings & Critical Alerts Panel -->
        <?php if (count($low_attendance_users) > 0 || count($frequent_late_users) > 0 || count($frequent_early_users) > 0): ?>
            <div class="card-box border-start border-danger border-4">
                <h5 class="fw-bold text-danger mb-3">⚠️ Behavior Watchlist Alerts</h5>
                <div class="row g-3">
                    <?php if (count($low_attendance_users) > 0): ?>
                        <div class="col-md-4">
                            <div class="alert alert-danger border-0 p-2 shadow-sm mb-0">
                                <strong class="small d-block text-danger mb-1">🚨 Attendance Below Threshold (<?= $threshold ?>%)</strong>
                                <ul class="mb-0 ps-3 small text-dark">
                                    <?php foreach (array_slice($low_attendance_users, 0, 5) as $u): ?>
                                        <li><?= htmlspecialchars($u['name']) ?> (<?= $u['pct'] ?>%)</li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if (count($frequent_late_users) > 0): ?>
                        <div class="col-md-4">
                            <div class="alert alert-warning border-0 p-2 shadow-sm mb-0 text-dark">
                                <strong class="small d-block text-warning-emphasis mb-1">⏰ Frequent Lateness (>= 3 times)</strong>
                                <ul class="mb-0 ps-3 small text-dark">
                                    <?php foreach (array_slice($frequent_late_users, 0, 5) as $u): ?>
                                        <li><?= htmlspecialchars($u['name']) ?> (<?= $u['count'] ?> times)</li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if (count($frequent_early_users) > 0): ?>
                        <div class="col-md-4">
                            <div class="alert alert-secondary border-0 p-2 shadow-sm mb-0">
                                <strong class="small d-block text-secondary-emphasis mb-1">🚶 Frequent Early Departures (>= 3 times)</strong>
                                <ul class="mb-0 ps-3 small text-dark">
                                    <?php foreach (array_slice($frequent_early_users, 0, 5) as $u): ?>
                                        <li><?= htmlspecialchars($u['name']) ?> (<?= $u['count'] ?> times)</li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Detailed Tabs Panel -->
        <div class="card-box p-4">
            <nav class="nav nav-tabs mb-4" id="analysisTabs" role="tablist">
                <button class="nav-link active" id="scoreboard-tab" data-bs-toggle="tab" data-bs-target="#scoreboard" type="button" role="tab">🏆 Scoreboard</button>
                <button class="nav-link" id="lateness-tab" data-bs-toggle="tab" data-bs-target="#lateness" type="button" role="tab">⏰ Late Arrivals</button>
                <button class="nav-link" id="early-tab" data-bs-toggle="tab" data-bs-target="#early" type="button" role="tab">🚶 Early Departures</button>
                <button class="nav-link" id="hours-tab" data-bs-toggle="tab" data-bs-target="#hours" type="button" role="tab">⏱️ Working Hours</button>
                <button class="nav-link" id="trends-tab" data-bs-toggle="tab" data-bs-target="#trends" type="button" role="tab">📈 Trend Charts</button>
            </nav>

            <div class="tab-content" id="analysisTabsContent">
                <!-- Tab 1: Scoreboard -->
                <div class="tab-pane fade show active" id="scoreboard" role="tabpanel">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Staff Member</th>
                                    <th>Code</th>
                                    <th class="text-center">Present</th>
                                    <th class="text-center">Absent</th>
                                    <th class="text-center">Leave</th>
                                    <th class="text-center">Attendance %</th>
                                    <th class="text-center">Avg Hours</th>
                                    <th class="text-center">Score (0-100)</th>
                                    <th class="text-center">Classification</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($employees_behavior) > 0): ?>
                                    <?php foreach ($employees_behavior as $e): ?>
                                        <tr>
                                            <td>
                                                <strong class="d-block text-dark"><?= htmlspecialchars($e['name']) ?></strong>
                                                <span class="text-muted small"><?= htmlspecialchars($e['designation'] ?? 'Staff') ?></span>
                                            </td>
                                            <td><strong><?= htmlspecialchars($e['code']) ?></strong></td>
                                            <td class="text-center text-success fw-bold"><?= $e['present'] ?></td>
                                            <td class="text-center text-danger fw-bold"><?= $e['absent'] ?></td>
                                            <td class="text-center text-warning fw-bold"><?= $e['leave'] ?></td>
                                            <td class="text-center fw-semibold"><?= $e['attendance_pct'] ?>%</td>
                                            <td class="text-center"><?= $e['avg_hours'] ?> hr</td>
                                            <td class="text-center">
                                                <div class="progress" style="height: 15px; border-radius: 5px;">
                                                    <div class="progress-bar <?= $e['badge'] ?>" role="progressbar" style="width: <?= $e['score'] ?>%" aria-valuenow="<?= $e['score'] ?>" aria-valuemin="0" aria-valuemax="100"><?= $e['score'] ?></div>
                                                </div>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge <?= $e['badge'] ?> px-3 py-2"><?= $e['category'] ?></span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="9" class="text-center py-4 text-muted">No behavioral data found.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Tab 2: Lateness -->
                <div class="tab-pane fade" id="lateness" role="tabpanel">
                    <h5 class="fw-bold mb-3 text-secondary">Late Arrival Pattern Analysis</h5>
                    <p class="text-muted small">Compare check-in punch times against the official limit of <strong><?= substr($official_start, 0, 5) ?></strong>. Frequent lateness flags staff checking in late $\ge 3$ times.</p>
                    <div class="table-responsive mt-3">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Staff Member</th>
                                    <th>Code</th>
                                    <th class="text-center">Total Present Days</th>
                                    <th class="text-center">Late Check-ins</th>
                                    <th class="text-center">Punctuality Rate %</th>
                                    <th class="text-center">Flag Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($employees_behavior) > 0): ?>
                                    <?php foreach ($employees_behavior as $e): ?>
                                        <?php 
                                            $late_count = $e['present'] - round(($e['punctuality_pct'] * $e['present']) / 100);
                                        ?>
                                        <tr>
                                            <td><strong><?= htmlspecialchars($e['name']) ?></strong></td>
                                            <td><?= htmlspecialchars($e['code']) ?></td>
                                            <td class="text-center"><?= $e['present'] ?></td>
                                            <td class="text-center text-danger fw-bold"><?= $late_count ?></td>
                                            <td class="text-center fw-semibold <?= $e['punctuality_pct'] < 80 ? 'text-danger' : 'text-success' ?>"><?= $e['punctuality_pct'] ?>%</td>
                                            <td class="text-center">
                                                <?php if ($late_count >= 3): ?>
                                                    <span class="badge bg-danger">🚨 Frequently Late</span>
                                                <?php else: ?>
                                                    <span class="badge bg-success">✅ On Time</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Tab 3: Early Departures -->
                <div class="tab-pane fade" id="early" role="tabpanel">
                    <h5 class="fw-bold mb-3 text-secondary">Early Departure Analysis</h5>
                    <p class="text-muted small">Highlights staff checking out before the official time of <strong><?= substr($official_end, 0, 5) ?></strong>.</p>
                    <div class="table-responsive mt-3">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Staff Member</th>
                                    <th>Code</th>
                                    <th class="text-center">Total Present Days</th>
                                    <th class="text-center">Early Departures</th>
                                    <th class="text-center">Early Departure Rate %</th>
                                    <th class="text-center">Flag Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($employees_behavior) > 0): ?>
                                    <?php foreach ($employees_behavior as $e): ?>
                                        <?php 
                                            $early_count = round(($e['early_dept_pct'] * $e['present']) / 100);
                                        ?>
                                        <tr>
                                            <td><strong><?= htmlspecialchars($e['name']) ?></strong></td>
                                            <td><?= htmlspecialchars($e['code']) ?></td>
                                            <td class="text-center"><?= $e['present'] ?></td>
                                            <td class="text-center text-warning fw-bold"><?= $early_count ?></td>
                                            <td class="text-center fw-semibold"><?= $e['early_dept_pct'] ?>%</td>
                                            <td class="text-center">
                                                <?php if ($early_count >= 3): ?>
                                                    <span class="badge bg-warning text-dark">⚠️ Leaves Early</span>
                                                <?php else: ?>
                                                    <span class="badge bg-success">✅ Consistent Check-out</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Tab 4: Working Hours -->
                <div class="tab-pane fade" id="hours" role="tabpanel">
                    <h5 class="fw-bold mb-3 text-secondary">Working Hours & Overtime Analysis</h5>
                    <p class="text-muted small">Tracks work duration based on daily punch records. Benchmark limit: <strong><?= $expected_hours ?> hrs/day</strong>.</p>
                    <div class="table-responsive mt-3">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Staff Member</th>
                                    <th>Code</th>
                                    <th class="text-center">Average Daily Hours</th>
                                    <th class="text-center">Overtime Days</th>
                                    <th class="text-center">Undertime Days</th>
                                    <th class="text-center">Compliance</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($employees_behavior) > 0): ?>
                                    <?php foreach ($employees_behavior as $e): ?>
                                        <tr>
                                            <td><strong><?= htmlspecialchars($e['name']) ?></strong></td>
                                            <td><?= htmlspecialchars($e['code']) ?></td>
                                            <td class="text-center fw-semibold"><?= $e['avg_hours'] ?> hr</td>
                                            <td class="text-center text-success fw-bold"><?= $e['overtime'] ?></td>
                                            <td class="text-center text-danger fw-bold"><?= $e['undertime'] ?></td>
                                            <td class="text-center">
                                                <?php if ($e['avg_hours'] >= $expected_hours): ?>
                                                    <span class="badge bg-success">Excellent (>= <?= $expected_hours ?> hrs)</span>
                                                <?php elseif ($e['avg_hours'] >= $expected_hours - 1.0): ?>
                                                    <span class="badge bg-warning text-dark">Average</span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger">Needs Review</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Tab 5: Trends Charts -->
                <div class="tab-pane fade" id="trends" role="tabpanel">
                    <div class="row g-4 mt-1">
                        <div class="col-md-6">
                            <div class="p-3 border rounded bg-light" style="height: 350px; position: relative;">
                                <h6 class="fw-bold text-center text-dark mb-3">Weekly Check-in distribution & Lateness</h6>
                                <canvas id="weeklyChart"></canvas>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-3 border rounded bg-light" style="height: 350px; position: relative;">
                                <h6 class="fw-bold text-center text-dark mb-3">Monthly Historical Behavior (Last 6 Months)</h6>
                                <canvas id="monthlyChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- BOOTSTRAP JS AND CHART.JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <script>
        // Chart.js Weekly Configuration
        const ctxWeekly = document.getElementById('weeklyChart').getContext('2d');
        const weeklyChart = new Chart(ctxWeekly, {
            type: 'bar',
            data: {
                labels: <?= json_encode($weekly_chart_labels) ?>,
                datasets: [
                    {
                        label: 'Total Check-ins',
                        data: <?= json_encode($weekly_chart_checkins) ?>,
                        backgroundColor: 'rgba(30, 60, 114, 0.75)',
                        borderColor: '#1e3c72',
                        borderWidth: 1.5,
                        borderRadius: 4
                    },
                    {
                        label: 'Late Arrivals',
                        data: <?= json_encode($weekly_chart_lates) ?>,
                        backgroundColor: 'rgba(220, 53, 69, 0.75)',
                        borderColor: '#dc3545',
                        borderWidth: 1.5,
                        borderRadius: 4
                    },
                    {
                        label: 'Early Departures',
                        data: <?= json_encode($weekly_chart_earlies) ?>,
                        backgroundColor: 'rgba(255, 193, 7, 0.75)',
                        borderColor: '#ffc107',
                        borderWidth: 1.5,
                        borderRadius: 4
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 12, font: { family: 'Inter' } } }
                },
                scales: {
                    y: { 
                        beginAtZero: true, 
                        ticks: { precision: 0 },
                        grid: { color: '#eaeaea' }
                    },
                    x: {
                        grid: { display: false }
                    }
                }
            }
        });

        // Chart.js Monthly Configuration
        const ctxMonthly = document.getElementById('monthlyChart').getContext('2d');
        const monthlyChart = new Chart(ctxMonthly, {
            type: 'line',
            data: {
                labels: <?= json_encode($monthly_chart_labels) ?>,
                datasets: [
                    {
                        label: 'Total Check-ins',
                        data: <?= json_encode($monthly_chart_checkins) ?>,
                        borderColor: '#1e3c72',
                        backgroundColor: 'rgba(30, 60, 114, 0.1)',
                        borderWidth: 2,
                        tension: 0.35,
                        fill: true
                    },
                    {
                        label: 'Late Arrivals',
                        data: <?= json_encode($monthly_chart_lates) ?>,
                        borderColor: '#dc3545',
                        backgroundColor: 'transparent',
                        borderWidth: 2,
                        tension: 0.35
                    },
                    {
                        label: 'Early Departures',
                        data: <?= json_encode($monthly_chart_earlies) ?>,
                        borderColor: '#ffc107',
                        backgroundColor: 'transparent',
                        borderWidth: 2,
                        tension: 0.35
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 12, font: { family: 'Inter' } } }
                },
                scales: {
                    y: { 
                        beginAtZero: true, 
                        ticks: { precision: 0 },
                        grid: { color: '#eaeaea' }
                    },
                    x: {
                        grid: { display: false }
                    }
                }
            }
        });
    </script>
</body>
</html>
