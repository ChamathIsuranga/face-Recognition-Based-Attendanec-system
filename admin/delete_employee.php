<?php
session_start();
include("../config/db.php");

/* =========================
   SECURITY CHECK
========================= */
if (!isset($_SESSION['role']) || ($_SESSION['role'] != "admin" && $_SESSION['role'] != "manager" && $_SESSION['role'] != "supervisor")) {
    header("Location: ../index.php");
    exit();
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Fetch employee details
$emp_query = mysqli_query($conn, "SELECT * FROM employees WHERE id='$id' LIMIT 1");
$employee = mysqli_fetch_assoc($emp_query);

if ($employee) {
    if (($_SESSION['role'] == 'supervisor' || isset($_SESSION['supervisor_mode'])) && $employee['responsible_admin_id'] != $_SESSION['user_id']) {
        $_SESSION['employee_action_msg'] = "Access Denied: You are not responsible for this employee.";
        $_SESSION['employee_action_status_class'] = "alert-danger";
        header("Location: manage_employees.php");
        exit();
    }
    $emp_code = $employee['employee_code'];
    $emp_name = $employee['name'];

    // Retrieve corresponding users.id to delete complaints
    $user_query = mysqli_query($conn, "SELECT id FROM users WHERE employee_code='$emp_code' LIMIT 1");
    $user = mysqli_fetch_assoc($user_query);
    $user_id = $user ? $user['id'] : 0;

    // Start deletion transaction
    mysqli_begin_transaction($conn);

    try {
        // 1. Delete attendance complaints
        if ($user_id > 0) {
            mysqli_query($conn, "DELETE FROM attendance_complaints WHERE user_id='$user_id'");
        }

        // 2. Delete attendance records
        mysqli_query($conn, "DELETE FROM attendance WHERE employee_id='$id'");

        // 3. Delete leave requests
        mysqli_query($conn, "DELETE FROM leave_requests WHERE employee_id='$id'");

        // 4. Delete leave balance
        mysqli_query($conn, "DELETE FROM leave_balance WHERE user_id='$id'");

        // 5. Delete employee face encodings
        mysqli_query($conn, "DELETE FROM employee_face WHERE employee_id='$id'");

        // 6. Delete users credential record
        mysqli_query($conn, "DELETE FROM users WHERE employee_code='$emp_code'");

        // 7. Delete employees record
        mysqli_query($conn, "DELETE FROM employees WHERE id='$id'");

        mysqli_commit($conn);

        $_SESSION['employee_action_msg'] = "Employee '$emp_name' and all related records deleted successfully.";
        $_SESSION['employee_action_status_class'] = "alert-success";
    } catch (Exception $e) {
        mysqli_rollback($conn);
        $_SESSION['employee_action_msg'] = "Failed to delete employee: " . $e->getMessage();
        $_SESSION['employee_action_status_class'] = "alert-danger";
    }
} else {
    $_SESSION['employee_action_msg'] = "Employee record not found.";
    $_SESSION['employee_action_status_class'] = "alert-danger";
}

header("Location: manage_employees.php");
exit();
?>
