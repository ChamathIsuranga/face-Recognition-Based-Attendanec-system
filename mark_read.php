<?php
session_start();
require_once "config/db.php";

if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    echo json_encode(["status" => "error", "message" => "Unauthorized"]);
    exit();
}

$user_id = $_SESSION['user_id'];

if (isset($_GET['mark_all'])) {
    $update = mysqli_query($conn, "UPDATE notifications SET is_read=1 WHERE user_id='$user_id'");
    if (isset($_GET['ajax'])) {
        echo json_encode(["status" => "success"]);
        exit();
    }
    header("Location: " . $_SERVER['HTTP_REFERER']);
    exit();
}

if (isset($_GET['id'])) {
    $id = intval($_GET['id']);
    
    // Fetch link first to redirect
    $query = mysqli_query($conn, "SELECT link FROM notifications WHERE id='$id' AND user_id='$user_id' LIMIT 1");
    $noti = mysqli_fetch_assoc($query);
    
    mysqli_query($conn, "UPDATE notifications SET is_read=1 WHERE id='$id' AND user_id='$user_id'");
    
    if ($noti && !empty($noti['link'])) {
        $redirect_url = $noti['link'];
        if ($_SESSION['role'] == 'employee') {
            if (strpos($redirect_url, 'employee/') === false && strpos($redirect_url, 'http') === false) {
                $redirect_url = 'employee/' . $redirect_url;
            }
        } else {
            if (strpos($redirect_url, 'admin/') === false && strpos($redirect_url, 'http') === false) {
                $redirect_url = 'admin/' . $redirect_url;
            }
        }
        header("Location: " . $redirect_url);
        exit();
    }
    header("Location: " . $_SERVER['HTTP_REFERER']);
    exit();
}
?>
