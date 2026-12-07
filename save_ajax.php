<?php 
session_start(); 
include "config.php"; 
 
// ===================================== 
// SECURITY 
// ===================================== 
 
if (!isset($_SESSION['user']) || $_SESSION['role'] != 'admin') { 
    exit("Access denied"); 
} 

// ===================================== 
// REAL-TIME CATEGORY CHECK (BAGONG DAGDAG)
// ===================================== 
if (isset($_GET['action']) && $_GET['action'] === 'check_category') {
    $checkName = trim($_GET['name'] ?? '');
    
    if ($checkName !== '') {
        $catStmt = $conn->prepare("SELECT id FROM categories WHERE category_name = ?");
        $catStmt->bind_param("s", $checkName);
        $catStmt->execute();
        $catResult = $catStmt->get_result();
        
        if ($catResult->num_rows > 0) {
            echo json_encode(['exists' => true]);
        } else {
            echo json_encode(['exists' => false]);
        }
        $catStmt->close();
    } else {
        echo json_encode(['exists' => false]);
    }
    exit(); // MAHALAGA: Para hindi tumuloy sa baba at mag-add ng material
}

// ===================================== 
// REAL-TIME SUPPLIER CHECK (BAGONG DAGDAG)
// ===================================== 
if (isset($_GET['action']) && $_GET['action'] === 'check_supplier') {
    $checkName = trim($_GET['name'] ?? '');
    
    if ($checkName !== '') {
        $supStmt = $conn->prepare("SELECT id FROM suppliers WHERE supplier_name = ?");
        $supStmt->bind_param("s", $checkName);
        $supStmt->execute();
        $supResult = $supStmt->get_result();
        
        if ($supResult->num_rows > 0) {
            echo json_encode(['exists' => true]);
        } else {
            echo json_encode(['exists' => false]);
        }
        $supStmt->close();
    } else {
        echo json_encode(['exists' => false]);
    }
    exit(); // MAHALAGA: Para hindi tumuloy sa baba at mag-add ng material
}
 
// ===================================== 
// GET FORM DATA 
// ===================================== 
 
$name = trim($_POST['material_name'] ?? ''); 
$category_id = (int)($_POST['category_id'] ?? 0); 
$supplier_id = (int)($_POST['supplier_id'] ?? 0); 
$price = floatval($_POST['price'] ?? 0); 
$quantity = 0; 
 
// ===================================== 
// VALIDATION 
// ===================================== 
 
if ($name == '' || $category_id <= 0 || $supplier_id <= 0) { 
    exit("error"); 
} 
 
if ($price < 0) { 
    exit("error"); 
} 
 
// ===================================== 
// CHECK DUPLICATE MATERIAL 
// ===================================== 
 
$checkStmt = $conn->prepare("SELECT id FROM inventory WHERE material_name = ?"); 
 
if (!$checkStmt) { 
    exit("error"); 
} 
 
$checkStmt->bind_param("s", $name); 
$checkStmt->execute(); 
$checkResult = $checkStmt->get_result(); 
 
if ($checkResult->num_rows > 0) { 
    $checkStmt->close(); 
    exit("duplicate"); 
} 
 
$checkStmt->close(); 
 
// ===================================== 
// CHECK IF CATEGORY EXISTS 
// ===================================== 
 
$catCheck = $conn->query("SELECT id FROM categories WHERE id = $category_id"); 
 
if (!$catCheck) { 
    exit("error"); 
} 
 
if ($catCheck->num_rows == 0) { 
    exit("error"); 
} 
 
// ===================================== 
// CHECK IF SUPPLIER EXISTS 
// ===================================== 
 
$supplierCheck = $conn->query("SELECT id FROM suppliers WHERE id = $supplier_id"); 
 
if (!$supplierCheck) { 
    exit("error"); 
} 
 
if ($supplierCheck->num_rows == 0) { 
    exit("error"); 
} 
 
// ===================================== 
// INSERT MATERIAL 
// ===================================== 
 
$total_received = 0; 
$defect_quantity = 0; 
$total_stock_value = 0; 
 
$stmt = $conn->prepare(" 
    INSERT INTO inventory 
    ( 
        material_name, 
        category_id, 
        quantity, 
        price, 
        total_received, 
        defect_quantity, 
        total_stock_value 
    ) 
    VALUES (?, ?, ?, ?, ?, ?, ?) 
"); 
 
if (!$stmt) { 
    exit("error"); 
} 
 
$stmt->bind_param( 
    "siidddd", 
    $name, 
    $category_id, 
    $quantity, 
    $price, 
    $total_received, 
    $defect_quantity, 
    $total_stock_value 
); 
 
if ($stmt->execute()) { 
 
    $inventory_id = $conn->insert_id; 
 
    $user_id = (int)($_SESSION['user_id'] ?? 0); 
    $username = $_SESSION['user'] ?? 'Unknown'; 
 
    // ===================================== 
    // INSERT INITIAL BATCH WITH SUPPLIER 
    // ===================================== 
 
    $batchStmt = $conn->prepare(" 
        INSERT INTO inventory_batches 
        ( 
            inventory_id, 
            quantity, 
            remaining_quantity, 
            price, 
            defect_quantity, 
            supplier_id 
        ) 
        VALUES (?, 0, 0, ?, 0, ?) 
    "); 
 
    if ($batchStmt) { 
 
        $batchStmt->bind_param( 
            "idi", 
            $inventory_id, 
            $price, 
            $supplier_id 
        ); 
 
        $batchStmt->execute(); 
        $batchStmt->close(); 
    } 
 
    // ===================================== 
    // INSERT INITIAL TRANSACTION 
    // ===================================== 
 
    $stmt2 = $conn->prepare(" 
        INSERT INTO inventory_transactions  
        ( 
            inventory_id, 
            material_name, 
            transaction_type, 
            quantity, 
            reason, 
            user_id, 
            username 
        )  
        VALUES (?, ?, 'ADD', ?, 'N/A', ?, ?) 
    "); 
 
    if ($stmt2) { 
 
        $stmt2->bind_param( 
            "isiis", 
            $inventory_id, 
            $name, 
            $quantity, 
            $user_id, 
            $username 
        ); 
 
        $stmt2->execute(); 
        $stmt2->close(); 
    } 
 
    // ===================================== 
    // INSERT ACTIVITY LOG 
    // ===================================== 
 
    $action = "Add Material"; 
    $details = "Added new material to inventory."; 
 
    $logStmt = $conn->prepare(" 
        INSERT INTO activity_logs 
        ( 
            user_id, 
            username, 
            action, 
            material_name, 
            details 
        ) 
        VALUES (?, ?, ?, ?, ?) 
    "); 
 
    if ($logStmt) { 
 
        $logStmt->bind_param( 
            "issss", 
            $user_id, 
            $username, 
            $action, 
            $name, 
            $details 
        ); 
 
        $logStmt->execute(); 
        $logStmt->close(); 
    } 
 
    // ===================================== 
    // SUCCESS 
    // ===================================== 
 
    echo "success"; 
 
} else { 
 
    echo "error"; 
} 
 
$stmt->close(); 
 
?>