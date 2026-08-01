<?php
session_start();
include("config/db.php");

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';

$error = "";
$success = "";

if (isset($_POST['submit'])) {
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $query = mysqli_query($conn, "SELECT * FROM users WHERE email='$email'");

    if (mysqli_num_rows($query) > 0) {
        date_default_timezone_set('Asia/Colombo');

        $otp = rand(100000, 999999);
        $expiry = date("Y-m-d H:i:s", strtotime("+2 minutes"));

        mysqli_query($conn, "UPDATE users SET otp_code='$otp', otp_expiry='$expiry' WHERE email='$email'");

        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = 'smtp.gmail.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'isurangarmc@gmail.com';
            $mail->Password   = 'txhu pntz nzsd ywrz'; // Note: Keep this secret!
            $mail->SMTPSecure = 'tls';
            $mail->Port       = 587;

            $mail->setFrom('isurangarmc@gmail.com', 'EMS Security');
            $mail->addAddress($email);

            $mail->isHTML(true);
            $mail->Subject = "Password Reset OTP";
            $mail->Body    = "
                <div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #eee;'>
                    <h2 style='color: #1e3c72;'>Verification Code</h2>
                    <p>You requested a password reset. Use the code below to proceed:</p>
                    <div style='font-size: 24px; font-weight: bold; color: #1e3c72; padding: 10px; background: #f4f4f4; text-align: center; letter-spacing: 5px;'>
                        $otp
                    </div>
                    <p style='color: #666; font-size: 12px; margin-top: 20px;'>This code will expire in 2 minutes.</p>
                </div>";

            $mail->send();
            header("Location: verify_otp.php?email=$email");
            exit();
        } catch (Exception $e) {
            $error = "Email could not be sent. Mailer Error: {$mail->ErrorInfo}";
        }
    } else {
        $error = "This email address is not registered in our system.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EMS | Reset Password</title>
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
        .icon-header {
            font-size: 3rem;
            color: var(--secondary-blue);
            text-align: center;
            margin-bottom: 1rem;
        }
        .btn-send {
            background: var(--secondary-blue);
            border: none;
            padding: 0.8rem;
            font-weight: 600;
            color: white;
            transition: 0.3s;
        }
        .btn-send:hover {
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
                    <div class="icon-header">🔐</div>
                    <h4 class="text-center fw-bold mb-2">Forgot Password?</h4>
                    <p class="text-center text-muted small mb-4">Enter your work email and we'll send you a 6-digit OTP code.</p>

                    <?php if ($error): ?>
                        <div class="alert alert-danger py-2 small text-center border-0 mb-3"><?= $error ?></div>
                    <?php endif; ?>

                    <form method="POST">
                        <div class="form-floating mb-4">
                            <input type="email" name="email" class="form-control" id="emailInput" placeholder="name@company.com" required>
                            <label for="emailInput">Work Email Address</label>
                        </div>

                        <button type="submit" name="submit" class="btn btn-send w-100 mb-3">
                            Send OTP Code
                        </button>
                    </form>

                    <div class="text-center">
                        <a href="index.php" class="text-decoration-none text-muted small">← Return to Login</a>
                    </div>
                </div>
            </div>
            
        </div>
    </div>
</div>

</body>
</html>