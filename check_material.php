<?php
session_start();
include "config.php";

if (!isset($_SESSION['user'])) {
    exit("error");
}

$name = isset($_GET['name']) ? trim($_GET['name']) : '';

if ($name == '') {
    exit("error");
}

$check = $conn->query("SELECT id FROM inventory WHERE material_name = '$name'");
echo ($check->num_rows > 0) ? "exists" : "available";
?>