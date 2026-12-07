<?php
session_start();
include "config.php";

if (!isset($_SESSION['user']) || $_SESSION['role'] != 'admin') {
    exit("Access denied");
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=activity_logs_' . date('Y-m-d') . '.csv');

$output = fopen('php://output', 'w');
fputcsv($output, ['Date', 'User', 'Action', 'Material', 'Details']);

$result = $conn->query("SELECT created_at, username, action, material_name, details FROM activity_logs ORDER BY created_at DESC");
while ($row = $result->fetch_assoc()) {
    fputcsv($output, [
        date('Y-m-d H:i:s', strtotime($row['created_at'])),
        $row['username'],
        $row['action'],
        $row['material_name'] ?? '',
        $row['details'] ?? ''
    ]);
}
fclose($output);
exit;
?>