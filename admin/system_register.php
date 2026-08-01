<?php
session_start();
include("../config/db.php");

$error = "";
$success = "";

if (isset($_POST['register'])) {
    $username = mysqli_real_escape_string($conn, $_POST['username']);
    $password = $_POST['password'];
    $role     = mysqli_real_escape_string($conn, $_POST['role']);
    $email    = mysqli_real_escape_string($conn, $_POST['email']);

    $hashed_password = password_hash($password, PASSWORD_DEFAULT);

    $query = "INSERT INTO users (name, email, password, role) 
              VALUES ('$username', '$email', '$hashed_password', '$role')";

    if (mysqli_query($conn, $query)) {
        $success = "Account created successfully! You can now log in.";
        if ($role == 'employee' || $role == 'supervisor') {
            $user_id_inserted = mysqli_insert_id($conn);
            $temp_code = "EMP" . rand(1000, 9999);
            // Insert into employees
            mysqli_query($conn, "INSERT INTO employees (employee_code, name, email, face_registered) VALUES ('$temp_code', '$username', '$email', 0)");
            $emp_id = mysqli_insert_id($conn);
            // Update users table with the generated employee code
            mysqli_query($conn, "UPDATE users SET employee_code='$temp_code' WHERE id='$user_id_inserted'");
            // Initialize leave balance
            mysqli_query($conn, "INSERT INTO leave_balance (user_id, total_leaves, used_leaves) VALUES ('$emp_id', 20, 0)");
        }
    } else {
        $error = "Registration failed. Email might already be in use.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EMS | Create Account</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600&display=swap" rel="stylesheet">

    <style>
        :root {
            --primary-navy: #001f3f;
            --secondary-blue: #1e3c72;
            --success-green: #28a745;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, var(--primary-navy) 0%, var(--secondary-blue) 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            margin: 0;
            padding: 20px 0;
        }

        .reg-card {
            background: #ffffff;
            border: none;
            border-radius: 1.25rem;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.4);
            overflow: hidden;
        }

        .reg-header {
            background: #f8f9fa;
            border-bottom: 1px solid #eee;
            padding: 2rem 1rem;
            text-align: center;
        }

        .reg-icon {
            font-size: 2.5rem;
            color: var(--secondary-blue);
            margin-bottom: 0.5rem;
            display: block;
        }

        .form-control, .form-select {
            border-radius: 0.5rem;
            padding: 0.75rem 1rem;
            border: 1px solid #ced4da;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--secondary-blue);
            box-shadow: 0 0 0 0.25rem rgba(30, 60, 114, 0.15);
        }

        .btn-register {
            background: var(--success-green);
            border: none;
            padding: 0.8rem;
            font-weight: 600;
            border-radius: 0.5rem;
            transition: all 0.3s;
            color: white;
            margin-top: 10px;
        }

        .btn-register:hover {
            background: #218838;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(40, 167, 69, 0.3);
            color: white;
        }

        .footer-links a {
            color: #6c757d;
            text-decoration: none;
            font-size: 0.85rem;
            transition: 0.2s;
        }

        .footer-links a:hover {
            color: var(--secondary-blue);
        }
    </style>
</head>
<body>

<div class="container">
    <div class="row justify-content-center">
        <div class="col-11 col-sm-10 col-md-7 col-lg-5 col-xl-4">
            
            <div class="card reg-card">
                <div class="reg-header">
                    <span class="reg-icon">📝</span>
                    <h4 class="fw-bold m-0" style="color: #333;">Staff Registration</h4>
                    <p class="text-muted small m-0">Enroll in the Face Recognition System</p>
                </div>

                <div class="card-body p-4">
                    <?php if ($error): ?>
                        <div class="alert alert-danger py-2 small text-center border-0 mb-4"><?= $error ?></div>
                    <?php endif; ?>

                    <?php if ($success): ?>
                        <div class="alert alert-success py-2 small text-center border-0 mb-4"><?= $success ?></div>
                    <?php endif; ?>

                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-secondary">Full Name</label>
                            <input type="text" name="username" class="form-control" placeholder="chamath Isuranga" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-secondary">Work Email</label>
                            <input type="email" name="email" class="form-control" placeholder="chamathisuranga@gamil.com" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-secondary">Security Password</label>
                            <input type="password" name="password" class="form-control" placeholder="••••••••" required>
                        </div>

                        <div class="mb-4">
                            <label class="form-label small fw-semibold text-secondary">System Role</label>
                            <select name="role" class="form-select" required>
                                <option value="" selected disabled>Choose your role...</option>
                                <option value="employee">Regular Employee</option>
                                <option value="manager">Manager</option>
                                <option value="admin">System Admin</option>
                                <option value="supervisor">Supervisor</option>
                            </select>
                        </div>

                        <button type="submit" name="register" class="btn btn-register w-100 shadow-sm">
                            Create System Account
                        </button>
                    </form>

                    <div class="footer-links text-center mt-4">
                        <hr class="my-3 opacity-25">
                        <p class="m-0"><a href="../index.php">← Back to Portal Home</a></p>
                    </div>
                </div>
            </div>

            <p class="text-center text-white-50 mt-4 small">
                Authorized Personnel Only &bull; EMS v2.0
            </p>

        </div>
    </div>
</div>

</body>
</html>