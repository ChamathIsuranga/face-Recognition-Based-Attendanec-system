<?php
session_start();
include("../config/db.php");

/* =========================
   LOGIN CHECK
========================= */
if (!isset($_SESSION['employee_code'])) {
    header("Location: ../index.php");
    exit();
}

$employee_code = $_SESSION['employee_code'];

/* =========================
   FILTERS
========================= */
$from_date = $_GET['from_date'] ?? date('Y-m-01');

$to_date = $_GET['to_date'] ?? date('Y-m-d');
/* =========================
   ATTENDANCE SUMMARY
========================= */
$present = 0;
$late = 0;
$half_day = 0;

$sql = "
SELECT status, COUNT(*) AS total
FROM attendance
WHERE employee_code='$employee_code'
AND date BETWEEN '$from_date'
AND '$to_date'
GROUP BY status
";

$result = mysqli_query($conn, $sql);

while ($row = mysqli_fetch_assoc($result)) {

    if ($row['status'] == 'present') {
        $present = $row['total'];
    }

    if ($row['status'] == 'late') {
        $late = $row['total'];
    }

    if ($row['status'] == 'half_day') {
        $half_day = $row['total'];
    }
}

$total_worked = $present + $late + $half_day;

$start = new DateTime($from_date);

$end = new DateTime($to_date);

$end->modify('+1 day');

$interval =
new DateInterval('P1D');

$period =
new DatePeriod(
    $start,
    $interval,
    $end
);

$total_days = 0;

foreach($period as $date){

    if($date->format('N') < 6){

        $total_days++;
    }
}

$absent =
$total_days -
$total_worked;

if($absent < 0){
    $absent = 0;
}

/* =========================
   TEMP ATTENDANCE RATE
========================= */
$attendance_rate = 0;

if ($total_worked > 0) {
    if($total_days > 0){

    $attendance_rate =
    round(
        ($total_worked / $total_days) * 100,
        2
    );
}
}

/* =========================
   ATTENDANCE HISTORY
========================= */
$history = mysqli_query(
$conn,
"
SELECT *
FROM attendance
WHERE employee_code='$employee_code'
AND date BETWEEN '$from_date'
AND '$to_date'
ORDER BY date DESC
"
);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Report</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        body{
            background:#f4f7fc;
        }

        .report-card{
            border:none;
            border-radius:15px;
            box-shadow:0 4px 15px rgba(0,0,0,0.08);
        }

        .card-value{
            font-size:32px;
            font-weight:bold;
        }
    </style>
</head>

<body>

<div class="container mt-5">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>📈 Attendance Report</h2>

        <a href="dashboard.php" class="btn btn-secondary">
            ← Back Dashboard
        </a>
    </div>

    <!-- FILTER FORM -->
    <div class="card report-card p-4 mb-4">

        <form method="GET">

            <div class="row">

    <div class="col-md-4">
        <label class="form-label">
            From Date
        </label>

        <input
            type="date"
            name="from_date"
            class="form-control"
            value="<?= $from_date ?>"
        >
    </div>

    <div class="col-md-4">
        <label class="form-label">
            To Date
        </label>

        <input
            type="date"
            name="to_date"
            class="form-control"
            value="<?= $to_date ?>"
        >
    </div>

    <div class="col-md-4">

        <label class="form-label">
            &nbsp;
        </label>

        <button class="btn btn-primary w-100">
            Generate Report
        </button>

    </div>

</div>

        </form>

    </div>

    <!-- SUMMARY CARDS -->
    <div class="row mb-4">

        <div class="col-md-3">
            <div class="card report-card text-center p-3">
                <h5>✅ Present</h5>
                <div class="card-value text-success">
                    <?= $present ?>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card report-card text-center p-3">
                <h5>⏰ Late</h5>
                <div class="card-value text-warning">
                    <?= $late ?>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card report-card text-center p-3">
                <h5>🕒 Half Day</h5>
                <div class="card-value text-danger">
                    <?= $half_day ?>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card report-card text-center p-3">
                <h5>📊 Attendance Rate</h5>
                <div class="card-value text-primary">
                    <?= $attendance_rate ?>%
                </div>
            </div>
        </div>

    </div>
    <div class="col-md-3">
    <div class="card report-card text-center p-3">
        <h5>❌ Absent</h5>

        <div class="card-value text-danger">
            <?= $absent ?>
        </div>
    </div>
</div>

    <!-- ATTENDANCE TABLE -->
    <div class="card report-card p-4">

        <h4 class="mb-3">Attendance Details</h4>

        <div class="table-responsive">

            <table class="table table-bordered table-hover">

                <thead class="table-dark">

                <tr>
                    <th>Date</th>
                    <th>Status</th>
                    <th>Check In</th>
                    <th>Check Out</th>
                </tr>

                </thead>

                <tbody>

                <?php
                if(mysqli_num_rows($history) > 0){

                    while($row = mysqli_fetch_assoc($history)){
                ?>

                    <tr>
                        <td><?= $row['date']; ?></td>
                        <td><?= ucfirst($row['status']); ?></td>
                        <td><?= $row['check_in_time']; ?></td>
                        <td><?= $row['check_out_time']; ?></td>
                    </tr>

                <?php
                    }

                } else {
                ?>

                    <tr>
                        <td colspan="4" class="text-center">
                            No attendance records found
                        </td>
                    </tr>

                <?php
                }
                ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

</body>
</html>