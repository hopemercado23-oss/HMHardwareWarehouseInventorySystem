<?php
include "config.php";

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    echo "Access denied!";
    exit();
} 
// Get ID from URL
$id = $_GET['id'];

// Delete record
$sql = "DELETE FROM inventory WHERE id=$id";

if ($conn->query($sql)) {
    header("Location: inventory.php");
} else {
    echo "Error deleting record: " . $conn->error;
}
?>