<?php
session_start();
include("../config/db.php");

// 1. SECURITY: Only Admin or Manager allowed
if (!isset($_SESSION['role']) || ($_SESSION['role'] != "admin" && $_SESSION['role'] != "manager")) {
    header("Location: ../index.php");
    exit();
}

// 2. HANDLE ACTIONS (Approve/Reject/Resolve)
$msg = "";
if (isset($_GET['action']) && isset($_GET['id'])) {
    $id = $_GET['id'];
    $status = ($_GET['action'] == 'resolve') ? 'resolved' : 'dismissed';
    
    $update = mysqli_query($conn, "UPDATE attendance_complaints SET status='$status' WHERE id='$id'");
    if ($update) {
        $msg = "Complaint marked as $status.";
    }
}

// 3. FETCH COMPLAINTS: Join with users and attendance for complete info
$sql = "SELECT c.*, u.name as employee_name, a.date as att_date, a.check_in_time, a.check_out_time 
        FROM attendance_complaints c
        JOIN users u ON c.user_id = u.id
        JOIN attendance a ON c.attendance_id = a.id
        ORDER BY c.created_at DESC";

$result = mysqli_query($conn, $sql);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Complaints | Admin Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --primary-navy: #001f3f; --secondary-blue: #1e3c72; }
        body { font-family: 'Inter', sans-serif; background-color: #f4f7f6; margin: 0; }
        
        .sidebar { height: 100vh; width: 260px; position: fixed; background: var(--primary-navy); color: white; padding-top: 20px; }
        .main-content { margin-left: 260px; padding: 40px; }
        
        .complaint-card { border: none; border-radius: 1rem; box-shadow: 0 5px 20px rgba(0,0,0,0.05); background: white; margin-bottom: 1.5rem; }
        .badge-pending { background: #fff3cd; color: #856404; }
        .badge-resolved { background: #d4edda; color: #155724; }
        
        .att-info { background: #f8f9fa; padding: 10px; border-radius: 8px; font-size: 0.85rem; border-left: 4px solid var(--secondary-blue); }
    </style>
</head>
<body>

    <div class="sidebar text-center">
        <h4 class="fw-bold mb-5">EMS ADMIN</h4>
        <nav class="nav flex-column">
            <a href="dashboard.php" class="nav-link text-white opacity-75 mb-2">📊 Dashboard</a>
            <a href="manage_complaints.php" class="nav-link text-white fw-bold mb-2">⚠️ Complaints</a>
            <a href="../auth/logout.php" class="nav-link text-danger">Logout</a>
        </nav>
    </div>

    <div class="main-content">
        <h2 class="fw-bold mb-4">Attendance Disputes</h2>
        
        <?php if($msg): ?>
            <div class="alert alert-success border-0 shadow-sm"><?php echo $msg; ?></div>
        <?php endif; ?>

        <?php if (mysqli_num_rows($result) > 0): ?>
            <?php while ($row = mysqli_fetch_assoc($result)): ?>
                <div class="card complaint-card">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <h5 class="fw-bold mb-1"><?php echo htmlspecialchars($row['employee_name']); ?></h5>
                                <span class="badge <?php echo ($row['status'] == 'pending') ? 'badge-pending' : 'badge-resolved'; ?> mb-3">
                                    Status: <?php echo ucfirst($row['status']); ?>
                                </span>
                            </div>
                            <div class="text-end small text-muted">
                                Received: <?php echo date('M d, h:i A', strtotime($row['created_at'] ?? 'now')); ?>
                            </div>
                        </div>

                        <div class="att-info mb-3">
                            <strong>Target Record:</strong> <?php echo $row['att_date']; ?> 
                            | <strong>IN:</strong> <?php echo $row['check_in_time']; ?> 
                            | <strong>OUT:</strong> <?php echo $row['check_out_time']; ?>
                        </div>

                        <p class="mb-4">"<?php echo htmlspecialchars($row['message']); ?>"</p>

                        <?php if ($row['status'] == 'pending'): ?>
                            <a href="?action=resolve&id=<?php echo $row['id']; ?>" class="btn btn-success btn-sm px-4">Mark as Resolved</a>
                            <a href="?action=dismiss&id=<?php echo $row['id']; ?>" class="btn btn-outline-secondary btn-sm px-4 ms-2">Dismiss</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div class="text-center py-5">
                <p class="text-muted">No attendance complaints at this time.</p>
            </div>
        <?php endif; ?>
    </div>

</body>
</html>