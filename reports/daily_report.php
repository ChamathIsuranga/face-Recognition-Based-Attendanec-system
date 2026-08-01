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

$date = mysqli_real_escape_string($conn, $_GET['date'] ?? date('Y-m-d'));

// Fetch all employees
$emp_sql = "SELECT id, name, employee_code, designation FROM employees ORDER BY employee_code ASC";
$emp_res = mysqli_query($conn, $emp_sql);

$report_data = [];
$total_employees = 0;
$present_count = 0;
$late_count = 0;
$half_day_count = 0;
$leave_count = 0;
$absent_count = 0;

while ($emp = mysqli_fetch_assoc($emp_res)) {
    $emp_id = $emp['id'];
    $emp_code = $emp['employee_code'];
    $emp_name = $emp['name'];
    $designation = $emp['designation'];
    $total_employees++;

    // Check attendance for this date
    $att_sql = "SELECT * FROM attendance WHERE employee_id='$emp_id' AND date='$date' LIMIT 1";
    $att_res = mysqli_query($conn, $att_sql);
    $att = mysqli_fetch_assoc($att_res);

    $check_in = '-';
    $check_out = '-';
    $device = '-';
    $status = 'Absent';

    if ($att) {
        $check_in = $att['check_in_time'] ? $att['check_in_time'] : '-';
        $check_out = $att['check_out_time'] ? $att['check_out_time'] : '-';
        $status = ucfirst($att['status']);
        $device = ucfirst($att['device'] ?? '-');

        if ($att['status'] == 'present') $present_count++;
        elseif ($att['status'] == 'late') $late_count++;
        elseif ($att['status'] == 'half_day') $half_day_count++;
    } else {
        // Check if on approved leave
        $leave_sql = "SELECT id FROM leave_requests WHERE employee_id='$emp_id' AND leave_date='$date' AND status='approved' LIMIT 1";
        $leave_res = mysqli_query($conn, $leave_sql);
        if (mysqli_num_rows($leave_res) > 0) {
            $status = 'On Leave';
            $leave_count++;
        } else {
            $absent_count++;
        }
    }

    $report_data[] = [
        'code' => $emp_code,
        'name' => $emp_name,
        'designation' => $designation,
        'check_in' => $check_in,
        'check_out' => $check_out,
        'status' => $status,
        'device' => $device
    ];
}

$presents_total = $present_count + $late_count + $half_day_count;
$attendance_rate = $total_employees > 0 ? round(($presents_total / $total_employees) * 100, 1) : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Daily Attendance Report | Admin Portal</title>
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
            <h2 class="fw-bold mb-0">Daily Attendance Report</h2>
            <a href="../admin/dashboard.php" class="btn btn-secondary shadow-sm">← Back to Panel</a>
        </div>

        <!-- Filters & Summary Box -->
        <div class="card-box">
            <form method="GET" class="row align-items-end g-3 mb-4">
                <div class="col-md-4">
                    <label class="form-label fw-semibold text-secondary">Select Report Date</label>
                    <input type="date" name="date" class="form-control" value="<?= htmlspecialchars($date) ?>">
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary w-100 shadow-sm">Generate Report</button>
                </div>
                <div class="col-md-5 d-flex gap-2">
                    <a href="export_excel.php?type=daily&date=<?= $date ?>" class="btn btn-success w-100 shadow-sm">📥 Export Excel</a>
                    <a href="export_pdf.php?type=daily&date=<?= $date ?>" target="_blank" class="btn btn-danger w-100 shadow-sm">🖨️ Export PDF</a>
                </div>
            </form>

            <div class="row g-3">
                <div class="col-md-2 col-6">
                    <div class="stat-card">
                        <div class="text-muted small fw-bold">TOTAL STAFF</div>
                        <div class="stat-value"><?= $total_employees ?></div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="stat-card">
                        <div class="text-muted small fw-bold text-success">PRESENTS</div>
                        <div class="stat-value text-success"><?= $presents_total ?></div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="stat-card">
                        <div class="text-muted small fw-bold text-warning">LATES</div>
                        <div class="stat-value text-warning"><?= $late_count ?></div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="stat-card">
                        <div class="text-muted small fw-bold text-danger">ABSENTS</div>
                        <div class="stat-value text-danger"><?= $absent_count ?></div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="stat-card">
                        <div class="text-muted small fw-bold text-info">ON LEAVE</div>
                        <div class="stat-value text-info"><?= $leave_count ?></div>
                    </div>
                </div>
                <div class="col-md-2 col-6">
                    <div class="stat-card">
                        <div class="text-muted small fw-bold text-primary">RATE</div>
                        <div class="stat-value text-primary"><?= $attendance_rate ?>%</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Roster Table -->
        <div class="card-box">
            <h4 class="fw-bold mb-3" style="color: var(--primary-navy);">Roster for: <?= date('F j, Y', strtotime($date)) ?></h4>
            <div class="table-responsive">
                <table class="table align-middle table-hover">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Employee Name</th>
                            <th>Designation</th>
                            <th>Check-In</th>
                            <th>Check-Out</th>
                            <th>Status</th>
                            <th>Device</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($report_data as $row): ?>
                            <?php 
                                $status = $row['status'];
                                $badge_class = 'bg-danger text-white'; // Absent
                                if ($status == 'Present') $badge_class = 'bg-success text-white';
                                elseif ($status == 'Late') $badge_class = 'bg-warning text-dark';
                                elseif ($status == 'Half_day') $badge_class = 'bg-orange text-white';
                                elseif ($status == 'On Leave') $badge_class = 'bg-info text-white';
                            ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($row['code']) ?></strong></td>
                                <td><?= htmlspecialchars($row['name']) ?></td>
                                <td><?= htmlspecialchars($row['designation'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($row['check_in']) ?></td>
                                <td><?= htmlspecialchars($row['check_out']) ?></td>
                                <td><span class="badge <?= $badge_class ?> px-3 py-2"><?= $status ?></span></td>
                                <td><span class="text-muted small"><?= htmlspecialchars($row['device']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
