<?php
session_start();
if (isset($_SESSION['supervisor_mode'])) {
    unset($_SESSION['supervisor_mode']);
}
header("Location: dashboard.php");
exit();
