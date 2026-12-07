<?php
session_start();
include "config.php";
include "log_helper.php"; 

// SECURITY
if (!isset($_SESSION['user']) || $_SESSION['role'] != 'admin') {
    exit("Access denied");
}

// GET DATA
$id = intval($_POST['id'] ?? 0);
$name = trim($_POST['material_name'] ?? '');
$category_id = intval($_POST['category_id'] ?? 0);
$newPrice = floatval($_POST['price'] ?? 0);

// VALIDATION
if ($id <= 0) exit("Invalid material ID.");
if ($name == '') exit("Material name is required.");
if ($category_id <= 0) exit("Category is required.");
if ($newPrice < 0) exit("Price cannot be negative.");

// CHECK IF CATEGORY EXISTS
$catCheck = $conn->query("SELECT id FROM categories WHERE id = $category_id");
if ($catCheck->num_rows == 0) {
    exit("Invalid category selected.");
}

// GET OLD DATA
$oldData = $conn->query("SELECT * FROM inventory WHERE id = $id");
if ($oldData->num_rows == 0) {
    exit("Material not found.");
}
$old = $oldData->fetch_assoc();

// UPDATE MATERIAL
$stmt = $conn->prepare("
    UPDATE inventory
    SET
        material_name = ?,
        category_id = ?,
        price = ?
    WHERE id = ?
");

$stmt->bind_param("sidi", $name, $category_id, $newPrice, $id);

if ($stmt->execute()) {
    
    $changes = [];

    // 1. Check Name (Inayos ang format)
    if ($old['material_name'] !== $name) {
        $changes[] = "Name: " . htmlspecialchars($old['material_name']) . " → " . htmlspecialchars($name);
    }

    // 2. Check Category (Inayos ang format)
    if ($old['category_id'] != $category_id) {
        $oldCatName = $conn->query("SELECT category_name FROM categories WHERE id = {$old['category_id']}")->fetch_assoc()['category_name'] ?? 'Unknown';
        $newCatName = $conn->query("SELECT category_name FROM categories WHERE id = $category_id")->fetch_assoc()['category_name'] ?? 'Unknown';
        
        $changes[] = "Category: " . htmlspecialchars($oldCatName) . " → " . htmlspecialchars($newCatName);
    }

    // 3. Check Price (Inayos ang format)
    if ((float)$old['price'] !== (float)$newPrice) {
        $changes[] = "Price: ₱" . number_format($old['price'], 2) . " → ₱" . number_format($newPrice, 2);
    }

    // I-save sa logs kung may nabago
    if (!empty($changes)) {
        // Gagamitin pa rin natin ang implode para sa separator kung marami ang nabago
        $details = implode(" | ", $changes); 
        logActivity($conn, 'Edit Material', $name, $details);
    }
    
    echo "success";
} else {
    echo "error: " . $stmt->error;
}

$stmt->close();
$conn->close();
?>