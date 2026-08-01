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
   1. DAILY LATE ATTENDANCE FILTER
========================= */
$filter_date = mysqli_real_escape_string($conn, $_GET['filter_date'] ?? date('Y-m-d'));

if ($_SESSION['role'] == 'supervisor' || isset($_SESSION['supervisor_mode'])) {
    $daily_late_query = mysqli_query($conn, "
        SELECT 
            att.date,
            att.check_in_time,
            att.status,
            att.device,
            emp.name as employee_name,
            att.employee_code
        FROM attendance att
        JOIN employees emp ON att.employee_id = emp.id
        WHERE att.date = '$filter_date' AND att.status IN ('late', 'half_day') AND emp.responsible_admin_id = '{$_SESSION['user_id']}'
        ORDER BY att.check_in_time ASC
    ");
} else {
    $daily_late_query = mysqli_query($conn, "
        SELECT 
            att.date,
            att.check_in_time,
            att.status,
            att.device,
            emp.name as employee_name,
            att.employee_code
        FROM attendance att
        JOIN employees emp ON att.employee_id = emp.id
        WHERE att.date = '$filter_date' AND att.status IN ('late', 'half_day')
        ORDER BY att.check_in_time ASC
    ");
}

/* =========================
   2. EMPLOYEE-WISE RATES FILTER
========================= */
$from_date = mysqli_real_escape_string($conn, $_GET['from_date'] ?? date('Y-m-01'));
$to_date = mysqli_real_escape_string($conn, $_GET['to_date'] ?? date('Y-m-d'));

// Function to calculate working days excluding Sunday
function get_working_days($from, $to) {
    try {
        $start = new DateTime($from);
        $end = new DateTime($to);
        if ($start > $end) {
            // Swap dates if range is invalid
            $temp = $start;
            $start = $end;
            $end = $temp;
        }
        $end->modify('+1 day'); // include end date
        $working_days = 0;
        $period = new DatePeriod($start, new DateInterval('P1D'), $end);
        foreach ($period as $dt) {
            if ($dt->format('N') != 7) { // 7 is Sunday
                $working_days++;
            }
        }
        return max(1, $working_days);
    } catch (Exception $e) {
        return 1;
    }
}

$working_days = get_working_days($from_date, $to_date);

if ($_SESSION['role'] == 'supervisor' || isset($_SESSION['supervisor_mode'])) {
    $rates_query = mysqli_query($conn, "
        SELECT 
            e.id,
            e.employee_code,
            e.name,
            (SELECT COUNT(*) FROM attendance a WHERE e.id = a.employee_id AND a.date BETWEEN '$from_date' AND '$to_date' AND a.status IN ('present', 'late', 'half_day')) as total_present,
            (SELECT COUNT(*) FROM attendance a WHERE e.id = a.employee_id AND a.date BETWEEN '$from_date' AND '$to_date' AND a.status IN ('late', 'half_day')) as total_late,
            (SELECT COUNT(*) FROM leave_requests lr WHERE lr.employee_id = e.id AND lr.status = 'approved' AND lr.leave_date BETWEEN '$from_date' AND '$to_date') as total_leaves
        FROM employees e
        WHERE e.responsible_admin_id = '{$_SESSION['user_id']}'
        ORDER BY e.name ASC
    ");
} else {
    $rates_query = mysqli_query($conn, "
        SELECT 
            e.id,
            e.employee_code,
            e.name,
            (SELECT COUNT(*) FROM attendance a WHERE e.id = a.employee_id AND a.date BETWEEN '$from_date' AND '$to_date' AND a.status IN ('present', 'late', 'half_day')) as total_present,
            (SELECT COUNT(*) FROM attendance a WHERE e.id = a.employee_id AND a.date BETWEEN '$from_date' AND '$to_date' AND a.status IN ('late', 'half_day')) as total_late,
            (SELECT COUNT(*) FROM leave_requests lr WHERE lr.employee_id = e.id AND lr.status = 'approved' AND lr.leave_date BETWEEN '$from_date' AND '$to_date') as total_leaves
        FROM employees e
        ORDER BY e.name ASC
    ");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Late Attendance & Rates Details | Admin Portal</title>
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
        .badge-present { background-color: #d4edda; color: #155724; }
        .badge-late { background-color: #fff3cd; color: #856404; }
        .badge-half-day { background-color: #f8d7da; color: #721c24; }

        /* Custom Rates Badges */
        .badge-low-rate { background-color: #e2f9e9; color: #1e7e34; font-weight: 600; font-size: 0.85rem; padding: 6px 12px; border-radius: 6px; }
        .badge-medium-rate { background-color: #fff3cd; color: #856404; font-weight: 600; font-size: 0.85rem; padding: 6px 12px; border-radius: 6px; }
        .badge-high-rate { background-color: #fce8e6; color: #c53929; font-weight: 600; font-size: 0.85rem; padding: 6px 12px; border-radius: 6px; }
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
            <h2 class="fw-bold mb-0">Late Attendance Details & Rates</h2>
            <a href="behavior_analysis.php" class="btn btn-secondary shadow-sm">← Back to Behavior Analysis</a>
        </div>

        <!-- SECTION 1: DAILY LATE ATTENDANCE DETAILS -->
        <div class="card-box mb-4">
            <h4 class="fw-bold mb-3" style="color: var(--primary-navy);">Daily Late Attendance Logs</h4>
            <p class="text-secondary small">Select a date to view all late or half-day attendance logs for that day.</p>
            
            <form method="GET" class="row align-items-end g-3 mb-4">
                <!-- Keep date range parameters in query string to preserve that section's state -->
                <input type="hidden" name="from_date" value="<?= htmlspecialchars($from_date) ?>">
                <input type="hidden" name="to_date" value="<?= htmlspecialchars($to_date) ?>">
                
                <div class="col-md-4">
                    <label class="form-label fw-semibold text-secondary">Select Date</label>
                    <input type="date" name="filter_date" class="form-control" value="<?= htmlspecialchars($filter_date) ?>" required>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary w-100 shadow-sm">Show Logs</button>
                    <a href="late_attendance_details.php?from_date=<?= urlencode($from_date) ?>&to_date=<?= urlencode($to_date) ?>" class="btn btn-outline-secondary w-50">Reset</a>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Employee Code</th>
                            <th>Employee Name</th>
                            <th>Check-In Time</th>
                            <th>Status</th>
                            <th>Device</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($daily_late_query) > 0): ?>
                            <?php while ($row = mysqli_fetch_assoc($daily_late_query)): ?>
                                <?php 
                                    $status_class = 'badge-late';
                                    if ($row['status'] == 'half_day') $status_class = 'badge-half-day';
                                ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($row['employee_code']) ?></strong></td>
                                    <td><?= htmlspecialchars($row['employee_name']) ?></td>
                                    <td><?= htmlspecialchars($row['check_in_time']) ?></td>
                                    <td><span class="badge <?= $status_class ?> px-3 py-2"><?= ucfirst(htmlspecialchars($row['status'])) ?></span></td>
                                    <td><span class="text-capitalize text-muted small"><?= htmlspecialchars($row['device']) ?></span></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted py-4">No late logs registered on <?= htmlspecialchars(date('F j, Y', strtotime($filter_date))) ?>.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- SECTION 2: EMPLOYEE-WISE ATTENDANCE RATES -->
        <div class="card-box">
            <h4 class="fw-bold mb-3" style="color: var(--primary-navy);">Employee Attendance & Absence Rates</h4>
            <p class="text-secondary small">Specify a date range (excluding Sundays) to calculate employee wise metrics like late attendance rate and absent rate.</p>
            
            <form method="GET" class="row align-items-end g-3 mb-4">
                <!-- Keep daily filter parameter in query string to preserve that section's state -->
                <input type="hidden" name="filter_date" value="<?= htmlspecialchars($filter_date) ?>">
                
                <div class="col-md-4">
                    <label class="form-label fw-semibold text-secondary">From Date</label>
                    <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($from_date) ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold text-secondary">To Date</label>
                    <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($to_date) ?>" required>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary w-100 shadow-sm">Calculate Rates</button>
                    <a href="late_attendance_details.php?filter_date=<?= urlencode($filter_date) ?>" class="btn btn-outline-secondary w-50">Reset</a>
                </div>
            </form>

            <div class="alert alert-info py-2 px-3 mb-3 border-0 small">
                <strong>Working Days in Selected Period:</strong> <?= $working_days ?> day(s) (Sundays excluded)
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Name</th>
                            <th class="text-center">Present Days</th>
                            <th class="text-center">Late Days</th>
                            <th class="text-center">Late Rate (%)</th>
                            <th class="text-center">Absent Days</th>
                            <th class="text-center">Absent Rate (%)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($rates_query) > 0): ?>
                            <?php while ($row = mysqli_fetch_assoc($rates_query)): ?>
                                <?php 
                                    $present = intval($row['total_present']);
                                    $late = intval($row['total_late']);
                                    $leaves = intval($row['total_leaves']);
                                    
                                    // Absent Days calculation matching business logic
                                    $absent = max(0, $working_days - $present - $leaves);

                                    // Compute rates
                                    $late_rate = $present > 0 ? round(($late / $present) * 100, 1) : 0;
                                    $absent_rate = round(($absent / $working_days) * 100, 1);

                                    // Determine styling badges for rates
                                    // Late Rate classes
                                    $late_badge_class = 'badge-low-rate';
                                    if ($late_rate > 25) {
                                        $late_badge_class = 'badge-high-rate';
                                    } elseif ($late_rate > 10) {
                                        $late_badge_class = 'badge-medium-rate';
                                    }

                                    // Absent Rate classes
                                    $absent_badge_class = 'badge-low-rate';
                                    if ($absent_rate > 15) {
                                        $absent_badge_class = 'badge-high-rate';
                                    } elseif ($absent_rate > 5) {
                                        $absent_badge_class = 'badge-medium-rate';
                                    }
                                ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($row['employee_code']) ?></strong></td>
                                    <td><?= htmlspecialchars($row['name']) ?></td>
                                    <td class="text-center"><?= $present ?></td>
                                    <td class="text-center"><?= $late ?></td>
                                    <td class="text-center">
                                        <span class="<?= $late_badge_class ?>"><?= $late_rate ?>%</span>
                                    </td>
                                    <td class="text-center"><?= $absent ?> <span class="text-muted small">(<?= $leaves ?> leaves)</span></td>
                                    <td class="text-center">
                                        <span class="<?= $absent_badge_class ?>"><?= $absent_rate ?>%</span>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">No employees registered.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</body>
</html>
