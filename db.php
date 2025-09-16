<?php
// Set the PHP timezone to IST (UTC+5:30)
date_default_timezone_set('Asia/Kolkata');

$host = "localhost";
$dbname = "exam_portal1";
$username = "root";
$password = "Kakash@549";

try {
    $conn = new mysqli($host, $username, $password, $dbname);
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    // Set MySQL timezone to match PHP timezone
    $conn->query("SET time_zone = '+05:30'");
} catch (Exception $e) {
    die("Database connection error: " . $e->getMessage());
}
?>