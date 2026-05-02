<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EMS | Face Recognition Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700&display=swap" rel="stylesheet">

    <style>
        :root {
            --primary-dark: #001f3f;
            --primary-blue: #1e3c72;
            --accent-blue: #2a5298;
            --text-light: #f8f9fa;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary-blue) 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            color: var(--text-light);
            margin: 0;
        }

        .header-section {
            margin-bottom: 3rem;
        }

        .header-section h1 {
            font-weight: 700;
            letter-spacing: -1px;
            text-shadow: 0 2px 4px rgba(0,0,0,0.3);
        }

        .header-section p {
            color: rgba(255, 255, 255, 0.7);
            font-size: 1.1rem;
        }

        .card-portal {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 1.25rem;
            padding: 2.5rem 1.5rem;
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            text-decoration: none;
            display: block;
            height: 100%;
        }

        .card-portal:hover {
            background: rgba(255, 255, 255, 0.15);
            transform: translateY(-12px);
            box-shadow: 0 15px 35px rgba(0,0,0,0.4);
            border-color: rgba(255, 255, 255, 0.3);
        }

        .icon-box {
            font-size: 3rem;
            margin-bottom: 1.5rem;
            display: block;
            filter: drop-shadow(0 4px 6px rgba(0,0,0,0.2));
        }

        .card-portal h5 {
            color: #fff;
            font-weight: 600;
            margin: 0;
            font-size: 1.15rem;
        }

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .card-portal { margin-bottom: 1.5rem; }
            body { padding: 40px 0; }
        }
    </style>
</head>

<body>

<div class="container text-center">
    <div class="row justify-content-center">
        <div class="col-lg-10">
            
            <div class="header-section">
                <h1 class="display-5">Face Recognition Attendance System</h1>
                <p>Welcome back. Please select your gateway to continue.</p>
            </div>

            <div class="row g-4 justify-content-center">

                <div class="col-md-4 col-sm-6">
                    <a href="employee/login.php" class="card-portal">
                        <span class="icon-box">👤</span>
                        <h5>Employee Login</h5>
                    </a>
                </div>

                

                <div class="col-md-4 col-sm-6">
                    <a href="admin/login.php" class="card-portal">
                        <span class="icon-box">🛠️</span>
                        <h5>Admin Portal</h5>
                    </a>
                </div>

            </div>

            <div class="mt-5 pt-4">
                <p class="small" style="opacity: 0.5;">&copy; 2026 EMS Secure Access Terminal</p>
            </div>

        </div>
    </div>
</div>

</body>
</html>