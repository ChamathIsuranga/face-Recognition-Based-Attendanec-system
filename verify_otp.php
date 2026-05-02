<?php
session_start();
include("config/db.php");

// Get email from URL and sanitize
$email = isset($_GET['email']) ? mysqli_real_escape_string($conn, $_GET['email']) : '';
$error = "";

if (isset($_POST['verify'])) {
    $otp = mysqli_real_escape_string($conn, $_POST['otp']);

    // Check OTP and expiry in one query
    $query = mysqli_query($conn, "SELECT * FROM users WHERE email='$email' AND otp_code='$otp' AND otp_expiry > NOW()");

    if (mysqli_num_rows($query) > 0) {
        // OTP is valid
        header("Location: reset_password.php?email=" . urlencode($email));
        exit();
    } else {
        $error = "The code is invalid or has expired. Please try again.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EMS | Verify OTP</title>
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
        .otp-card {
            background: #ffffff;
            border: none;
            border-radius: 1.25rem;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.4);
        }
        .otp-input {
            font-size: 1.5rem;
            font-weight: bold;
            letter-spacing: 8px;
            text-align: center;
            border-radius: 0.75rem;
            border: 2px solid #eee;
        }
        .otp-input:focus {
            border-color: var(--secondary-blue);
            box-shadow: none;
        }
        .email-display {
            background: #f0f4f8;
            color: var(--secondary-blue);
            padding: 5px 12px;
            border-radius: 20px;
            font-weight: 600;
            display: inline-block;
            margin-top: 10px;
        }
        .btn-verify {
            background: var(--secondary-blue);
            border: none;
            padding: 0.8rem;
            font-weight: 600;
            color: white;
            transition: 0.3s;
        }
        .btn-verify:hover {
            background: var(--primary-navy);
            transform: translateY(-1px);
        }
    </style>
</head>
<body>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-11 col-sm-9 col-md-6 col-lg-4">
            
            <div class="card otp-card p-4">
                <div class="card-body text-center">
                    <div class="mb-3" style="font-size: 3rem;">📧</div>
                    <h4 class="fw-bold mb-2">Check Your Email</h4>
                    <p class="text-muted small">We've sent a 6-digit verification code to:</p>
                    <div class="email-display small"><?= htmlspecialchars($email) ?></div>

                    <div class="mt-4 mb-4">
                        <?php if ($error): ?>
                            <div class="alert alert-danger py-2 small border-0 mb-3"><?= $error ?></div>
                        <?php endif; ?>

                        <form method="POST">
                            <div class="mb-4">
                                <label class="form-label small fw-bold text-secondary">Enter Verification Code</label>
                                <input type="text" name="otp" class="form-control otp-input" maxlength="6" placeholder="000000" autocomplete="off" required>
                            </div>

                            <button type="submit" name="verify" class="btn btn-verify w-100 shadow-sm">
                                Verify & Continue
                            </button>
                        </form>
                    </div>

                    <div class="mt-3">
                        <p class="small text-muted">
                            Didn't receive the code? <br>
                            <a href="forgot_password.php" class="text-decoration-none fw-bold" style="color: var(--secondary-blue);">Resend OTP</a>
                        </p>
                    </div>
                </div>
            </div>

            <p class="text-center text-white-50 mt-4 small">
                Link expires in 2 minutes.
            </p>
            
        </div>
    </div>
</div>

</body>
</html>