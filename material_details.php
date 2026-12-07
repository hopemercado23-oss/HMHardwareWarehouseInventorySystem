<?php
session_start();
include "config.php";

if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

/* =========================================
   GET MATERIAL ID
========================================= */

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    header("Location: inventory.php");
    exit();
}


/* =========================================
   USER INFO
========================================= */

$userRole = $_SESSION['role'] ?? 'staff';
$userName = $_SESSION['user'] ?? 'User';


/* =========================================
   MATERIAL INFORMATION
========================================= */

$materialStmt = $conn->prepare("
    SELECT
        i.*,
        c.category_name
    FROM inventory i
    LEFT JOIN categories c
        ON i.category_id = c.id
    WHERE i.id = ?
    LIMIT 1
");

$materialStmt->bind_param("i", $id);
$materialStmt->execute();

$materialResult = $materialStmt->get_result();

if ($materialResult->num_rows === 0) {
    header("Location: inventory.php");
    exit();
}

$material = $materialResult->fetch_assoc();


/* =========================================
   SUPPLIER HISTORY
========================================= */

$historyStmt = $conn->prepare("
    SELECT
        ib.id,
        ib.quantity,
        ib.remaining_quantity,
        ib.price,
        ib.batch_date,
        s.supplier_name
    FROM inventory_batches ib
    LEFT JOIN suppliers s
        ON ib.supplier_id = s.id
    WHERE ib.inventory_id = ?
    ORDER BY ib.batch_date DESC, ib.id DESC
");

$historyStmt->bind_param("i", $id);
$historyStmt->execute();

$historyResult = $historyStmt->get_result();


/* =========================================
   SUPPLIER SUMMARY
========================================= */

$supplierStmt = $conn->prepare("
    SELECT
        COUNT(DISTINCT supplier_id) AS supplier_count
    FROM inventory_batches
    WHERE inventory_id = ?
      AND supplier_id IS NOT NULL
");

$supplierStmt->bind_param("i", $id);
$supplierStmt->execute();

$supplierSummary = $supplierStmt->get_result()->fetch_assoc();

$supplierCount = (int)($supplierSummary['supplier_count'] ?? 0);


/* =========================================
   TOTAL RECEIVED
========================================= */

$receivedStmt = $conn->prepare("
    SELECT
        COALESCE(SUM(quantity), 0) AS total_received
    FROM inventory_batches
    WHERE inventory_id = ?
");

$receivedStmt->bind_param("i", $id);
$receivedStmt->execute();

$receivedSummary = $receivedStmt->get_result()->fetch_assoc();

$totalReceived = (int)($receivedSummary['total_received'] ?? 0);


/* =========================================
   CURRENT REMAINING STOCK
========================================= */

$remainingStmt = $conn->prepare("
    SELECT
        COALESCE(SUM(remaining_quantity), 0) AS total_remaining
    FROM inventory_batches
    WHERE inventory_id = ?
");

$remainingStmt->bind_param("i", $id);
$remainingStmt->execute();

$remainingSummary = $remainingStmt->get_result()->fetch_assoc();

$totalRemaining = (int)($remainingSummary['total_remaining'] ?? 0);

?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Material Details</title>

    <!-- BOOTSTRAP -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <!-- INTER FONT -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
          rel="stylesheet">

    <!-- BOOTSTRAP ICONS -->
    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- SYSTEM CSS -->
    <link rel="stylesheet"
          href="style.css?v=<?= time() ?>">

</head>


<body>


<!-- =========================================
     SIDEBAR
========================================= -->

<aside class="sidebar">

    <div class="brand">

        <div class="brand-icon">
            <i class="bi bi-tools"></i>
        </div>

        <div class="brand-title">
            HM HARDWARE WAREHOUSE
        </div>

        <div class="brand-subtitle">
            INVENTORY SYSTEM
        </div>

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
            <a href="add.php">
                <i class="bi bi-plus-circle-fill"></i>
                <span>Add Material</span>
            </a>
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



<!-- =========================================
     MAIN
========================================= -->

<main class="main">


    <!-- TOP HEADER -->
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



    <!-- =========================================
         CONTENT
    ========================================= -->

    <section class="content">


        <!-- PAGE HEADER -->
        <div class="card-box">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

                <div>

                    <h2 class="page-title">
                        <i class="bi bi-box-seam"></i>
                        Material Details
                    </h2>

                    <p class="page-subtitle">
                        View material information and supplier history
                    </p>

                </div>

                <div>

                    <a href="inventory.php" class="back-btn">
                        <i class="bi bi-arrow-left"></i>
                        Back to Inventory
                    </a>

                </div>

            </div>

        </div>



        <!-- =========================================
             MATERIAL INFORMATION
        ========================================= -->

        <!-- =========================================
     MATERIAL INFORMATION
========================================= -->

<div class="card-box">

    <div class="row g-3">

        <!-- MATERIAL NAME -->
        <div class="col-md-6">
            <div class="batch-info" style="margin-bottom:0;">
                <div class="stat-label">Material Name</div>
                <div class="stat-value">
                    <?= htmlspecialchars($material['material_name']) ?>
                </div>
            </div>
        </div>

        <!-- CATEGORY -->
        <div class="col-md-6">
            <div class="batch-info" style="margin-bottom:0;">
                <div class="stat-label">Category</div>
                <div class="stat-value">
                    <?= htmlspecialchars(
                        $material['category_name']
                        ?? $material['category']
                        ?? 'N/A'
                    ) ?>
                </div>
            </div>
        </div>

        <!-- CURRENT QUANTITY -->
        <div class="col-md-4">
            <div class="batch-info" style="margin-bottom:0;">
                <div class="stat-label">Current Quantity</div>
                <div class="stat-value green">
                    <?= number_format($material['quantity']) ?>
                </div>
            </div>
        </div>

        <!-- CURRENT PRICE -->
        <div class="col-md-4">
            <div class="batch-info" style="margin-bottom:0;">
                <div class="stat-label">Current Price</div>
                <div class="stat-value">
                    ₱<?= number_format($material['price'], 2) ?>
                </div>
            </div>
        </div>

        <!-- NUMBER OF SUPPLIERS -->
        <div class="col-md-4">
            <div class="batch-info" style="margin-bottom:0;">
                <div class="stat-label">Number of Suppliers</div>
                <div class="stat-value">
                    <?= $supplierCount ?>
                </div>
            </div>
        </div>

    </div>

</div>



        <!-- =========================================
             SUPPLIER HISTORY
        ========================================= -->

        <div class="card-box">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">

                <div>

                    <h3 class="material-section-title">

                        <i class="bi bi-clock-history"></i>
                        Supplier History

                    </h3>

                    <p class="material-section-subtitle">
                        Complete incoming batch history for this material
                    </p>

                </div>

                <div class="material-total-received">

                    Total Received:

                    <strong>
                        <?= number_format($totalReceived) ?>
                    </strong>

                </div>

            </div>


            <div class="table-responsive">

                <table class="table-modern">

                    <thead>

                        <tr>

                            <th>Date</th>
                            <th>Supplier</th>
                            <th>Qty Received</th>
                            <th>Price</th>
                            <th>Remaining</th>

                        </tr>

                    </thead>


                    <tbody>


                    <?php if ($historyResult && $historyResult->num_rows > 0): ?>


                        <?php while ($history = $historyResult->fetch_assoc()): ?>


                            <tr>

                                <!-- DATE -->
                                <td>
                                    <?= date(
                                        'M d, Y h:i A',
                                        strtotime($history['batch_date'])
                                    ) ?>
                                </td>



                                <!-- SUPPLIER -->
                                <td>

                                    <?php if (!empty($history['supplier_name'])): ?>

                                        <strong>
                                            <?= htmlspecialchars($history['supplier_name']) ?>
                                        </strong>

                                    <?php else: ?>

                                        <span class="text-muted">
                                            No Supplier
                                        </span>

                                    <?php endif; ?>

                                </td>



                                <!-- QUANTITY -->
                                <td>
                                    <?= number_format($history['quantity']) ?>
                                </td>



                                <!-- PRICE -->
                                <td>
                                    ₱<?= number_format($history['price'], 2) ?>
                                </td>



                                <!-- REMAINING -->
                                <td>

                                    <?php if ($history['remaining_quantity'] > 0): ?>

                                        <span class="badge-modern badge-instock">
                                            <?= number_format($history['remaining_quantity']) ?>
                                        </span>

                                    <?php else: ?>

                                        <span class="badge-modern badge-outofstock">
                                            0
                                        </span>

                                    <?php endif; ?>

                                </td>

                            </tr>


                        <?php endwhile; ?>


                    <?php else: ?>


                        <tr>

                            <td colspan="5" class="text-center text-muted"
                                style="padding:40px 0;">

                                <i class="bi bi-inbox"
                                   style="font-size:32px;display:block;margin-bottom:10px;color:#d5dbe5;"></i>

                                No supplier history found.

                            </td>

                        </tr>


                    <?php endif; ?>


                    </tbody>

                </table>

            </div>

        </div>



        <!-- =========================================
             FOOTER
        ========================================= -->

        <footer class="footer">
            © 2026 HM Hardware Warehouse Inventory System. All rights reserved.
        </footer>


    </section>

</main>


</body>

</html>