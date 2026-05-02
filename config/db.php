<?php
// Database configuration
$host = "localhost";
$user = "root";
$password = ""; // set your MySQL password if any
$dbname = "face_attendance2";

// Create connection
$conn = mysqli_connect($host, $user, $password, $dbname);

// Check connection
if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}
?>