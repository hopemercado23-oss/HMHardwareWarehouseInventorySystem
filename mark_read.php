<?php
session_start();
include "config.php";

if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo "unauthorized";
    exit();
}

$user_id = $_SESSION['user_id'] ?? 0;
$key = trim($_POST['key'] ?? '');
$count = (int)($_POST['count'] ?? 0);

if ($user_id <= 0 || $key === '') {
    http_response_code(400);
    echo "invalid";
    exit();
}

// INSERT OR UPDATE — kung existing na, i-update yung last_count
$stmt = $conn->prepare("
    INSERT INTO notification_reads
    (user_id, notification_key, last_count)
    VALUES (?, ?, ?)
    ON DUPLICATE KEY UPDATE
        last_count = VALUES(last_count),
        read_at = NOW()
");

$stmt->bind_param("isi", $user_id, $key, $count);

if ($stmt->execute()) {
    echo "success";
} else {
    echo "error";
}

$stmt->close();
?>