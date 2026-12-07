<?php
// log_helper.php - Activity logging helper

function logActivity($conn, $action, $material_name = null, $details = null) {
    if (!isset($_SESSION['user_id'])) {
        $user_id = 0;
        $username = $_SESSION['user'] ?? 'Unknown';
    } else {
        $user_id = $_SESSION['user_id'];
        $username = $_SESSION['user'] ?? 'Unknown';
    }
    
    $stmt = $conn->prepare("INSERT INTO activity_logs (user_id, username, action, material_name, details) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("issss", $user_id, $username, $action, $material_name, $details);
    return $stmt->execute();
}
?>