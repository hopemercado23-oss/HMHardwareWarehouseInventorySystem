<?php
session_start();
include "config.php";
include "log_helper.php";

if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'] ?? 0;
$username = $_SESSION['user'] ?? 'Unknown';
$userRole = $_SESSION['role'] ?? 'staff';

if ($userRole !== 'staff' && $userRole !== 'admin') {
    die("Access denied.");
}

$inventoryId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($inventoryId <= 0) {
    header("Location: inventory.php");
    exit();
}

$itemStmt = $conn->prepare("
    SELECT
        i.id,
        i.material_name,
        i.category,
        i.category_id,
        i.quantity,
        i.price,
        c.category_name
    FROM inventory i
    LEFT JOIN categories c
        ON c.id = i.category_id
    WHERE i.id = ?
    LIMIT 1
");

$itemStmt->bind_param("i", $inventoryId);
$itemStmt->execute();

$itemResult = $itemStmt->get_result();

if ($itemResult->num_rows === 0) {
    header("Location: inventory.php");
    exit();
}

$item = $itemResult->fetch_assoc();
$itemStmt->close();

$supplierQuery = $conn->query("
    SELECT id, supplier_name
    FROM suppliers
    ORDER BY supplier_name ASC
");

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $supplierId = (int)($_POST['supplier_id'] ?? 0);
    $requestedQuantity = (int)($_POST['requested_quantity'] ?? 0);
    $reason = trim($_POST['reason'] ?? '');

    if ($supplierId <= 0) {
        $message = "Please select a supplier.";
        $messageType = "danger";
    } elseif ($requestedQuantity <= 0) {
        $message = "Please enter a valid requested quantity.";
        $messageType = "danger";
    } elseif ($reason === '') {
        $message = "Please provide a reason for the reorder request.";
        $messageType = "danger";
    } else {

        $checkStmt = $conn->prepare("
            SELECT id
            FROM reorder_requests
            WHERE inventory_id = ?
              AND status IN (
                  'Pending Approval',
                  'Approved',
                  'Supplier Confirmation',
                  'Supplier Confirmed',
                  'For Delivery'
              )
            LIMIT 1
        ");

        $checkStmt->bind_param("i", $inventoryId);
        $checkStmt->execute();

        $checkResult = $checkStmt->get_result();

        if ($checkResult->num_rows > 0) {

            $existingRequest = $checkResult->fetch_assoc();
            $message = "This material already has an active reorder request (#" . $existingRequest['id'] . ").";
            $messageType = "warning";

        } else {

            $insertStmt = $conn->prepare("
                INSERT INTO reorder_requests
                (inventory_id, material_name, supplier_id, current_stock, requested_quantity, reason, requested_by, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'Pending Approval')
            ");

            $insertStmt->bind_param(
                "isiiisi",
                $inventoryId,
                $item['material_name'],
                $supplierId,
                $item['quantity'],
                $requestedQuantity,
                $reason,
                $user_id
            );

            if ($insertStmt->execute()) {

                $requestId = $insertStmt->insert_id;

                $supplierName = 'Unknown Supplier';
                $supplierNameStmt = $conn->prepare("SELECT supplier_name FROM suppliers WHERE id = ? LIMIT 1");
                $supplierNameStmt->bind_param("i", $supplierId);
                $supplierNameStmt->execute();
                $supplierNameResult = $supplierNameStmt->get_result();
                if ($supplierNameResult->num_rows > 0) {
                    $supplierName = $supplierNameResult->fetch_assoc()['supplier_name'];
                }
                $supplierNameStmt->close();

                logActivity(
                    $conn,
                    'Reorder Request',
                    $item['material_name'],
                    "Qty: $requestedQuantity | Stock: {$item['quantity']} | Supplier: $supplierName | Reason: $reason"
                );

                $message = "Reorder request submitted successfully. Waiting for Admin approval.";
                $messageType = "success";

            } else {
                $message = "Failed to submit reorder request: " . $insertStmt->error;
                $messageType = "danger";
            }

            $insertStmt->close();
        }

        $checkStmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reorder Request</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="style.css?v=<?= time() ?>">
</head>
<body>

<aside class="sidebar">
    <div class="brand">
        <div class="brand-icon"><i class="bi bi-tools"></i></div>
        <div class="brand-title">HM HARDWARE WAREHOUSE</div>
        <div class="brand-subtitle">INVENTORY SYSTEM</div>
    </div>

    <div class="sidebar-menu">
        <a href="dashboard.php"><i class="bi bi-house-fill"></i><span>Dashboard</span></a>
        <a href="inventory.php" class="active"><i class="bi bi-box-fill"></i><span>Inventory</span></a>
        <a href="reorder_requests.php"><i class="bi bi-arrow-repeat"></i><span>Reorder Requests</span></a>
        <a href="supplier.php"><i class="bi bi-truck"></i><span>Supplier Management</span></a>
        <a href="reports.php"><i class="bi bi-bar-chart-fill"></i><span>Reports</span></a>
        <?php if ($userRole == 'admin'): ?>
            <a href="logs.php"><i class="bi bi-clock-history"></i><span>Logs</span></a>
            <a href="add_staff.php"><i class="bi bi-people-fill"></i><span>Users</span></a>
        <?php endif; ?>
    </div>

    <div class="sidebar-bottom">
        <a href="logout.php" class="logout-link"><i class="bi bi-box-arrow-right"></i><span>Logout</span></a>
    </div>
</aside>

<main class="main">
    <header class="top-header">
        <div class="system-name">HM Hardware Warehouse Inventory System</div>
        <div class="header-right">
            <div class="profile">
                <div class="profile-icon"><i class="bi bi-person-fill"></i></div>
                <div>
                    <div class="profile-name"><?= htmlspecialchars(ucfirst($username)) ?></div>
                    <div class="profile-role"><?= htmlspecialchars(ucfirst($userRole)) ?></div>
                </div>
                <i class="bi bi-chevron-down"></i>
            </div>
        </div>
    </header>

    <section class="content">
        <div class="card-box" style="max-width:900px;margin:0 auto;">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div class="d-flex align-items-center gap-3">
                    <i class="bi bi-arrow-repeat" style="font-size:36px;color:#1478ff;"></i>
                    <div>
                        <h2 class="page-title" style="margin:0;">Reorder Request</h2>
                        <p class="page-subtitle" style="margin:0;">Submit a request for Admin approval</p>
                    </div>
                </div>
                <div>
                    <a href="inventory.php" class="back-btn"><i class="bi bi-arrow-left"></i> Back to Inventory</a>
                </div>
            </div>
        </div>

        <?php if ($message !== ''): ?>
            <div class="alert alert-<?= htmlspecialchars($messageType) ?> alert-dismissible fade show" style="max-width:900px;margin:0 auto 20px auto;" role="alert">
                <?= htmlspecialchars($message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="card-box" style="max-width:900px;margin:0 auto;">
            <h5 style="font-weight:700;color:#1a2332;margin-bottom:20px;">
                <i class="bi bi-info-circle-fill" style="color:#1478ff;margin-right:8px;"></i>
                Request Details
            </h5>

            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <div class="batch-info" style="margin-bottom:0;">
                        <div class="stat-label">Material</div>
                        <div class="stat-value"><?= htmlspecialchars($item['material_name']) ?></div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="batch-info" style="margin-bottom:0;">
                        <div class="stat-label">Current Stock</div>
                        <div class="stat-value green"><?= (int)$item['quantity'] ?></div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="batch-info" style="margin-bottom:0;">
                        <div class="stat-label">Category</div>
                        <div class="stat-value"><?= htmlspecialchars($item['category_name'] ?? $item['category'] ?? 'N/A') ?></div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="batch-info" style="margin-bottom:0;">
                        <div class="stat-label">Requested By</div>
                        <div class="stat-value"><?= htmlspecialchars($username) ?></div>
                    </div>
                </div>
            </div>

            <div class="divider"></div>

            <form method="POST">
                <div class="mb-3">
                    <label class="form-label">Supplier <span style="color:#ef4058;">*</span></label>
                    <select name="supplier_id" class="form-select" required>
                        <option value=""> Select Supplier </option>
                        <?php while ($supplier = $supplierQuery->fetch_assoc()): ?>
                            <option value="<?= (int)$supplier['id'] ?>" <?= (isset($_POST['supplier_id']) && (int)$_POST['supplier_id'] === (int)$supplier['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($supplier['supplier_name']) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label">Requested Quantity <span style="color:#ef4058;">*</span></label>
                    <input type="number" name="requested_quantity" class="form-control" min="1" value="<?= htmlspecialchars($_POST['requested_quantity'] ?? '') ?>" placeholder="Enter quantity" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Reason <span style="color:#ef4058;">*</span></label>
                    <textarea name="reason" class="form-control" rows="3" placeholder="Example: Low stock / Restocking requirement" required><?= htmlspecialchars($_POST['reason'] ?? '') ?></textarea>
                </div>

                <div class="divider"></div>

                <!-- DINAGDAG ANG ICON AT FLEX ALIGNMENT DITO -->
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary" style="border-radius:10px;padding:10px 22px;font-weight:600;">
                        <i class="bi bi-send"></i> Submit Reorder Request
                    </button>
                    <a href="inventory.php" class="btn btn-secondary" style="border-radius:10px;padding:10px 22px;font-weight:600; display: inline-flex; align-items: center; gap: 6px;">
                        <i class="bi bi-x-circle"></i> Cancel
                    </a>
                </div>
            </form>
        </div>

        <footer class="footer">© 2026 HM Hardware Warehouse Inventory System. All rights reserved.</footer>
    </section>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>