<?php
session_start();
include "config.php";
include "log_helper.php"; // IDINAGDAG PARA SA LOGS

if (isset($_SESSION['user_id']) && isset($_SESSION['user'])) {
    $user_id = $_SESSION['user_id'];
    $username = $_SESSION['user'];
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    
    $stmt = $conn->prepare("INSERT INTO login_logs (user_id, username, action, ip_address) VALUES (?, ?, 'logout', ?)");
    $stmt->bind_param("iss", $user_id, $username, $ip);
    $stmt->execute();
    $stmt->close();

    // IDINAGDAG: I-save sa Activity Logs
logActivity($conn, 'User Logout', '—', "Successfully logged out of the system.");}

session_destroy();
header("Location: login.php");
exit();
?>