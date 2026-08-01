<?php
session_start();
if (isset($_SESSION['role']) && ($_SESSION['role'] == 'admin' || $_SESSION['role'] == 'manager')) {
    $_SESSION['supervisor_mode'] = true;
}
header("Location: dashboard.php");
exit();
