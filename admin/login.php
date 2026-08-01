<?php
session_start();
include("../config/db.php"); // This must provide the $conn variable

$error = "";

if (isset($_POST['login'])) {
    $email = mysqli_real_escape_index($conn, $_POST['email']);
    $password = $_POST['password'];

    // Using your existing mysqli connection
    $query = "SELECT * FROM users WHERE email='$email' LIMIT 1";
    $result = mysqli_query($conn, $query);

    if ($result && mysqli_num_rows($result) > 0) {
        $user = mysqli_fetch_assoc($result);

        if (password_verify($password, $user['password'])) {
            if ($user['role'] == "admin" || $user['role'] == "manager" || $user['role'] == "supervisor") {
                session_regenerate_id(true);
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['name'] = $user['name'];

                header("Location: dashboard.php");
                exit();
            } else {
                $error = "Access Denied: Admin/Manager only.";
            }
        } else {
            $error = "Invalid password!";
        }
    } else {
        $error = "User not found!";
    }
}

// Helper function to prevent basic SQL injection with mysqli
function mysqli_real_escape_index($conn, $data) {
    return mysqli_real_escape_string($conn, trim($data));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Management System | Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #003366;
            --accent-color: #007bff;
        }
        body {
            background: linear-gradient(135deg, #001f3f 0%, #003366 100%);
            min-height: 100vh;
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .login-card {
            background: #ffffff;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
            overflow: hidden;
            width: 100%;
            max-width: 400px;
            padding: 2rem;
        }
        .ems-header {
            text-align: center;
            margin-bottom: 2rem;
        }
        .ems-header h2 {
            color: var(--primary-color);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin: 0;
        }
        .btn-login {
            background: var(--primary-color);
            border: none;
            padding: 12px;
            font-weight: 600;
            transition: 0.3s;
            color: white;
        }
        .btn-login:hover {
            background: var(--accent-color);
            transform: translateY(-2px);
            color: white;
        }
        .form-control {
            border-radius: 8px;
            padding: 12px;
            border: 1px solid #ddd;
        }
        .back-link {
            display: block;
            text-align: center;
            margin-top: 1.5rem;
            color: #666;
            text-decoration: none;
            font-size: 0.9rem;
        }
        .footer-links a {
            color: #6c757d;
            text-decoration: none;
            font-size: 0.85rem;
            transition: 0.2s;
        }

        .footer-links a:hover {
            color: var(--secondary-bg);
        }
        .back-link:hover { color: var(--accent-color); }
    </style>
</head>
<body>

<div class="login-card">
    <div class="ems-header">
        <h2>EMS Portal</h2>
        <small class="text-muted">Management Login</small>
    </div>

    <?php if ($error != ""): ?>
        <div class="alert alert-danger py-2 small text-center"><?= $error ?></div>
    <?php endif; ?>

    <form method="POST">
        <div class="mb-3">
            <label class="form-label small fw-bold">Email Address</label>
            <input type="email" name="email" class="form-control" placeholder="Enter work email" required>
        </div>

        <div class="mb-4">
            <label class="form-label small fw-bold">Password</label>
            <input type="password" name="password" class="form-control" placeholder="••••••••" required>
        </div>

        <button type="submit" name="login" class="btn btn-login w-100">
            LOGIN TO DASHBOARD
        </button>

        <div class="footer-links text-center mt-4">
                        <p class="mb-1"><a href="../forgot_password.php">Forgot your password?</a></p>
                        <hr class="my-3 opacity-25">
                        <p class="m-0"><a href="../admin/index.php">← Back to Homepage</a></p>
                    </div>
    </form>


</div>

</body>
</html>