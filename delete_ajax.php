<?php
session_start();
include "config.php";
include "log_helper.php";

if (!isset($_SESSION['user']) || $_SESSION['role'] != 'admin') {
    exit("Access denied");
}

$id = isset($_POST['id']) ? intval($_POST['id']) : 0;

if ($id <= 0) {
    exit("error");
}

$result = $conn->query("SELECT material_name FROM inventory WHERE id = $id");
if ($result->num_rows == 0) {
    exit("error");
}
$row = $result->fetch_assoc();
$material_name = $row['material_name'];

if ($conn->query("DELETE FROM inventory WHERE id = $id")) {
    logActivity($conn, 'Delete Item', $material_name, "Deleted material: $material_name");
    echo "success";
} else {
    echo "error";
}
?>