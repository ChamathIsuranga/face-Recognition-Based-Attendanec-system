<?php
session_start();
include("../config/db.php");

$error = "";

if (isset($_POST['login'])) {

    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $password = $_POST['password'];

    $result = mysqli_query($conn, "SELECT * FROM users WHERE email='$email' LIMIT 1");
    $user = mysqli_fetch_assoc($result);

    if ($user && password_verify($password, $user['password'])) {

        // ❌ BLOCK admin & manager
        if ($user['role'] == "employee") {

            session_regenerate_id(true);

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['role']    = $user['role'];
            $_SESSION['name']    = $user['name'];

            // ✅ Redirect employee dashboard
            header("Location: ../employee/dashboard.php");
            exit();

        } else {
            $error = "Access Denied: This login is only for Employees.";
        }

    } else {
        $error = "Invalid email or password. Please try again.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EMS Admin | Secure Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600&display=swap" rel="stylesheet">

    <style>
        :root {
            --primary-navy: #001f3f;
            --secondary-blue: #1e3c72;
            --accent-blue: #00d2ff;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, var(--primary-navy) 0%, var(--secondary-blue) 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            margin: 0;
        }

        .login-card {
            background: #ffffff;
            border: none;
            border-radius: 1.5rem;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.5);
            overflow: hidden;
        }

        .login-header {
            background: #f8f9fa;
            border-bottom: 1px solid #eee;
            padding: 2.5rem 1.5rem;
            text-align: center;
        }

        .admin-icon {
            font-size: 3rem;
            color: var(--secondary-blue);
            margin-bottom: 0.5rem;
            display: block;
        }

        .form-control {
            border-radius: 0.5rem;
            padding: 0.8rem 1rem;
            border: 1px solid #ddd;
        }

        .form-control:focus {
            border-color: var(--secondary-blue);
            box-shadow: 0 0 0 0.25rem rgba(30, 60, 114, 0.15);
        }

        .btn-admin {
            background: var(--secondary-blue);
            border: none;
            padding: 0.8rem;
            font-weight: 600;
            border-radius: 0.5rem;
            transition: all 0.3s;
            color: white;
        }

        .btn-admin:hover {
            background: var(--primary-navy);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
            color: white;
        }

        .footer-links a {
            color: #6c757d;
            text-decoration: none;
            font-size: 0.85rem;
        }

        .footer-links a:hover {
            color: var(--secondary-blue);
        }
    </style>
</head>
<body>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-11 col-sm-9 col-md-6 col-lg-4">
            
            <div class="card login-card">
                <div class="login-header">
                    <span class="admin-icon">🛠️</span>
                    <h4 class="fw-bold m-0" style="color: #333;">Admin Portal</h4>
                    <p class="text-muted small m-0">Secure Management Access</p>
                </div>

                <div class="card-body p-4">
                    <?php if ($error != ""): ?>
                        <div class="alert alert-danger py-2 small text-center border-0 mb-4" style="background: #fff5f5; color: #c53030;">
                            <?= htmlspecialchars($error) ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" >
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-secondary">Administrator Email</label>
                            <input type="email" name="email" class="form-control" placeholder="admin@company.com" required>
                        </div>

                        <div class="mb-4">
                            <label class="form-label small fw-bold text-secondary">Security Password</label>
                            <input type="password" name="password" class="form-control" placeholder="••••••••" required>
                        </div>

                        <button type="submit" name="login" class="btn btn-admin w-100 shadow-sm">
                            Authorize & Login
                        </button>
                    </form>

                    <div class="footer-links text-center mt-4">
                        <p class="m-0"><a href="../index.php">← Back to Main Gateway</a></p>
                    </div>
                </div>
            </div>

            <p class="text-center text-white-50 mt-4 small">
                System Version 2.0 &bull; 256-bit Encryption
            </p>

        </div>
    </div>
</div>

</body>
</html>