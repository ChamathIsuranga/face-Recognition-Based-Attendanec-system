<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

include("../config/db.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

$stmt = $conn->prepare("
    SELECT 
        u.id, 
        u.name, 
        u.email, 
        u.role, 
        u.phone, 
        u.created_at, 
        u.employee_code, 
        d.department_name, 
        e.designation
    FROM users u
    LEFT JOIN employees e ON u.employee_code = e.employee_code
    LEFT JOIN departments d ON e.department_id = d.id
    WHERE u.id = ?
");

if (!$stmt) {
    die("Query Error: " . $conn->error);
}

$stmt->bind_param("i", $user_id);
$stmt->execute();

$stmt->bind_result(
    $id,
    $name,
    $email,
    $role,
    $phone,
    $created_at,
    $employee_code,
    $department,
    $designation
);

if (!$stmt->fetch()) {
    echo "User not found!";
    exit();
}

$stmt->close();

$employee_code = $employee_code ?? 'N/A';
$department = $department ?? 'N/A';
$designation = $designation ?? 'N/A';
?>

<!DOCTYPE html>
<html>
<head>
    <title>My Profile</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        body {
            background: #f4f6f9;
            font-family: Arial;
        }

        .card-box {
            max-width: 480px;
            margin: 50px auto;
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
            overflow: hidden;
        }

        .header {
            background: linear-gradient(135deg, #001f3f, #1e3c72);
            color: white;
            text-align: center;
            padding: 30px;
        }

        .avatar {
            width: 70px;
            height: 70px;
            background: white;
            color: #1e3c72;
            font-size: 28px;
            font-weight: bold;
            border-radius: 50%;
            margin: auto;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .info {
            padding: 20px;
        }

        .row-item {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #eee;
        }

        .label {
            font-weight: bold;
            color: #555;
        }

        .value {
            color: #1e3c72;
        }

        .btn-back {
            display: block;
            margin: 20px;
            padding: 10px;
            text-align: center;
            background: #1e3c72;
            color: white;
            border-radius: 8px;
            text-decoration: none;
        }

        .btn-back:hover {
            background: #001f3f;
        }
    </style>
</head>

<body>

<div class="card-box">

    <div class="header">
        <div class="avatar">
            <?php echo strtoupper(substr($name, 0, 1)); ?>
        </div>
        <h4><?php echo htmlspecialchars($name); ?></h4>
        <small><?php echo ucfirst($role); ?></small>
    </div>

    <div class="info">

        <div class="row-item">
            <span class="label">Emp code</span>
            <span class="value"><?php echo htmlspecialchars($employee_code); ?></span>
        </div>

        <div class="row-item">
            <span class="label">Department</span>
            <span class="value"><?php echo htmlspecialchars($department); ?></span>
        </div>

        <div class="row-item">
            <span class="label">Designation</span>
            <span class="value"><?php echo htmlspecialchars($designation); ?></span>
        </div>

        <div class="row-item">
            <span class="label">Email</span>
            <span class="value"><?php echo htmlspecialchars($email); ?></span>
        </div>

        <div class="row-item">
            <span class="label">Role</span>
            <span class="value"><?php echo ucfirst($role); ?></span>
        </div>

        <div class="row-item">
            <span class="label">Phone</span>
            <span class="value"><?php echo htmlspecialchars($phone ?? 'N/A'); ?></span>
        </div>

        <div class="row-item">
            <span class="label">Joined Date</span>
            <span class="value"><?php echo htmlspecialchars($created_at ?? 'N/A'); ?></span>
        </div>

    </div>

    <a href="dashboard.php" class="btn-back">⬅ Back to Dashboard</a>

</div>

</body>
</html>