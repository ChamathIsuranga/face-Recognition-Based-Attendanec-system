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

// Search and Date Filters
$search = mysqli_real_escape_string($conn, $_GET['search'] ?? '');
$filter_date = mysqli_real_escape_string($conn, $_GET['filter_date'] ?? '');

// Pagination Settings
$limit = 15;
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
if ($page < 1) $page = 1;
$offset = ($page - 1) * $limit;

// Base query matching
$where_clauses = [];
if (!empty($search)) {
    $where_clauses[] = "(emp.name LIKE '%$search%' OR attendance.employee_code LIKE '%$search%')";
}
if (!empty($filter_date)) {
    $where_clauses[] = "attendance.date = '$filter_date'";
}
if ($_SESSION['role'] == 'supervisor' || isset($_SESSION['supervisor_mode'])) {
    $where_clauses[] = "emp.responsible_admin_id = '{$_SESSION['user_id']}'";
}

$where_sql = "";
if (count($where_clauses) > 0) {
    $where_sql = "WHERE " . implode(" AND ", $where_clauses);
}

// Count total records for pagination
$count_query = mysqli_query($conn, "
    SELECT COUNT(*) as total 
    FROM attendance 
    JOIN employees emp ON attendance.employee_id = emp.id 
    $where_sql
");
$count_data = mysqli_fetch_assoc($count_query);
$total_records = $count_data['total'] ?? 0;
$total_pages = ceil($total_records / $limit);
if ($total_pages < 1) $total_pages = 1;

// Fetch records
$query_sql = "
    SELECT 
        attendance.id,
        attendance.date,
        attendance.check_in_time,
        attendance.check_out_time,
        attendance.status,
        attendance.device,
        emp.name as employee_name,
        attendance.employee_code
    FROM attendance
    JOIN employees emp ON attendance.employee_id = emp.id
    $where_sql
    ORDER BY attendance.date DESC, attendance.check_in_time DESC
    LIMIT $limit OFFSET $offset
";
$result = mysqli_query($conn, $query_sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Attendance Logs | Admin Portal</title>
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
        }
        .table th {
            background-color: #f8f9fa;
            color: var(--primary-navy);
            font-weight: 600;
        }
        .badge-present { background-color: #d4edda; color: #155724; }
        .badge-late { background-color: #fff3cd; color: #856404; }
        .badge-half-day { background-color: #f8d7da; color: #721c24; }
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
        <a href="attendance_logs.php" class="nav-link active">📑 View Logs</a>
        <a href="manage_leaves.php" class="nav-link">📝 Manage Leaves</a>
        <a href="manage_complaints.php" class="nav-link">⚠️ Complaints</a>
        <a href="behavior_analysis.php" class="nav-link">📈 Behavior Analysis</a>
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
        <h2 class="fw-bold mb-4">Attendance Logs</h2>

        <div class="card-box">
            <!-- Filter Bar -->
            <form method="GET" class="row g-3 mb-4">
                <div class="col-md-5">
                    <input type="text" name="search" class="form-control" placeholder="Search by name or code..." value="<?= htmlspecialchars($search) ?>">
                </div>
                <div class="col-md-4">
                    <input type="date" name="filter_date" class="form-control" value="<?= htmlspecialchars($filter_date) ?>">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary w-100 shadow-sm">Search</button>
                    <a href="attendance_logs.php" class="btn btn-outline-secondary w-100">Reset</a>
                </div>
            </form>

            <!-- Table -->
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Code</th>
                            <th>Employee Name</th>
                            <th>Check-In</th>
                            <th>Check-Out</th>
                            <th>Status</th>
                            <th>Device</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($result) > 0): ?>
                            <?php while ($row = mysqli_fetch_assoc($result)): ?>
                                <?php 
                                    $status_class = 'bg-secondary text-white';
                                    if ($row['status'] == 'present') $status_class = 'badge-present';
                                    elseif ($row['status'] == 'late') $status_class = 'badge-late';
                                    elseif ($row['status'] == 'half_day') $status_class = 'badge-half-day';
                                ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['date']) ?></td>
                                    <td><strong><?= htmlspecialchars($row['employee_code']) ?></strong></td>
                                    <td><?= htmlspecialchars($row['employee_name']) ?></td>
                                    <td><?= $row['check_in_time'] ? htmlspecialchars($row['check_in_time']) : '<span class="text-muted">-</span>' ?></td>
                                    <td><?= $row['check_out_time'] ? htmlspecialchars($row['check_out_time']) : '<span class="text-muted">-</span>' ?></td>
                                    <td><span class="badge <?= $status_class ?> px-3 py-2"><?= ucfirst(htmlspecialchars($row['status'])) ?></span></td>
                                    <td><span class="text-capitalize text-muted small"><?= htmlspecialchars($row['device']) ?></span></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">No attendance logs found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
                <nav class="mt-4">
                    <ul class="pagination justify-content-center">
                        <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?search=<?= urlencode($search) ?>&filter_date=<?= urlencode($filter_date) ?>&page=<?= $page - 1 ?>">Previous</a>
                        </li>
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <li class="page-item <?= ($page == $i) ? 'active' : '' ?>">
                                <a class="page-link" href="?search=<?= urlencode($search) ?>&filter_date=<?= urlencode($filter_date) ?>&page=<?= $i ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
                            <a class="page-link" href="?search=<?= urlencode($search) ?>&filter_date=<?= urlencode($filter_date) ?>&page=<?= $page + 1 ?>">Next</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
