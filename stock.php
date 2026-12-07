<?php
session_start();
include "config.php";
include "log_helper.php";

if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    header("Location: inventory.php");
    exit();
}

$itemQuery = $conn->query("SELECT * FROM inventory WHERE id = $id");

if ($itemQuery->num_rows == 0) {
    header("Location: inventory.php");
    exit();
}

$item = $itemQuery->fetch_assoc();

// GET CATEGORY NAME
$catQuery = $conn->query("
    SELECT category_name 
    FROM categories 
    WHERE id = {$item['category_id']}
");

$categoryName = $catQuery->fetch_assoc()['category_name']
    ?? $item['category']
    ?? 'N/A';

// GET SUPPLIERS
$supplierQuery = $conn->query("
    SELECT id, supplier_name
    FROM suppliers
    ORDER BY supplier_name ASC
");

// GET CONFIRMED REORDER REQUESTS
$reorderRequestQuery = $conn->query("
    SELECT
        rr.id,
        rr.requested_quantity,
        rr.supplier_id, 
        rr.status,
        rr.supplier_status,
        rr.delivery_status,
        s.supplier_name
    FROM reorder_requests rr
    LEFT JOIN suppliers s
        ON s.id = rr.supplier_id
    WHERE rr.inventory_id = $id
      AND rr.status = 'Supplier Confirmed'
      AND rr.supplier_status = 'Confirmed'
      AND rr.delivery_status = 'Pending'
    ORDER BY rr.id DESC
");

// GET CURRENT SUPPLIER
$currentSupplierId = 0;

$latestSupplierQuery = $conn->query("
    SELECT supplier_id
    FROM inventory_batches
    WHERE inventory_id = $id
      AND supplier_id IS NOT NULL
    ORDER BY batch_date DESC, id DESC
    LIMIT 1
");

if ($latestSupplierQuery && $latestSupplierQuery->num_rows > 0) {
    $latestSupplier = $latestSupplierQuery->fetch_assoc();
    $currentSupplierId = (int)$latestSupplier['supplier_id'];
}

// CURRENT INVENTORY VALUE
$valueQuery = $conn->query("
    SELECT 
        COALESCE(SUM(remaining_quantity * price), 0) AS total_value
    FROM inventory_batches 
    WHERE inventory_id = $id 
      AND remaining_quantity > 0
");

$totalBatchValue =
    (float)($valueQuery->fetch_assoc()['total_value'] ?? 0);

if ($totalBatchValue > 0) {
    $currentValue = $totalBatchValue;
} else {
    $currentValue =
        (float)$item['quantity'] * (float)$item['price'];
}

// DEFAULT VALUES
if (!isset($item['total_received'])) {
    $item['total_received'] = $item['quantity'];
}

if (!isset($item['defect_quantity'])) {
    $item['defect_quantity'] = 0;
}

$message = '';
$messageType = '';

$user_id = $_SESSION['user_id'] ?? 0;
$username = $_SESSION['user'] ?? 'Unknown';
$userRole = $_SESSION['role'] ?? 'staff';
$userName = $_SESSION['user'] ?? 'User';

// PROCESS TRANSACTION
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $transactionType = $_POST['transaction_type'] ?? '';
    $quantity = (int)($_POST['quantity'] ?? 0);
    $reason = trim($_POST['reason'] ?? '');

    if (
        empty($transactionType) ||
        ($transactionType !== 'adjustment' && $quantity <= 0)
    ) {
        $message = "Please select a transaction type and enter a valid quantity.";
        $messageType = 'danger';
    } else {

        // STOCK IN
        if ($transactionType === 'in') {

            $stockInSource = $_POST['stock_in_source'] ?? 'direct';
            $supplierId = (int)($_POST['supplier_id'] ?? 0);
            $reorderRequestId = (int)($_POST['reorder_request_id'] ?? 0);

            $reorderRequest = null;

            // FROM REORDER
            if ($stockInSource === 'reorder') {

                if ($reorderRequestId <= 0) {
                    $message = "Please select a confirmed reorder request.";
                    $messageType = 'danger';
                } else {

                    $reorderStmt = $conn->prepare("
                        SELECT
                            rr.id,
                            rr.requested_quantity,
                            rr.supplier_id,
                            rr.status,
                            rr.supplier_status,
                            rr.delivery_status,
                            s.supplier_name
                        FROM reorder_requests rr
                        LEFT JOIN suppliers s
                            ON s.id = rr.supplier_id
                        WHERE rr.id = ?
                          AND rr.inventory_id = ?
                          AND rr.status = 'Supplier Confirmed'
                          AND rr.supplier_status = 'Confirmed'
                          AND rr.delivery_status = 'Pending'
                        LIMIT 1
                    ");

                    $reorderStmt->bind_param("ii", $reorderRequestId, $id);
                    $reorderStmt->execute();
                    $reorderResult = $reorderStmt->get_result();

                    if ($reorderResult->num_rows === 0) {
                        $message = "Invalid reorder request. It must be supplier-confirmed and not yet completed.";
                        $messageType = 'danger';
                    } else {
                        $reorderRequest = $reorderResult->fetch_assoc();
                        $supplierId = (int)$reorderRequest['supplier_id'];

                        if ($supplierId <= 0) {
                            $message = "The selected reorder request has no valid supplier.";
                            $messageType = 'danger';
                            $reorderRequest = null;
                        } elseif ($quantity !== (int)$reorderRequest['requested_quantity']) {
                            $message = "For this Reorder Request, Stock In quantity must exactly match the requested quantity of " . (int)$reorderRequest['requested_quantity'] . ".";
                            $messageType = 'danger';
                            $reorderRequest = null;
                        }
                    }

                    $reorderStmt->close();
                }

            // DIRECT
            } elseif ($stockInSource === 'direct') {

                if ($supplierId <= 0) {
                    $message = "Please select a supplier.";
                    $messageType = 'danger';
                } elseif ($reason === '') {
                    $message = "Reason / source reference is required for Direct Stock In.";
                    $messageType = 'danger';
                }

            } else {
                $message = "Invalid Stock In source.";
                $messageType = 'danger';
            }

            // CONTINUE
            if ($messageType !== 'danger') {

                $newQuantity = $item['quantity'] + $quantity;
                $newTotalReceived = $item['total_received'] + $quantity;

                if ($stockInSource === 'reorder') {
                    $finalReason = !empty($reason)
                        ? $reason
                        : 'Stock In from Reorder Request #' . $reorderRequestId;
                } else {
                    $finalReason = $reason;
                }

                $conn->query("
                    UPDATE inventory 
                    SET 
                        quantity = $newQuantity,
                        total_received = $newTotalReceived
                    WHERE id = $id
                ");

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
                    VALUES (?, ?, ?, ?, 0, ?)
                ");

                $batchStmt->bind_param(
                    "iiidi",
                    $id,
                    $quantity,
                    $quantity,
                    $item['price'],
                    $supplierId
                );

                $batchStmt->execute();
                $batchStmt->close();

                $stmt = $conn->prepare("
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
                    VALUES (?, ?, 'IN', ?, ?, ?, ?)
                ");

                $stmt->bind_param(
                    "isisis",
                    $id,
                    $item['material_name'],
                    $quantity,
                    $finalReason,
                    $user_id,
                    $username
                );

                if ($stmt->execute()) {

                    if ($stockInSource === 'reorder' && $reorderRequest !== null) {
                        $requestedQty = (int)$reorderRequest['requested_quantity'];

                        if ($quantity === $requestedQty) {
                            $completeReorder = $conn->prepare("
                                UPDATE reorder_requests
                                SET
                                    status = 'Completed',
                                    delivery_status = 'Completed',
                                    completed_at = NOW()
                                WHERE id = ?
                                  AND inventory_id = ?
                            ");

                            $completeReorder->bind_param("ii", $reorderRequestId, $id);
                            $completeReorder->execute();
                            $completeReorder->close();
                        }
                    }

                    logActivity(
                        $conn,
                        'Stock In',
                        $item['material_name'],
                        "Added $quantity item(s). Supplier ID: $supplierId. Reason: $finalReason"
                    );

                    if ($stockInSource === 'reorder') {
                        $message = "Successfully received $quantity item(s) from Reorder Request #$reorderRequestId.";
                    } else {
                        $message = "Successfully added $quantity item(s)!";
                    }

                    $messageType = 'success';

                } else {
                    $message = "Error saving transaction: " . $stmt->error;
                    $messageType = 'danger';
                }

                $stmt->close();
            }
        }

        // STOCK OUT
        elseif ($transactionType === 'out') {

            if (empty($reason)) {
                $message = "⚠️ REASON IS REQUIRED for Stock Out.";
                $messageType = 'danger';
            } elseif ($quantity > $item['quantity']) {
                $message = "Insufficient stock! Only {$item['quantity']} available.";
                $messageType = 'danger';
            } else {

                $batchCheck = $conn->query("
                    SELECT COUNT(*) AS total 
                    FROM inventory_batches 
                    WHERE inventory_id = $id 
                      AND remaining_quantity > 0
                ");

                $hasBatches = $batchCheck->fetch_assoc()['total'] > 0;

                if ($hasBatches) {
                    $remainingQty = $quantity;

                    $batchQueryOut = $conn->query("
                        SELECT id, remaining_quantity, price
                        FROM inventory_batches 
                        WHERE inventory_id = $id 
                          AND remaining_quantity > 0 
                        ORDER BY batch_date ASC, id ASC
                    ");

                    while ($remainingQty > 0 && $batch = $batchQueryOut->fetch_assoc()) {
                        $takeQty = min($remainingQty, $batch['remaining_quantity']);
                        $newRemaining = $batch['remaining_quantity'] - $takeQty;

                        $conn->query("
                            UPDATE inventory_batches 
                            SET remaining_quantity = $newRemaining 
                            WHERE id = {$batch['id']}
                        ");

                        $remainingQty -= $takeQty;
                    }
                }

                $newQuantity = $item['quantity'] - $quantity;

                $conn->query("
                    UPDATE inventory 
                    SET quantity = $newQuantity 
                    WHERE id = $id
                ");

                $stmt = $conn->prepare("
                    INSERT INTO inventory_transactions 
                    (
                        inventory_id, material_name, transaction_type,
                        quantity, reason, user_id, username
                    ) 
                    VALUES (?, ?, 'OUT', ?, ?, ?, ?)
                ");

                $stmt->bind_param(
                    "isisis",
                    $id,
                    $item['material_name'],
                    $quantity,
                    $reason,
                    $user_id,
                    $username
                );

                if ($stmt->execute()) {
                    logActivity($conn, 'Stock Out', $item['material_name'],
                        "Removed $quantity item(s). Reason: $reason");

                    $message = "Successfully removed $quantity item(s). Reason: $reason";
                    $messageType = 'success';
                } else {
                    $message = "Error saving transaction: " . $stmt->error;
                    $messageType = 'danger';
                }

                $stmt->close();
            }
        }

        // DEFECTIVE
        elseif ($transactionType === 'defective') {

            if ($quantity > $item['quantity']) {
                $message = "Insufficient stock! Only {$item['quantity']} available.";
                $messageType = 'danger';
            } else {

                $batchCheck = $conn->query("
                    SELECT COUNT(*) AS total
                    FROM inventory_batches
                    WHERE inventory_id = $id
                      AND remaining_quantity > 0
                ");

                $hasBatches = $batchCheck->fetch_assoc()['total'] > 0;

                if ($hasBatches) {
                    $remainingQty = $quantity;

                    $batchQueryDef = $conn->query("
                        SELECT id, remaining_quantity, defect_quantity, price
                        FROM inventory_batches
                        WHERE inventory_id = $id
                          AND remaining_quantity > 0
                        ORDER BY batch_date DESC, id DESC
                    ");

                    while ($remainingQty > 0 && $batch = $batchQueryDef->fetch_assoc()) {
                        $takeQty = min($remainingQty, $batch['remaining_quantity']);
                        $newRemaining = $batch['remaining_quantity'] - $takeQty;
                        $newDefectQty = $batch['defect_quantity'] + $takeQty;

                        $updateBatch = $conn->prepare("
                            UPDATE inventory_batches
                            SET remaining_quantity = ?, defect_quantity = ?
                            WHERE id = ?
                        ");

                        $updateBatch->bind_param("iii", $newRemaining, $newDefectQty, $batch['id']);
                        $updateBatch->execute();
                        $updateBatch->close();

                        $remainingQty -= $takeQty;
                    }
                }

                $newQuantity = $item['quantity'] - $quantity;
                $newDefectQty = $item['defect_quantity'] + $quantity;

                $conn->query("
                    UPDATE inventory
                    SET quantity = $newQuantity, defect_quantity = $newDefectQty
                    WHERE id = $id
                ");

                $autoReason = 'defect';

                $stmt = $conn->prepare("
                    INSERT INTO inventory_transactions 
                    (
                        inventory_id, material_name, transaction_type,
                        quantity, reason, user_id, username
                    ) 
                    VALUES (?, ?, 'DEFECTIVE', ?, ?, ?, ?)
                ");

                $stmt->bind_param(
                    "isisis",
                    $id,
                    $item['material_name'],
                    $quantity,
                    $autoReason,
                    $user_id,
                    $username
                );

                if ($stmt->execute()) {
                    logActivity($conn, 'Defect', $item['material_name'],
                        "Marked $quantity item(s) as defective.");

                    $message = "Successfully marked $quantity item(s) as defective.";
                    $messageType = 'success';
                } else {
                    $message = "Error saving transaction: " . $stmt->error;
                    $messageType = 'danger';
                }

                $stmt->close();
            }
        }

        // ADJUSTMENT
        elseif ($transactionType === 'adjustment') {

            $adjustmentQty = (int)($_POST['adjustment_quantity'] ?? 0);
            $adjustmentReason = trim($_POST['adjustment_reason'] ?? '');

            if ($adjustmentQty == 0) {
                $message = "Please enter an adjustment quantity.";
                $messageType = 'danger';
            } elseif ($adjustmentReason === '') {
                $message = "Adjustment reason is required.";
                $messageType = 'danger';
            }

            elseif ($adjustmentQty > 0) {

                $newQuantity = $item['quantity'] + $adjustmentQty;
                $newTotalReceived = $item['total_received'] + $adjustmentQty;

                $conn->query("
                    UPDATE inventory
                    SET quantity = $newQuantity, total_received = $newTotalReceived
                    WHERE id = $id
                ");

                $batchStmt = $conn->prepare("
                    INSERT INTO inventory_batches
                    (inventory_id, quantity, remaining_quantity, price, defect_quantity, supplier_id)
                    VALUES (?, ?, ?, ?, 0, NULL)
                ");

                $batchStmt->bind_param("iiid", $id, $adjustmentQty, $adjustmentQty, $item['price']);
                $batchStmt->execute();
                $batchStmt->close();

                $stmt = $conn->prepare("
                    INSERT INTO inventory_transactions
                    (inventory_id, material_name, transaction_type, quantity, reason, user_id, username)
                    VALUES (?, ?, 'ADJUSTMENT', ?, ?, ?, ?)
                ");

                $stmt->bind_param(
                    "isisis",
                    $id,
                    $item['material_name'],
                    $adjustmentQty,
                    $adjustmentReason,
                    $user_id,
                    $username
                );

                if ($stmt->execute()) {
                    logActivity($conn, 'Stock Adjustment', $item['material_name'],
                        "Added $adjustmentQty item(s). Reason: $adjustmentReason");

                    $message = "Stock adjusted: +$adjustmentQty item(s).";
                    $messageType = 'success';
                } else {
                    $message = "Error saving adjustment: " . $stmt->error;
                    $messageType = 'danger';
                }

                $stmt->close();
            }

            else {

                $deductQty = abs($adjustmentQty);

                if ($deductQty > $item['quantity']) {
                    $message = "Insufficient stock! Only {$item['quantity']} available.";
                    $messageType = 'danger';
                } else {

                    $remainingQty = $deductQty;

                    $batchQueryAdjust = $conn->query("
                        SELECT id, remaining_quantity
                        FROM inventory_batches
                        WHERE inventory_id = $id
                          AND remaining_quantity > 0
                        ORDER BY batch_date ASC, id ASC
                    ");

                    while ($remainingQty > 0 && $batch = $batchQueryAdjust->fetch_assoc()) {
                        $takeQty = min($remainingQty, $batch['remaining_quantity']);
                        $newRemaining = $batch['remaining_quantity'] - $takeQty;

                        $updateBatch = $conn->prepare("
                            UPDATE inventory_batches
                            SET quantity = quantity - ?, remaining_quantity = ?
                            WHERE id = ?
                        ");

                        $updateBatch->bind_param("iii", $takeQty, $newRemaining, $batch['id']);
                        $updateBatch->execute();
                        $updateBatch->close();

                        $remainingQty -= $takeQty;
                    }

                    $newQuantity = $item['quantity'] - $deductQty;

                    $conn->query("
                        UPDATE inventory
                        SET quantity = $newQuantity
                        WHERE id = $id
                    ");

                    $stmt = $conn->prepare("
                        INSERT INTO inventory_transactions
                        (inventory_id, material_name, transaction_type, quantity, reason, user_id, username)
                        VALUES (?, ?, 'ADJUSTMENT', ?, ?, ?, ?)
                    ");

                    $stmt->bind_param(
                        "isisis",
                        $id,
                        $item['material_name'],
                        $deductQty,
                        $adjustmentReason,
                        $user_id,
                        $username
                    );

                    if ($stmt->execute()) {
                        logActivity($conn, 'Stock Adjustment', $item['material_name'],
                            "Deducted $deductQty item(s). Reason: $adjustmentReason");

                        $message = "Stock adjusted: -$deductQty item(s).";
                        $messageType = 'success';
                    } else {
                        $message = "Error saving adjustment: " . $stmt->error;
                        $messageType = 'danger';
                    }

                    $stmt->close();
                }
            }
        }

        // REFRESH ITEM
        $itemQuery = $conn->query("SELECT * FROM inventory WHERE id = $id");
        $item = $itemQuery->fetch_assoc();

        if (!isset($item['total_received'])) {
            $item['total_received'] = $item['quantity'];
        }

        if (!isset($item['defect_quantity'])) {
            $item['defect_quantity'] = 0;
        }

        // RECALCULATE VALUE
        $valueQuery = $conn->query("
            SELECT COALESCE(SUM(remaining_quantity * price), 0) AS total_value
            FROM inventory_batches
            WHERE inventory_id = $id AND remaining_quantity > 0
        ");

        $totalBatchValue = (float)($valueQuery->fetch_assoc()['total_value'] ?? 0);

        if ($totalBatchValue > 0) {
            $currentValue = $totalBatchValue;
        } else {
            $currentValue = (float)$item['quantity'] * (float)$item['price'];
        }

        // SYNC
        $currentValueForDB = (float)$currentValue;

        $conn->query("
            UPDATE inventory
            SET total_stock_value = $currentValueForDB
            WHERE id = $id
        ");
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Stock Management</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="style.css?v=<?= time() ?>">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

</head>

<body>


<!-- SIDEBAR -->

<aside class="sidebar">

    <div class="brand">
        <div class="brand-icon"><i class="bi bi-tools"></i></div>
        <div class="brand-title">HM HARDWARE WAREHOUSE</div>
        <div class="brand-subtitle">INVENTORY SYSTEM</div>
    </div>

    <div class="sidebar-menu">

        <a href="dashboard.php">
            <i class="bi bi-house-fill"></i>
            <span>Dashboard</span>
        </a>

        <a href="inventory.php" class="active">
            <i class="bi bi-box-fill"></i>
            <span>Inventory</span>
        </a>

        <a href="reorder_requests.php">
            <i class="bi bi-arrow-repeat"></i>
            <span>Reorder Requests</span>
        </a>

        <?php if ($userRole == 'admin'): ?>
            
        <?php endif; ?>

        <a href="supplier.php">
            <i class="bi bi-truck"></i>
            <span>Supplier Management</span>
        </a>

        <a href="reports.php">
            <i class="bi bi-bar-chart-fill"></i>
            <span>Reports</span>
        </a>

        <?php if ($userRole == 'admin'): ?>
            <a href="logs.php">
                <i class="bi bi-clock-history"></i>
                <span>Logs</span>
            </a>

            <a href="add_staff.php">
                <i class="bi bi-people-fill"></i>
                <span>Users</span>
            </a>
        <?php endif; ?>

    </div>

    <div class="sidebar-bottom">
        <a href="logout.php" class="logout-link">
            <i class="bi bi-box-arrow-right"></i>
            <span>Logout</span>
        </a>
    </div>

</aside>


<!-- MAIN -->

<main class="main">

    <header class="top-header">
        <div class="system-name">
            HM Hardware Warehouse Inventory System
        </div>

        <div class="header-right">
            <div class="profile">
                <div class="profile-icon">
                    <i class="bi bi-person-fill"></i>
                </div>
                <div>
                    <div class="profile-name">
                        <?= htmlspecialchars(ucfirst($userName)) ?>
                    </div>
                    <div class="profile-role">
                        <?= htmlspecialchars(ucfirst($userRole)) ?>
                    </div>
                </div>
                <i class="bi bi-chevron-down"></i>
            </div>
        </div>
    </header>


    <section class="content">

        <!-- PAGE TITLE -->

        <div class="card-box">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

                <div>
                    <h2 class="page-title">
                        <i class="bi bi-box-seam"></i>
                        Stock Management
                    </h2>
                    <p class="page-subtitle">
                        Manage inventory for
                        <?= htmlspecialchars($item['material_name']) ?>
                    </p>
                </div>

                <a href="inventory.php" class="back-btn">
                    <i class="bi bi-arrow-left"></i>
                    Back to Inventory
                </a>

            </div>
        </div>


        <!-- STOCK DETAILS -->

        <div class="card-box">
            <div class="form-card">

                <!-- INFO BOXES -->

                <div class="row g-3 mb-4">

                    <div class="col-md-6">
                        <div class="batch-info" style="margin-bottom:0;">
                            <div class="stat-label">Category</div>
                            <div class="stat-value">
                                <?= htmlspecialchars($categoryName) ?>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="batch-info" style="margin-bottom:0;">
                            <div class="stat-label">Current Stock</div>
                            <div class="stat-value green">
                                <?= (int)$item['quantity'] ?>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="batch-info" style="margin-bottom:0;">
                            <div class="stat-label">Price</div>
                            <div class="stat-value">
                                ₱<?= number_format($item['price'], 2) ?>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="batch-info" style="margin-bottom:0;">
                            <div class="stat-label">Current Inventory Value</div>
                            <div class="stat-value green">
                                ₱<?= number_format($currentValue, 2) ?>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="batch-info" style="margin-bottom:0;">
                            <div class="stat-label">Total Received</div>
                            <div class="stat-value">
                                <?= (int)$item['total_received'] ?>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="batch-info" style="margin-bottom:0;">
                            <div class="stat-label">Total Defective</div>
                            <div class="stat-value" style="color:#dc3545;">
                                <?= (int)$item['defect_quantity'] ?>
                            </div>
                        </div>
                    </div>

                </div>


                <?php if ($message): ?>
                    <div class="alert alert-<?= $messageType ?> alert-dismissible fade show" role="alert">
                        <?= $message ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>


                <div class="divider"></div>


                <!-- STOCK TRANSACTION -->

                <h5 style="font-size:16px;font-weight:700;margin:0 0 16px 0;color:#1a2332;">
                    <i class="bi bi-arrow-left-right" style="color:#1478ff;"></i>
                    Stock Transaction
                </h5>


                <form method="POST" action="">

                    <!-- TRANSACTION TYPE -->

                    <div class="mb-3">
                        <label class="form-label">Select transaction</label>

                        <select name="transaction_type"
                                id="transactionType"
                                class="form-select"
                                required>

                            <option value=""> Select transaction </option>
                            <option value="in">📥 Stock In</option>
                            <option value="out">📤 Stock Out</option>
                            <option value="defective">⚠️ Defective</option>
                            <option value="adjustment">🔧 Stock Adjustment</option>

                        </select>
                    </div>


                    <!-- STOCK IN SOURCE -->

                    <div class="mb-3" id="stockInSourceGroup" style="display:none;">
                        <label class="form-label">Stock In Source</label>

                        <select name="stock_in_source"
                                id="stockInSource"
                                class="form-select">

                            <option value=""> Select Source </option>
                            <option value="reorder">📋 From Reorder Request</option>
                            <option value="direct">📦 Other / Direct Stock In</option>

                        </select>
                    </div>


                    <!-- REORDER REQUEST -->

                    <div class="mb-3" id="reorderRequestGroup" style="display:none;">
                        <label class="form-label">Confirmed Reorder Request</label>

                        <select name="reorder_request_id"
                                id="reorderRequestId"
                                class="form-select">

                            <option value=""> Select Reorder Request </option>

                            <?php if ($reorderRequestQuery && $reorderRequestQuery->num_rows > 0): ?>
                                <?php while ($reorder = $reorderRequestQuery->fetch_assoc()): ?>

                                    <option value="<?= (int)$reorder['id'] ?>"
        data-quantity="<?= (int)$reorder['requested_quantity'] ?>"
        data-supplier="<?= htmlspecialchars($reorder['supplier_name'] ?? 'N/A', ENT_QUOTES) ?>"
        data-supplier-id="<?= (int)$reorder['supplier_id'] ?>"> <!-- DINAGDAG ITO -->

    Request #<?= (int)$reorder['id'] ?>
    - <?= (int)$reorder['requested_quantity'] ?> item(s)
    - <?= htmlspecialchars($reorder['supplier_name'] ?? 'N/A') ?>

</option>

                                <?php endwhile; ?>
                            <?php else: ?>

                                <option value="" disabled>
                                    No supplier-confirmed reorder request available
                                </option>

                            <?php endif; ?>

                        </select>

                        <small class="text-muted" style="font-size:12px;">
                        </small>

                        <div id="reorderSupplierInfo"
                             style="display:none;margin-top:8px;padding:9px 12px;background:#f8fafc;border-radius:8px;font-size:13px;">
                            Supplier:
                            <strong id="reorderSupplierName"></strong>
                        </div>
                    </div>


                    <!-- SUPPLIER -->

                    <div class="mb-3" id="supplierGroup" style="display:none;">
                        <label class="form-label">Supplier</label>

                        <select name="supplier_id"
                                id="supplierId"
                                class="form-select">

                            <option value=""> Select Supplier </option>

                            <?php if ($supplierQuery && $supplierQuery->num_rows > 0): ?>
                                <?php while ($supplier = $supplierQuery->fetch_assoc()): ?>

                                    <option value="<?= (int)$supplier['id'] ?>"
                                            <?= ((int)$currentSupplierId === (int)$supplier['id']) ? 'selected' : '' ?>>

                                        <?= htmlspecialchars($supplier['supplier_name']) ?>

                                    </option>

                                <?php endwhile; ?>
                            <?php endif; ?>

                        </select>

                        <small class="text-muted" style="font-size:12px;">
                            Select the supplier for this direct incoming stock.
                        </small>
                    </div>


                    <!-- QUANTITY -->

                    <div class="mb-3">
                        <label class="form-label">Quantity</label>

                        <input type="number"
                               name="quantity"
                               id="normalQuantity"
                               class="form-control"
                               min="1"
                               placeholder="Enter quantity..."
                               required>
                    </div>


                    <!-- REASON -->

                    <div class="mb-3" id="reasonGroup">
                        <label class="form-label">Reason</label>

                        <input type="text"
                               name="reason"
                               id="reasonInput"
                               class="form-control"
                               placeholder="Example: New delivery / Used for welding">

                        <small class="text-muted" id="reasonHelp" style="font-size:12px;">
                            Required for Stock Out.
                            Required for Direct Stock In.
                            Optional for Reorder Stock In.
                            Auto-set for Defective.
                        </small>
                    </div>


                    <!-- ADJUSTMENT -->

                    <div id="adjustmentGroup" style="display:none;">

                        <div class="mb-3">
                            <label class="form-label">Adjustment Quantity</label>

                            <input type="number"
                                   name="adjustment_quantity"
                                   id="adjustmentQuantity"
                                   class="form-control"
                                   step="1"
                                   placeholder="Example: +2 or -2">

                            <small class="text-muted" style="font-size:12px;">
                            </small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Reason</label>

                            <input type="text"
                                   name="adjustment_reason"
                                   id="adjustmentReason"
                                   class="form-control"
                                   placeholder="Example: Physical Count">
                        </div>

                    </div>


                    <!-- BUTTONS -->

                    <div class="d-flex gap-2">

                        <button type="submit" class="btn btn-primary"
                                style="border-radius:10px;padding:10px 24px;font-weight:600;font-size:14px;">
                            <i class="bi bi-check-circle"></i>
                            Save Transaction
                        </button>

                        <a href="inventory.php" class="btn btn-secondary"
                           style="border-radius:10px;padding:10px 24px;font-weight:500;font-size:14px;">
                            <i class="bi bi-x-circle"></i>
                            Cancel
                        </a>

                    </div>

                </form>

            </div>
        </div>


        <footer class="footer">
            © 2026 HM Hardware Warehouse Inventory System. All rights reserved.
        </footer>

    </section>

</main>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>


<script>

$(document).ready(function() {

    $('#transactionType').change(function() {

        let selected = $(this).val();

        let reasonGroup = $('#reasonGroup');
        let reasonInput = $('#reasonInput');
        let reasonHelp = $('#reasonHelp');
        let adjustmentGroup = $('#adjustmentGroup');
        let normalQuantity = $('#normalQuantity');
        let adjustmentQuantity = $('#adjustmentQuantity');
        let adjustmentReason = $('#adjustmentReason');
        let supplierGroup = $('#supplierGroup');
        let supplierId = $('#supplierId');
        let stockInSourceGroup = $('#stockInSourceGroup');
        let stockInSource = $('#stockInSource');
        let reorderRequestGroup = $('#reorderRequestGroup');
        let reorderRequestId = $('#reorderRequestId');

        // ADJUSTMENT
        if (selected === 'adjustment') {

            adjustmentGroup.show();
            normalQuantity.hide();
            normalQuantity.removeAttr('required');
            normalQuantity.val('');
            reasonGroup.hide();
            reasonInput.removeAttr('required');
            reasonInput.val('');
            supplierGroup.hide();
            supplierId.removeAttr('required');
            stockInSourceGroup.hide();
            stockInSource.val('');
            stockInSource.removeAttr('required');
            reorderRequestGroup.hide();
            reorderRequestId.removeAttr('required');
            reorderRequestId.val('');
            $('#reorderSupplierInfo').hide();
            adjustmentQuantity.prop('required', true);
            adjustmentReason.prop('required', true);

        } else {

            adjustmentGroup.hide();
            adjustmentQuantity.removeAttr('required');
            adjustmentQuantity.val('');
            adjustmentReason.removeAttr('required');
            adjustmentReason.val('');
            normalQuantity.show();
            normalQuantity.prop('required', true);

            // STOCK IN
            if (selected === 'in') {

                stockInSourceGroup.show();
                stockInSource.prop('required', true);
                supplierGroup.hide();
                supplierId.removeAttr('required');
                reorderRequestGroup.hide();
                reorderRequestId.removeAttr('required');
                reasonGroup.show();
                reasonInput.removeAttr('required');
                reasonHelp.text('Select a Stock In source first.');
                reasonInput.attr('placeholder', 'Optional note / delivery reference');

            // DEFECTIVE
            } else if (selected === 'defective') {

                stockInSourceGroup.hide();
                stockInSource.val('');
                stockInSource.removeAttr('required');
                reorderRequestGroup.hide();
                reorderRequestId.removeAttr('required');
                reorderRequestId.val('');
                $('#reorderSupplierInfo').hide();
                supplierGroup.hide();
                supplierId.removeAttr('required');
                reasonGroup.hide();
                reasonInput.removeAttr('required');
                reasonInput.val('');

            // STOCK OUT
            } else if (selected === 'out') {

                stockInSourceGroup.hide();
                stockInSource.val('');
                stockInSource.removeAttr('required');
                reorderRequestGroup.hide();
                reorderRequestId.removeAttr('required');
                reorderRequestId.val('');
                $('#reorderSupplierInfo').hide();
                supplierGroup.hide();
                supplierId.removeAttr('required');
                reasonGroup.show();
                reasonInput.prop('required', true);
                reasonHelp.text('Required! Please specify where/why it was used.');
                reasonInput.attr('placeholder', 'e.g., Used for Project A, Broken in welding shop...');

            // NONE
            } else {

                stockInSourceGroup.hide();
                stockInSource.val('');
                stockInSource.removeAttr('required');
                reorderRequestGroup.hide();
                reorderRequestId.removeAttr('required');
                reorderRequestId.val('');
                $('#reorderSupplierInfo').hide();
                supplierGroup.hide();
                supplierId.removeAttr('required');
                reasonGroup.show();
                reasonInput.prop('required', false);
                
                reasonInput.attr('placeholder', 'Enter reason / reference if needed');
            }
        }
    });

    // STOCK IN SOURCE CHANGE
    $('#stockInSource').change(function() {

        let source = $(this).val();

        let supplierGroup = $('#supplierGroup');
        let supplierId = $('#supplierId');
        let reorderRequestGroup = $('#reorderRequestGroup');
        let reorderRequestId = $('#reorderRequestId');
        let reasonInput = $('#reasonInput');
        let reasonHelp = $('#reasonHelp');

        if (source === 'reorder') {

            supplierGroup.hide();
            supplierId.removeAttr('required');
            reorderRequestGroup.show();
            reorderRequestId.prop('required', true);
            reasonInput.removeAttr('required');
            reasonHelp.text('Optional. The system will automatically record the Reorder Request number if left blank.');
            reasonInput.attr('placeholder', 'Optional delivery note / receiving note');

        } else if (source === 'direct') {

            reorderRequestGroup.hide();
            reorderRequestId.removeAttr('required');
            reorderRequestId.val('');
            $('#reorderSupplierInfo').hide();
            supplierGroup.show();
            supplierId.prop('required', true);
            reasonInput.prop('required', true);
            reasonHelp.text('Required for Direct Stock In. Example: Emergency purchase / Supplier delivery reference.');
            reasonInput.attr('placeholder', 'Example: Emergency purchase / Delivery Ref #123');

        } else {

            supplierGroup.hide();
            supplierId.removeAttr('required');
            reorderRequestGroup.hide();
            reorderRequestId.removeAttr('required');
            $('#reorderSupplierInfo').hide();
            reasonInput.removeAttr('required');
            reasonHelp.text('Select a Stock In source first.');
        }
    });

    // REORDER REQUEST CHANGE
        $('#reorderRequestId').change(function() {

        let selectedOption = $(this).find('option:selected');
        let quantity = selectedOption.data('quantity') || '';
        let supplierName = selectedOption.data('supplier') || '';
        let supplierId = selectedOption.data('supplier-id') || ''; // <-- KUNIN ANG ID
        let reorderSupplierInfo = $('#reorderSupplierInfo');
        let reorderSupplierName = $('#reorderSupplierName');

        if ($(this).val()) {

            reorderSupplierName.text(supplierName);
            reorderSupplierInfo.show();

            if (quantity) {
                $('#normalQuantity').val(quantity);
                $('#normalQuantity').attr('max', quantity);
            }

            // BAGONG DAGDAG: Palitan ang value ng Supplier dropdown
            if (supplierId) {
                $('#supplierId').val(supplierId);
            }

        } else {
            reorderSupplierInfo.hide();
            $('#normalQuantity').removeAttr('max');
        }
    });

    $('#transactionType').trigger('change');

    // =========================================
    // AUTO-SELECT STOCK IN KUNG GALING SA REORDER
    // =========================================
    const urlParams = new URLSearchParams(window.location.search);
    const reorderId = urlParams.get('reorder_id');

    // Kung may reorder_id, ibig sabihin galing sa "Receive" button
    if (reorderId) {
        
        // 1. I-set ang transaction type sa "Stock In" at i-trigger ang change
        $('#transactionType').val('in').trigger('change');
        
        // 2. I-set ang source sa "From Reorder Request" at i-trigger ang change
        $('#stockInSource').val('reorder').trigger('change');
        
        // 3. Piliin ang tamang Reorder Request sa dropdown
        // Kailangan may konting delay para sure na nag-load na yung dropdown
        setTimeout(function() {
            if ($('#reorderRequestId option[value="' + reorderId + '"]').length > 0) {
                
                $('#reorderRequestId').val(reorderId).trigger('change');
                
                // =========================================
                // LOCK DROPDOWNS PERO HINDI DISABLED (PARA MAI-POST)
                // =========================================
                $('#transactionType, #stockInSource, #reorderRequestId').css({
                    'pointer-events': 'none',
                    'background-color': '#e9ecef', // Gray out effect
                    'color': '#6c757d'
                });

                // =========================================
                // SHOW SUPPLIER AND MAKE EDITABLE
                // =========================================
                $('#supplierGroup').show();
                $('#supplierId').prop('disabled', false); // Siguraduhing enabled
                
                // =========================================
                // HIDE REASON FIELD
                // =========================================
                $('#reasonGroup').hide();
                $('#reasonInput').removeAttr('required');

                // Optional: Focus the quantity input for fast encoding
                
            }
        }, 150);
    }

});

</script>

<!-- DINAGDAG: Script para isara ang modal sa main page (reorder_requests.php) kapag success ang save -->
<?php if ($messageType === 'success' && isset($_GET['reorder_id'])): ?>
<script>
    if (window.parent && typeof window.parent.closeReceiveModal === 'function') {
        window.parent.closeReceiveModal();
    }
</script>
<?php endif; ?>

</body>

</html>