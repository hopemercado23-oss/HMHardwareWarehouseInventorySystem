<?php

session_start();
include "config.php";
include "notification_helper.php"; // IDINAGDAG PARA SA NOTIFICATION BELL
include 'api_currency.php';
if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

$userRole = $_SESSION['role'] ?? 'staff';
$userName = $_SESSION['user'] ?? 'User';
$userId = $_SESSION['user_id'] ?? 0; // IDINAGDAG PARA SA NOTIFICATION BELL


// =====================================
// REPORT SUMMARY
// =====================================

$stockInResult = $conn->query("
    SELECT COALESCE(SUM(quantity), 0) AS total
    FROM inventory_transactions
    WHERE transaction_type = 'IN'
");
$totalStockIn = $stockInResult->fetch_assoc()['total'];


$stockOutResult = $conn->query("
    SELECT COALESCE(SUM(quantity), 0) AS total
    FROM inventory_transactions
    WHERE transaction_type = 'OUT'
");
$totalStockOut = $stockOutResult->fetch_assoc()['total'];


$defectsResult = $conn->query("
    SELECT COALESCE(SUM(quantity), 0) AS total
    FROM inventory_transactions
    WHERE transaction_type = 'DEFECTIVE'
");
$totalDefects = $defectsResult->fetch_assoc()['total'];


$transactionCountResult = $conn->query("
    SELECT COUNT(*) AS total
    FROM inventory_transactions
");
$totalTransactions = $transactionCountResult->fetch_assoc()['total'];


$currentStockResult = $conn->query("
    SELECT COALESCE(SUM(quantity), 0) AS total
    FROM inventory
");
$currentStock = $currentStockResult->fetch_assoc()['total'];


// =====================================
// STOCK MOVEMENT HISTORY
// =====================================

$historyResult = $conn->query("
    SELECT
        material_name,
        transaction_type,
        quantity,
        reason,
        transaction_date
    FROM inventory_transactions
    WHERE transaction_type IN ('IN', 'OUT', 'DEFECTIVE')
    ORDER BY transaction_date DESC, id DESC
");


// =====================================
// STOCK IN SUMMARY (BAGONG DAGDAG)
// =====================================

$stockInSummaryResult = $conn->query("
    SELECT
        material_name,
        SUM(quantity) AS total_in,
        MAX(transaction_date) AS last_in_date
    FROM inventory_transactions
    WHERE transaction_type = 'IN'
    GROUP BY material_name
    ORDER BY total_in DESC
");


// =====================================
// STOCK OUT SUMMARY (MATERIAL USAGE)
// =====================================

$usageResult = $conn->query("
    SELECT
        material_name,
        SUM(quantity) AS total_used,
        MAX(transaction_date) AS last_usage_date
    FROM inventory_transactions
    WHERE transaction_type = 'OUT'
    GROUP BY material_name
    ORDER BY total_used DESC
");


// =====================================
// DEFECTIVE ITEMS
// =====================================

$defectiveItemsResult = $conn->query("
    SELECT
        material_name,
        SUM(quantity) AS total_defect,
        MAX(transaction_date) AS last_defect_date
    FROM inventory_transactions
    WHERE transaction_type = 'DEFECTIVE'
    GROUP BY material_name
    ORDER BY total_defect DESC
");

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Inventory Reports</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
        rel="stylesheet"
    >

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    >

    <link rel="stylesheet" href="style.css?v=<?= time() ?>">

</head>

<body>

<!-- SIDEBAR -->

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


        <a href="inventory.php">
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


        <a href="reports.php" class="active">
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


<!-- MAIN CONTENT -->

<main class="main">


    <header class="top-header">

        <div class="system-name">
            HM Hardware Warehouse Inventory System
        </div>


        <div class="header-right">

            <!-- BAGONG DAGDAG: NOTIFICATION BELL -->
            <?= renderNotificationBell($conn, $userRole, $userId) ?>

            <div class="profile">

                <div class="profile-icon">
                    <i class="bi bi-person-fill"></i>
                </div>

                <div>

                    <div class="profile-name">
                        <?= ucfirst($userName) ?>
                    </div>

                    <div class="profile-role">
                        <?= ucfirst($userRole) ?>
                    </div>

                </div>

                <i class="bi bi-chevron-down"></i>

            </div>

        </div>

    </header>


    <section class="content">


        <!-- PAGE HEADER -->

        <div class="card-box">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

                <div>

                    <h2 class="page-title">
                        <i class="bi bi-bar-chart-fill"></i>
                        Inventory Reports
                    </h2>

                    <p class="page-subtitle">
                        Stock movements and inventory summary overview
                    </p>

                </div>


                <a href="dashboard.php" class="back-btn">
                    <i class="bi bi-arrow-left"></i>
                    Back to Dashboard
                </a>

            </div>

        </div>


        <!-- SUMMARY CARDS -->

        <div class="row g-4 mb-4">


            <div class="col-md-2 col-sm-4">

                <div class="summary-card blue">

                    <div class="summary-icon">📥</div>

                    <div class="summary-title">
                        Total Stock In
                    </div>

                    <div class="summary-number blue">
                        <?= $totalStockIn ?>
                    </div>

                    <div class="summary-label">
                        Received
                    </div>

                </div>

            </div>


            <div class="col-md-2 col-sm-4">

                <div class="summary-card red">

                    <div class="summary-icon">📤</div>

                    <div class="summary-title">
                        Total Stock Out
                    </div>

                    <div class="summary-number red">
                        <?= $totalStockOut ?>
                    </div>

                    <div class="summary-label">
                        Used / Removed
                    </div>

                </div>

            </div>


            <div class="col-md-2 col-sm-4">

                <div class="summary-card yellow">

                    <div class="summary-icon">⚠️</div>

                    <div class="summary-title">
                        Total Defects
                    </div>

                    <div class="summary-number yellow">
                        <?= $totalDefects ?>
                    </div>

                    <div class="summary-label">
                        Defective items
                    </div>

                </div>

            </div>


            <div class="col-md-2 col-sm-4">

                <div class="summary-card purple">

                    <div class="summary-icon">🔄</div>

                    <div class="summary-title">
                        Transactions
                    </div>

                    <div class="summary-number purple">
                        <?= $totalTransactions ?>
                    </div>

                    <div class="summary-label">
                        Total movements
                    </div>

                </div>

            </div>


            <div class="col-md-2 col-sm-4">

                <div class="summary-card green">

                    <div class="summary-icon">📦</div>

                    <div class="summary-title">
                        Current Stock
                    </div>

                    <div class="summary-number green">
                        <?= $currentStock ?>
                    </div>

                    <div class="summary-label">
                        Available items
                    </div>

                </div>

            </div>


            <div class="col-md-2 col-sm-4">

                <div class="summary-card teal">

                    <div class="summary-icon">📋</div>

                    <div class="summary-title">
                        Inventory
                    </div>

                    <div class="summary-number teal report-status-number">

                        <?= ($currentStock > 0)
                            ? '✅ Available'
                            : '⚠️ Empty'
                        ?>

                    </div>

                    <div class="summary-label">
                        Overall status
                    </div>

                </div>

            </div>

        </div>


        <!-- 💱 BAGONG DAGDAG: CURRENCY EXCHANGE API WIDGET (USD & CNY) -->
        <div class="card-box mb-4">
            <div class="d-flex align-items-center mb-3">
                <h4 class="mb-0 report-section-title">
                    💱 Real-Time Currency Exchange
                </h4>
                <span class="badge bg-success ms-2" style="font-size: 11px;">API Active</span>
            </div>
            
            <div style="background: #f8f9fa; border-radius: 8px; padding: 15px; border-left: 4px solid #28a745;">
                <?php
                // Kinukuha ang exchange rate ng USD at CNY
                $usdRate = getExchangeRate('USD', 'PHP');
                $cnyRate = getExchangeRate('CNY', 'PHP');
                
                if ($usdRate !== null):
                ?>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                        <!-- USD -->
                        <div>
                            <div style="font-size: 13px; color: #666;">🇺🇸 US Dollar to Peso</div>
                            <div style="font-size: 20px; font-weight: bold; color: #198754;">
                                1 USD = ₱<?= number_format($usdRate, 2) ?>
                            </div>
                        </div>
                        
                        <!-- CNY -->
                        <div>
                            <div style="font-size: 13px; color: #666;">🇨🇳 Chinese Yuan to Peso</div>
                            <div style="font-size: 20px; font-weight: bold; color: #dc3545;">
                                1 CNY = ₱<?= number_format($cnyRate, 2) ?>
                            </div>
                        </div>

                        <!-- Info -->
                        <div style="text-align: right; color: #888; font-size: 12px;" class="w-100 mt-2">
                            <i class="bi bi-arrow-repeat"></i> Real-time data | Powered by exchangerate-api.com
                        </div>
                    </div>
                <?php else: ?>
                    <div class="text-danger" style="font-size: 14px;">
                        <i class="bi bi-exclamation-triangle"></i> 
                        Currency API temporarily unavailable. Please try again later.
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <!-- END CURRENCY WIDGET -->


        <!-- STOCK MOVEMENT HISTORY -->

        <div class="card-box">

            <h4 class="mb-3 report-section-title">
                <i class="bi bi-clock-history"></i>
                Stock Movement History
            </h4>


            <div class="table-responsive">

                <table class="table-modern">

                    <thead>

                        <tr>
                            <th>Material</th>
                            <th>Action</th>
                            <th>Quantity</th>
                            <th>Reason</th>
                            <th>Date</th>
                        </tr>

                    </thead>


                    <tbody>

                        <?php if ($historyResult->num_rows > 0): ?>

                            <?php while ($row = $historyResult->fetch_assoc()): ?>

                                <tr>

                                    <td>
                                        <strong>
                                            <?= htmlspecialchars($row['material_name']) ?>
                                        </strong>
                                    </td>


                                    <td>

                                        <?php if ($row['transaction_type'] == 'IN'): ?>

                                            <span class="report-action-badge report-action-stockin">
                                                <i class="bi bi-arrow-down-circle"></i>
                                                Stock In
                                            </span>

                                        <?php elseif ($row['transaction_type'] == 'DEFECTIVE'): ?>

                                            <span class="report-action-badge report-action-defect">
                                                <i class="bi bi-exclamation-triangle"></i>
                                                Defect
                                            </span>

                                        <?php else: ?>

                                            <span class="report-action-badge report-action-stockout">
                                                <i class="bi bi-arrow-up-circle"></i>
                                                Stock Out
                                            </span>

                                        <?php endif; ?>

                                    </td>


                                    <td>
                                        <?= $row['quantity'] ?>
                                    </td>


                                    <td>
                                        <?= htmlspecialchars($row['reason'] ?: 'N/A') ?>
                                    </td>


                                    <td class="report-date">

                                        <?= date(
                                            'M d, Y h:i A',
                                            strtotime($row['transaction_date'])
                                        ) ?>

                                    </td>

                                </tr>

                            <?php endwhile; ?>


                        <?php else: ?>

                            <tr>

                                <td colspan="5" class="text-center text-muted report-empty report-empty-large">

                                    <i class="bi bi-inbox report-empty-icon report-empty-large-icon"></i>

                                    No stock transactions recorded yet.

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>


        <!-- =========================================
             1. STOCK IN SUMMARY
        ========================================= -->
        <div class="card-box">
            <h4 class="mb-3 report-section-title">
                📥 Stock In Summary
            </h4>

            <p class="text-muted report-description">
                Total quantity of items received into the warehouse.
            </p>

            <div class="table-responsive">
                <table class="table-modern">
                    <thead>
                        <tr>
                            <th>Material</th>
                            <th>Total Received</th>
                            <th>Last Received Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($stockInSummaryResult->num_rows > 0): ?>
                            <?php while ($row = $stockInSummaryResult->fetch_assoc()): ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($row['material_name']) ?></strong>
                                    </td>
                                    <td class="text-success fw-bold">
                                        <?= $row['total_in'] ?>
                                    </td>
                                    <td class="report-date">
                                        <?= date('M d, Y', strtotime($row['last_in_date'])) ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="3" class="text-center text-muted report-empty">
                                    <i class="bi bi-inbox report-empty-icon"></i>
                                    No stock in records found.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>


        <!-- =========================================
             2. STOCK OUT SUMMARY
        ========================================= -->
        <div class="card-box">

            <h4 class="mb-3 report-section-title">
                🔧 Stock Out Summary
            </h4>


            <p class="text-muted report-description">
                Total quantity of items dispatched/removed from the warehouse.
            </p>


            <div class="table-responsive">

                <table class="table-modern">

                    <thead>

                        <tr>
                            <th>Material</th>
                            <th>Total Used / Removed</th>
                            <th>Last Usage Date</th>
                        </tr>

                    </thead>


                    <tbody>

                        <?php if ($usageResult->num_rows > 0): ?>

                            <?php while ($row = $usageResult->fetch_assoc()): ?>

                                <tr>

                                    <td>
                                        <strong>
                                            <?= htmlspecialchars($row['material_name']) ?>
                                        </strong>
                                    </td>


                                    <td class="fw-bold">
                                        <?= $row['total_used'] ?>
                                    </td>


                                    <td class="report-date">

                                        <?= date(
                                            'M d, Y',
                                            strtotime($row['last_usage_date'])
                                        ) ?>

                                    </td>

                                </tr>

                            <?php endwhile; ?>


                        <?php else: ?>

                            <tr>

                                <td colspan="3" class="text-center text-muted report-empty">

                                    <i class="bi bi-inbox report-empty-icon"></i>

                                    No material usage recorded yet.

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>


        <!-- =========================================
             3. DEFECTIVE ITEMS
        ========================================= -->
        <div class="card-box">

            <h4 class="mb-3 report-section-title">
                🚫 Defective Items
            </h4>


            <p class="text-muted report-description">
                Materials that have been marked as defective (removed from usable stock).
            </p>


            <div class="table-responsive">

                <table class="table-modern">

                    <thead>

                        <tr>
                            <th>Material</th>
                            <th>Total Defect Quantity</th>
                            <th>Last Defect Date</th>
                        </tr>

                    </thead>


                    <tbody>

                        <?php if ($defectiveItemsResult->num_rows > 0): ?>

                            <?php while ($row = $defectiveItemsResult->fetch_assoc()): ?>

                                <tr>

                                    <td>
                                        <strong>
                                            <?= htmlspecialchars($row['material_name']) ?>
                                        </strong>
                                    </td>


                                    <td class="text-danger fw-bold">
                                        <?= $row['total_defect'] ?>
                                    </td>


                                    <td class="report-date">

                                        <?= date(
                                            'M d, Y',
                                            strtotime($row['last_defect_date'])
                                        ) ?>

                                    </td>

                                </tr>

                            <?php endwhile; ?>


                        <?php else: ?>

                            <tr>

                                <td colspan="3" class="text-center text-muted report-empty">

                                    <i class="bi bi-check-circle report-empty-icon report-success-icon"></i>

                                    No defective items recorded.

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>


        <!-- FOOTER -->

        <footer class="footer">
            © 2026 HM Hardware Warehouse Inventory System.
            All rights reserved.
        </footer>


    </section>

</main>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<!-- =========================================
     NOTIFICATION BELL SCRIPT (BAGONG DAGDAG)
========================================= -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    // 1. Pagbukas at Pagsara ng Dropdown
    const bell = document.getElementById('notificationBell');
    const notifDropdown = document.getElementById('notificationDropdown');

    if (bell && notifDropdown) {
        bell.addEventListener('click', function(e) {
            e.stopPropagation();
            notifDropdown.classList.toggle('show');
        });
    }

    document.addEventListener('click', function(e) {
        if (bell && notifDropdown &&
            !notifDropdown.contains(e.target) &&
            !bell.contains(e.target)) {
            notifDropdown.classList.remove('show');
        }
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            if (notifDropdown) notifDropdown.classList.remove('show');
        }
    });

    // 2. Pag-click sa Notification (Para mawala ang red dot at ma-mark as read)
    const notificationItems = document.querySelectorAll('.notification-item');
    notificationItems.forEach(function(item) {
        item.addEventListener('click', function() {
            const key = item.getAttribute('data-key');
            const count = item.getAttribute('data-count');

            // Instant na pagtanggal ng red dot sa UI
            const dot = item.querySelector('.notification-dot');
            if (dot) dot.style.display = 'none';

            // Bawasan yung count sa main badge
            const unreadBadge = document.querySelector('.notification-badge');
            if (unreadBadge) {
                let currentCount = parseInt(unreadBadge.textContent);
                if (currentCount > 1) {
                    unreadBadge.textContent = currentCount - 1;
                } else {
                    unreadBadge.style.display = 'none';
                }
            }

            if (!key) return;

            // I-save sa database na "basa" na (gamit yung mark_read.php mo)
            fetch('mark_read.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'key=' + encodeURIComponent(key) + '&count=' + encodeURIComponent(count)
            }).catch(function() {
                // silent fail
            });
        });
    });
});
</script>

</body>

</html>