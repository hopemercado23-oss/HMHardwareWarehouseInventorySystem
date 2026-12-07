<?php
session_start();
include "config.php";
include "log_helper.php";

if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$qty = isset($_GET['qty']) ? (int)$_GET['qty'] : 0;
$action = isset($_GET['action']) ? $_GET['action'] : 'in';

if ($id <= 0 || $qty <= 0) {
    header("Location: inventory.php");
    exit();
}

// Get material info
$itemQuery = $conn->query("SELECT material_name, quantity, price FROM inventory WHERE id = $id");

if ($itemQuery->num_rows == 0) {
    header("Location: inventory.php");
    exit();
}

$item = $itemQuery->fetch_assoc();

// =========================================
// GET CURRENT / DEFAULT SUPPLIER
// =========================================

$currentSupplierId = null;

$supplierQuery = $conn->query("
    SELECT supplier_id
    FROM inventory_batches
    WHERE inventory_id = $id
      AND supplier_id IS NOT NULL
    ORDER BY batch_date DESC, id DESC
    LIMIT 1
");

if ($supplierQuery && $supplierQuery->num_rows > 0) {
    $supplierRow = $supplierQuery->fetch_assoc();
    $currentSupplierId = (int)$supplierRow['supplier_id'];
}

// Get user info
$user_id = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
$username = isset($_SESSION['user']) ? $_SESSION['user'] : 'Unknown';

$success = false;
$message = '';
$messageType = '';

if ($action == 'in') {

    // STOCK IN
    $newQuantity = $item['quantity'] + $qty;

    $conn->query("
        UPDATE inventory
        SET
            quantity = $newQuantity,
            total_received = total_received + $qty
        WHERE id = $id
    ");

    // Insert batch WITH CURRENT SUPPLIER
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
        $qty,
        $qty,
        $item['price'],
        $currentSupplierId
    );

    $batchStmt->execute();
    $batchStmt->close();

    // Insert transaction
    $stmt = $conn->prepare("INSERT INTO inventory_transactions 
        (inventory_id, material_name, transaction_type, quantity, reason, user_id, username) 
        VALUES (?, ?, 'IN', ?, 'Quick Add', ?, ?)");

    $stmt->bind_param(
        "isiis",
        $id,
        $item['material_name'],
        $qty,
        $user_id,
        $username
    );

    if ($stmt->execute()) {

        // ADD ACTIVITY LOG
        logActivity(
            $conn,
            'Stock In',
            $item['material_name'],
            "Added $qty item(s). Reason: Quick Add"
        );

        $success = true;
        $message = "Successfully added " . $qty . " stock(s) to " . $item['material_name'];
        $messageType = 'success';
    }

    $stmt->close();

} else {

    // STOCK OUT (quick remove)

    if ($qty > $item['quantity']) {

        $message = "Insufficient stock! Only " . $item['quantity'] . " available.";
        $messageType = 'error';

    } else {

        $newQuantity = $item['quantity'] - $qty;

        $conn->query("
            UPDATE inventory
            SET quantity = $newQuantity
            WHERE id = $id
        ");

        // Update batches (FIFO)
        $remainingQty = $qty;

        $batchQuery = $conn->query("
            SELECT id, remaining_quantity
            FROM inventory_batches
            WHERE inventory_id = $id
              AND remaining_quantity > 0
            ORDER BY batch_date ASC
        ");

        while ($remainingQty > 0 && $batch = $batchQuery->fetch_assoc()) {

            $takeQty = min(
                $remainingQty,
                $batch['remaining_quantity']
            );

            $newRemaining =
                $batch['remaining_quantity'] - $takeQty;

            $conn->query("
                UPDATE inventory_batches
                SET remaining_quantity = $newRemaining
                WHERE id = {$batch['id']}
            ");

            $remainingQty -= $takeQty;
        }

        // Insert transaction
        $stmt = $conn->prepare("INSERT INTO inventory_transactions 
            (inventory_id, material_name, transaction_type, quantity, reason, user_id, username) 
            VALUES (?, ?, 'OUT', ?, 'Quick Remove', ?, ?)");

        $stmt->bind_param(
            "isiis",
            $id,
            $item['material_name'],
            $qty,
            $user_id,
            $username
        );

        if ($stmt->execute()) {

            // ADD ACTIVITY LOG
            logActivity(
                $conn,
                'Stock Out',
                $item['material_name'],
                "Removed $qty item(s). Reason: Quick Remove"
            );

            $success = true;
            $message = "Successfully removed " . $qty . " stock(s) from " . $item['material_name'];
            $messageType = 'success';
        }

        $stmt->close();
    }
}

// REDIRECT WITH SWEETALERT
?>
<!DOCTYPE html>
<html>
<head>

    <title>Processing...</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <script
        src="https://cdn.jsdelivr.net/npm/sweetalert2@11"
    ></script>

</head>

<body>

<script>

<?php if ($success): ?>

    Swal.fire({

        icon: 'success',

        title: 'Success!',

        text: '<?= addslashes($message) ?>',

        timer: 2000,

        showConfirmButton: true,

        confirmButtonText: 'OK'

    }).then(function() {

        window.location.href = 'inventory.php';

    });

<?php else: ?>

    Swal.fire({

        icon: 'error',

        title: 'Error!',

        text: '<?= addslashes($message) ?>',

        confirmButtonText: 'OK'

    }).then(function() {

        window.location.href = 'inventory.php';

    });

<?php endif; ?>

</script>

</body>
</html>