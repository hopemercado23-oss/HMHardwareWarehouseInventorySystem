<?php

session_start();
include "config.php";

// =====================================
// PROTECT PAGE
// =====================================

if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}


// =====================================
// ONLY POST REQUEST
// =====================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: defect.php");
    exit();
}


// =====================================
// GET USER INFORMATION
// =====================================

$user = $_SESSION['user'];


// =====================================
// GET FORM DATA
// =====================================

$material_id = $_POST['material_id'] ?? '';
$defect_type = $_POST['defect_type'] ?? '';
$description = $_POST['description'] ?? '';
$quantity = $_POST['quantity'] ?? 1;


// =====================================
// VALIDATION
// =====================================

if (
    empty($material_id) ||
    empty($defect_type) ||
    empty($description)
) {

    echo "Please complete all required fields.";
    exit();

}


$quantity = (int)$quantity;

if ($quantity < 1) {

    echo "Invalid quantity.";
    exit();

}


// =====================================
// CHECK MATERIAL
// =====================================

$check = $conn->prepare("
    SELECT material_name, quantity
    FROM inventory
    WHERE id = ?
");

$check->bind_param("i", $material_id);

$check->execute();

$result = $check->get_result();

if ($result->num_rows == 0) {

    echo "Material not found.";
    exit();

}

$material = $result->fetch_assoc();


// =====================================
// CHECK AVAILABLE STOCK
// =====================================

if ($quantity > $material['quantity']) {

    echo "Defective quantity cannot be greater than available stock.";
    exit();

}


// =====================================
// SAVE DEFECT REPORT
// =====================================

$stmt = $conn->prepare("
    INSERT INTO defects
    (
        material_id,
        material_name,
        defect_type,
        description,
        quantity,
        reported_by,
        status,
        created_at
    )
    VALUES
    (?, ?, ?, ?, ?, ?, 'Pending', NOW())
");


$stmt->bind_param(
    "isssis",
    $material_id,
    $material['material_name'],
    $defect_type,
    $description,
    $quantity,
    $user
);


// =====================================
// EXECUTE
// =====================================

if ($stmt->execute()) {

    echo "success";

} else {

    echo "Failed to save defect report.";

}


$stmt->close();
$check->close();
$conn->close();

?>