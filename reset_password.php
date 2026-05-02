<?php
session_start();
include("config/db.php");

$email = isset($_GET['email']) ? mysqli_real_escape_string($conn, $_GET['email']) : '';
$error = "";
$success = "";

if (isset($_POST['reset'])) {
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    if ($password !== $confirm_password) {
        $error = "Passwords do not match!";
    } elseif (strlen($password) < 6) {
        $error = "Password must be at least 6 characters long.";
    } else {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);

        // Update password and clear the OTP so it can't be used again
        $update = mysqli_query($conn, "UPDATE users SET password='$hashed_password', otp_code=NULL, otp_expiry=NULL WHERE email='$email'");

        if ($update) {
            $success = "Password updated successfully!";
        } else {
            $error = "Something went wrong. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EMS | Set New Password</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-navy: #001f3f;
            --secondary-blue: #1e3c72;
        }
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, var(--primary-navy) 0%, var(--secondary-blue) 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
        }
        .reset-card {
            background: #ffffff;
            border: none;
            border-radius: 1.25rem;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.4);
        }
        .btn-reset {
            background: var(--secondary-blue);
            border: none;
            padding: 0.8rem;
            font-weight: 600;
            color: white;
            transition: 0.3s;
        }
        .btn-reset:hover {
            background: var(--primary-navy);
            transform: translateY(-1px);
        }
    </style>
</head>
<body>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-11 col-sm-9 col-md-6 col-lg-4">
            
            <div class="card reset-card p-4">
                <div class="card-body">
                    <div class="text-center mb-4">
                        <span style="font-size: 3rem;">🛡️</span>
                        <h4 class="fw-bold mt-2">New Password</h4>
                        <p class="text-muted small">Please create a strong password for your account.</p>
                    </div>

                    <?php if ($error): ?>
                        <div class="alert alert-danger py-2 small text-center border-0 mb-3"><?= $error ?></div>
                    <?php endif; ?>

                    <?php if ($success): ?>
                        <div class="alert alert-success py-2 small text-center border-0 mb-3"><?= $success ?></div>
                        <div class="text-center mt-3">
                            <a href="index.php" class="btn btn-outline-primary btn-sm w-100">Back to Login</a>
                        </div>
                    <?php else: ?>
                        <form method="POST">
                            <div class="form-floating mb-3">
                                <input type="password" name="password" class="form-control" id="pass" placeholder="New Password" required>
                                <label for="pass">New Password</label>
                            </div>

                            <div class="form-floating mb-4">
                                <input type="password" name="confirm_password" class="form-control" id="conf_pass" placeholder="Confirm Password" required>
                                <label for="conf_pass">Confirm Password</label>
                            </div>

                            <button type="submit" name="reset" class="btn btn-reset w-100 shadow-sm">
                                Reset Password
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
            
        </div>
    </div>
</div>

</body>
</html>