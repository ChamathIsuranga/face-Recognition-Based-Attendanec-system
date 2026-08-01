<?php
session_start();
include("../config/db.php");

$error = "";

if (isset($_POST['login'])) {
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $password = $_POST['password'];

    $query = mysqli_query($conn, "SELECT * FROM users WHERE email='$email' LIMIT 1");
    $user = mysqli_fetch_assoc($query);

    if ($user) {
        if (password_verify($password, $user['password'])) {
            // Role check: Only employees
            if ($user['role'] == "employee") {
                session_regenerate_id(true);
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['name']    = $user['name'];
                $_SESSION['role']    = $user['role'];
                $_SESSION['employee_code'] = $user['employee_code']; 

                header("Location: ../employee/dashboard.php");
                exit();
            } else {
                $error = "Unauthorized. Admins/Managers must use the Admin Panel.";
            }
        } else {
            $error = "Incorrect password. Please try again.";
        }
    } else {
        $error = "Email address not found.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Portal | Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600&display=swap" rel="stylesheet">

    <style>
        :root {
            --primary-bg: #001f3f;
            --secondary-bg: #1e3c72;
            --accent-color: #00d2ff;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, var(--primary-bg) 0%, var(--secondary-bg) 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            margin: 0;
        }

        .login-card {
            background: rgba(255, 255, 255, 1);
            border: none;
            border-radius: 1.25rem;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.4);
            overflow: hidden;
        }

        .card-header-custom {
            background: #f8f9fa;
            border-bottom: 1px solid #eee;
            padding: 2rem 1rem;
            text-align: center;
        }

        .user-icon {
            font-size: 2.5rem;
            color: var(--secondary-bg);
            margin-bottom: 0.5rem;
            display: block;
        }

        .form-control {
            border-radius: 0.5rem;
            padding: 0.75rem 1rem;
            border: 1px solid #ced4da;
        }

        .form-control:focus {
            border-color: var(--secondary-bg);
            box-shadow: 0 0 0 0.25rem rgba(30, 60, 114, 0.15);
        }

        .btn-login {
            background: var(--secondary-bg);
            border: none;
            padding: 0.8rem;
            font-weight: 600;
            border-radius: 0.5rem;
            transition: all 0.3s;
            color: white;
        }

        .btn-login:hover {
            background: var(--primary-bg);
            transform: translateY(-1px);
            color: white;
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
    </style>
</head>
<body>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-11 col-sm-9 col-md-6 col-lg-4">
            
            <div class="card login-card">
                <div class="card-header-custom">
                    <span class="user-icon">👤</span>
                    <h4 class="fw-bold m-0" style="color: #333;">Employee Login</h4>
                    <p class="text-muted small m-0">Access your attendance dashboard</p>
                </div>

                <div class="card-body p-4">
                    <?php if ($error != ""): ?>
                        <div class="alert alert-danger py-2 small text-center border-0 mb-4" style="background: #fff5f5; color: #c53030;">
                            <?= $error ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-secondary">Work Email</label>
                            <input type="email" name="email" class="form-control" placeholder="chamath@gmail.com" required>
                        </div>

                        <div class="mb-4">
                            <label class="form-label small fw-semibold text-secondary">Password</label>
                            <input type="password" name="password" class="form-control" placeholder="••••••••" required>
                        </div>

                        <button type="submit" name="login" class="btn btn-login w-100 shadow-sm">
                            Sign In
                        </button>
                    </form>

                    <div class="footer-links text-center mt-4">
                        <p class="mb-1"><a href="../forgot_password.php">Forgot your password?</a></p>
                        <hr class="my-3 opacity-25">
                        <p class="m-0"><a href="../index.php">← Back to Homepage</a></p>
                    </div>
                </div>
            </div>

            <p class="text-center text-white-50 mt-4 small">
                Secure Terminal &bull; EMS v2.0
            </p>

        </div>
    </div>
</div>

</body>
</html>