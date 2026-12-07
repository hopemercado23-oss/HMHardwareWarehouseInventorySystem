<?php

session_start();
include "config.php";

date_default_timezone_set('Asia/Manila');

// =====================================
// PROTECT PAGE
// =====================================

if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

// =====================================
// TOTAL MATERIAL TYPES
// =====================================

$totalItemsQuery = $conn->query("SELECT COUNT(*) AS total FROM inventory");
$totalItems = $totalItemsQuery->fetch_assoc()['total'] ?? 0;

// =====================================
// LOW STOCK ITEMS
// =====================================

$lowStockQuery = $conn->query("
    SELECT COUNT(*) AS lowstock 
    FROM inventory 
    WHERE quantity < 10 
      AND quantity > 0
");
$lowStock = $lowStockQuery->fetch_assoc()['lowstock'] ?? 0;

// =====================================
// OUT OF STOCK ITEMS
// =====================================

$outStockQuery = $conn->query("SELECT COUNT(*) AS outstock FROM inventory WHERE quantity = 0");
$outStock = $outStockQuery->fetch_assoc()['outstock'] ?? 0;

// =====================================
// IN STOCK ITEMS
// =====================================

$inStockQuery = $conn->query("SELECT COUNT(*) AS instock FROM inventory WHERE quantity >= 10");
$inStock = $inStockQuery->fetch_assoc()['instock'] ?? 0;

// =====================================
// TOTAL INVENTORY VALUE (CURRENT STOCK VALUE)
// =====================================

// Gagamitin natin ang remaining_quantity para bumaba kapag may Stock Out
$valueQuery = $conn->query("
    SELECT 
        COALESCE(
            SUM(remaining_quantity * price),
            0
        ) AS totalvalue
    FROM inventory_batches
    WHERE remaining_quantity > 0
");

$totalValue = (float)($valueQuery->fetch_assoc()['totalvalue'] ?? 0);

// =====================================
// INVENTORY PERCENTAGES
// =====================================

$inStockPercent = $lowStockPercent = $outStockPercent = 0;

if ($totalItems > 0) {
    $inStockPercent = round(($inStock / $totalItems) * 100);
    $lowStockPercent = round(($lowStock / $totalItems) * 100);
    $outStockPercent = round(($outStock / $totalItems) * 100);
}

// =====================================
// RECENT ACTIVITY (BAGONG QUERY FROM ACTIVITY_LOGS)
// =====================================

$recentResult = $conn->query("
    SELECT 
        action, 
        material_name, 
        username, 
        details, 
        created_at AS activity_date
    FROM activity_logs
    WHERE action IN (
        'Stock In', 
        'Stock Out', 
        'Defect', 
        'Stock Adjustment',
        'Reorder Request', 
        'Reorder Approved', 
        'Reorder Rejected',
        'Supplier Confirmed',
        'Add Material', 
        'Edit Material',
        'Delete Item'
    )
    ORDER BY created_at DESC 
    LIMIT 6
");

// =====================================
// TOP 5 MOST USED MATERIALS
// =====================================

$topUsedResult = $conn->query("
    SELECT 
        material_name,
        SUM(quantity) AS total_used
    FROM inventory_transactions
    WHERE transaction_type = 'OUT'
    GROUP BY material_name
    ORDER BY total_used DESC
    LIMIT 5
");

// =====================================
// TOP 5 MATERIALS BY STOCK LEVEL
// =====================================

$topStockResult = $conn->query("
    SELECT 
        material_name,
        quantity
    FROM inventory
    WHERE quantity > 0
    ORDER BY quantity DESC
    LIMIT 5
");

$topStockData = [];

while ($row = $topStockResult->fetch_assoc()) {
    $topStockData[] = $row;
}

// =====================================
// USER ROLE
// =====================================

$userRole = $_SESSION['role'] ?? 'staff';
$userName = $_SESSION['user'] ?? 'User';
$userId = $_SESSION['user_id'] ?? 0;

include "notification_helper.php";

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="style.css?v=<?= time() ?>">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>

<aside class="sidebar">
    <div class="brand">
        <div class="brand-icon"><i class="bi bi-tools"></i></div>
        <div class="brand-title">HM HARDWARE WAREHOUSE</div>
        <div class="brand-subtitle">INVENTORY SYSTEM</div>
    </div>

    <div class="sidebar-menu">

        <a href="dashboard.php" class="active">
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

<main class="main">

    <header class="top-header">

        <div class="system-name">
            HM Hardware Warehouse Inventory System
        </div>

        <div class="header-right">

            <!-- NOTIFICATION BELL (GLOBAL COMPONENT) -->
            <?= renderNotificationBell($conn, $userRole, $userId) ?>


            <!-- PROFILE DROPDOWN -->
            <div class="profile-wrapper">

                <div class="profile" id="profileToggle">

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


                <div class="profile-dropdown" id="profileDropdown">

                    <a href="change_password.php" class="profile-dropdown-item">
                        <i class="bi bi-key-fill"></i>
                        <span>Change Password</span>
                    </a>

                    <a href="logout.php" class="profile-dropdown-item profile-logout">
                        <i class="bi bi-box-arrow-right"></i>
                        <span>Logout</span>
                    </a>

                </div>

            </div>

        </div>

    </header>

    <section class="content">

        <div class="page-header">

            <div>
                <h1 class="page-title">Dashboard</h1>
                <p class="page-subtitle">
                    HM Hardware Warehouse Inventory System
                </p>
            </div>

            <div class="date-card">
                <div class="date-icon">
                    <i class="bi bi-calendar3"></i>
                </div>
                <div>
                    <div class="date-title">
                        <?= date("F d, Y") ?>
                    </div>
                    <div class="date-subtitle">
                        <?= date("l, h:i A") ?>
                    </div>
                </div>
            </div>

        </div>

        <!-- =====================================
             4 SUMMARY CARDS
        ===================================== -->

        <div class="row g-3">

            <!-- TOTAL ITEMS -->
            <div class="col-lg-3 col-md-6">
                <a href="inventory.php" style="text-decoration:none;">
                    <div class="summary-card blue">
                        <div class="summary-icon">
                            <i class="bi bi-box"></i>
                        </div>
                        <div>
                            <div class="summary-title">Total Items</div>
                            <div class="summary-number blue">
                                <?= number_format($totalItems) ?>
                            </div>
                            <div class="summary-link">
                                View inventory
                                <i class="bi bi-arrow-right"></i>
                            </div>
                        </div>
                    </div>
                </a>
            </div>

            <!-- LOW STOCK -->
            <div class="col-lg-3 col-md-6">
                <a href="inventory.php?filter=lowstock" style="text-decoration:none;">
                    <div class="summary-card yellow">
                        <div class="summary-icon">
                            <i class="bi bi-exclamation-triangle-fill"></i>
                        </div>
                        <div>
                            <div class="summary-title">Low Stock Items</div>
                            <div class="summary-number yellow">
                                <?= number_format($lowStock) ?>
                            </div>
                            <div class="summary-link red">
                                Action needed
                                <i class="bi bi-arrow-right"></i>
                            </div>
                        </div>
                    </div>
                </a>
            </div>

            <!-- OUT OF STOCK -->
            <div class="col-lg-3 col-md-6">
                <a href="inventory.php?filter=outofstock" style="text-decoration:none;">
                    <div class="summary-card red">
                        <div class="summary-icon">
                            <i class="bi bi-x-circle-fill"></i>
                        </div>
                        <div>
                            <div class="summary-title">Out of Stock</div>
                            <div class="summary-number red">
                                <?= number_format($outStock) ?>
                            </div>
                            <div class="summary-link red">
                                Urgent action
                                <i class="bi bi-arrow-right"></i>
                            </div>
                        </div>
                    </div>
                </a>
            </div>

            <!-- TOTAL VALUE -->
            <div class="col-lg-3 col-md-6">
                <div class="summary-card green">
                    <div class="summary-icon">
                        <i class="bi bi-cash-stack"></i>
                    </div>
                    <div>
                        <div class="summary-title">Current Stock Value</div>
                        <div class="summary-number green">
                            ₱<?= number_format($totalValue, 2) ?>
                        </div>
                        <div class="summary-link green">
                            Value of remaining items
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <div class="row g-3 mt-1">

            <div class="col-lg-7">

                <div class="overview-card dashboard-equal-card">

                    <div class="overview-header">
                        <h3 class="overview-title">
                            <i class="bi bi-bar-chart-fill"></i>
                            Top Materials by Stock
                        </h3>
                        <span class="dashboard-section-subtitle">
                            Top 5 materials with the highest stock levels
                        </span>
                    </div>

                    <div class="overview-body">

                        <?php if (!empty($topStockData)): ?>

                            <div class="top-stock-chart-wrapper">
                                <canvas id="stockLevelChart"></canvas>
                            </div>

                        <?php else: ?>

                            <div class="text-center text-muted py-4">
                                <i class="bi bi-inbox" style="font-size:32px;color:#d5dbe5;"></i>
                                <p class="mt-2">No stock data available.</p>
                            </div>

                        <?php endif; ?>

                    </div>

                </div>

            </div>

            <div class="col-lg-5">

                <div class="overview-card dashboard-equal-card">

                    <div class="overview-header">
                        <h3 class="overview-title">
                            <i class="bi bi-clock-history"></i>
                            Recent Activity
                        </h3>
                        <span class="dashboard-section-subtitle">
                            Latest transactions
                        </span>
                    </div>

                    <div class="overview-body recent-activity-body">

                        <!-- INAYOS NA RECENT ACTIVITY LOOP -->
                        <?php if ($recentResult && $recentResult->num_rows > 0): ?>
                            <?php while ($row = $recentResult->fetch_assoc()): 
                                $action = $row['action'];
                                $icon = 'bi-record-circle';
                                $bg_color = 'bg-secondary-subtle text-secondary';
                                $badge_color = 'bg-secondary';

                                if (strpos($action, 'Stock In') !== false || strpos($action, 'Reorder') !== false) {
                                    $icon = 'bi-arrow-down-circle';
                                    $bg_color = 'bg-success-subtle text-success';
                                    $badge_color = 'bg-success';
                                } elseif (strpos($action, 'Stock Out') !== false) {
                                    $icon = 'bi-arrow-up-circle';
                                    $bg_color = 'bg-warning-subtle text-warning';
                                    $badge_color = 'bg-warning';
                                } elseif (strpos($action, 'Defect') !== false) {
                                    $icon = 'bi-exclamation-triangle';
                                    $bg_color = 'bg-danger-subtle text-danger';
                                    $badge_color = 'bg-danger';
                                } elseif (strpos($action, 'Add') !== false) {
                                    $icon = 'bi-plus-circle';
                                    $bg_color = 'bg-primary-subtle text-primary';
                                    $badge_color = 'bg-primary';
                                } elseif (strpos($action, 'Edit') !== false || strpos($action, 'Update') !== false) {
                                    $icon = 'bi-pencil-square';
                                    $bg_color = 'bg-info-subtle text-info';
                                    $badge_color = 'bg-info';
                                } elseif (strpos($action, 'Delete') !== false) {
                                    $icon = 'bi-trash';
                                    $bg_color = 'bg-danger-subtle text-danger';
                                    $badge_color = 'bg-danger';
                                }
                            ?>
                                <div class="activity-item d-flex align-items-start gap-3 p-3 border-bottom">
                                    
                                    <!-- ICON -->
                                    <div class="rounded-circle d-flex align-items-center justify-content-center <?= $bg_color ?> flex-shrink-0" style="width: 42px; height: 42px;">
                                        <i class="bi <?= $icon ?>" style="font-size: 18px;"></i>
                                    </div>
                                    
                                    <!-- CONTENT -->
                                    <div class="flex-grow-1" style="min-width: 0;">
                                        
                                        <!-- TITLE & BADGE -->
                                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                            <strong class="text-dark text-truncate" style="font-size: 14px; max-width: 100%;">
                                                <?= htmlspecialchars($row['material_name'] ?: 'System') ?>
                                            </strong>
                                            <span class="badge <?= $badge_color ?> bg-opacity-25 text-dark flex-shrink-0" style="font-size: 10px; font-weight: 600;">
                                                <?= htmlspecialchars($row['action']) ?>
                                            </span>
                                        </div>

                                        <!-- USER & DETAILS -->
                                        <div class="d-flex align-items-center gap-2 text-truncate" style="font-size: 12px; color: #64748b;">
                                            <span class="text-truncate flex-shrink-0" style="max-width: 80px;">
                                                <i class="bi bi-person-fill"></i> <?= htmlspecialchars($row['username']) ?>
                                            </span>
                                            <span class="flex-shrink-0">&middot;</span>
                                            <span class="text-truncate" style="max-width: 150px;" title="<?= htmlspecialchars($row['details']) ?>">
                                                <?= htmlspecialchars($row['details'] ?: 'No details provided') ?>
                                            </span>
                                        </div>
                                    </div>

                                    <!-- DATE -->
                                    <div class="text-end text-muted flex-shrink-0" style="font-size: 11px; white-space: nowrap;">
                                        <?= date('M d, h:i A', strtotime($row['activity_date'])) ?>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="text-center text-muted p-4">
                                <i class="bi bi-inbox" style="font-size: 24px; display: block; margin-bottom: 8px;"></i>
                                No recent activity found.
                            </div>
                        <?php endif; ?>

                    </div>

                </div>

            </div>

        </div>

        <div class="row g-3 mt-1">

            <div class="col-12">

                <div class="overview-card most-used-card">

                    <div class="overview-header">
                        <div>
                            <h3 class="overview-title">
                                <i class="bi bi-fire" style="color:#ff6b35;"></i>
                                Most Used Materials
                            </h3>
                            <div class="dashboard-section-subtitle">
                                Top 5 materials based on stock usage
                            </div>
                        </div>
                    </div>

                    <div class="overview-body">

                        <?php if ($topUsedResult && $topUsedResult->num_rows > 0): ?>

                            <?php
                            $maxUsed = $topUsedResult->fetch_all(MYSQLI_ASSOC);
                            $topUsedResult->data_seek(0);
                            ?>

                            <div class="most-used-grid">

                                <div class="most-used-column">

                                    <?php
                                    $rank = 1;
                                    while (
                                        $rank <= 3 &&
                                        ($row = $topUsedResult->fetch_assoc())
                                    ):
                                    ?>

                                        <?php
                                        $percent =
                                            ($maxUsed[0]['total_used'] > 0)
                                            ? ($row['total_used'] / $maxUsed[0]['total_used']) * 100
                                            : 0;
                                        ?>

                                        <div class="most-used-item">

                                            <div class="most-used-rank"><?= $rank ?></div>

                                            <div class="most-used-info">

                                                <div class="most-used-top">
                                                    <span class="most-used-name">
                                                        <?= htmlspecialchars($row['material_name']) ?>
                                                    </span>
                                                    <span class="most-used-badge">
                                                        <?= $row['total_used'] ?>x
                                                    </span>
                                                </div>

                                                <div class="most-used-progress">
                                                    <div class="most-used-progress-bar"
                                                         style="width:<?= $percent ?>%;"></div>
                                                </div>

                                                <div class="most-used-count">
                                                    <?= number_format($row['total_used']) ?>
                                                    units used
                                                </div>

                                            </div>

                                        </div>

                                        <?php $rank++; ?>

                                    <?php endwhile; ?>

                                </div>

                                <div class="most-used-column">

                                    <?php while ($row = $topUsedResult->fetch_assoc()): ?>

                                        <?php
                                        $percent =
                                            ($maxUsed[0]['total_used'] > 0)
                                            ? ($row['total_used'] / $maxUsed[0]['total_used']) * 100
                                            : 0;
                                        ?>

                                        <div class="most-used-item">

                                            <div class="most-used-rank"><?= $rank ?></div>

                                            <div class="most-used-info">

                                                <div class="most-used-top">
                                                    <span class="most-used-name">
                                                        <?= htmlspecialchars($row['material_name']) ?>
                                                    </span>
                                                    <span class="most-used-badge">
                                                        <?= $row['total_used'] ?>x
                                                    </span>
                                                </div>

                                                <div class="most-used-progress">
                                                    <div class="most-used-progress-bar"
                                                         style="width:<?= $percent ?>%;"></div>
                                                </div>

                                                <div class="most-used-count">
                                                    <?= number_format($row['total_used']) ?>
                                                    units used
                                                </div>

                                            </div>

                                        </div>

                                        <?php $rank++; ?>

                                    <?php endwhile; ?>

                                </div>

                            </div>

                        <?php else: ?>

                            <div class="text-center text-muted py-4">
                                <i class="bi bi-inbox"
                                   style="font-size:32px;color:#d5dbe5;"></i>
                                <p class="mt-2">No usage data available.</p>
                            </div>

                        <?php endif; ?>

                    </div>

                </div>

            </div>

        </div>

        <footer class="footer">
            © 2026 HM Hardware Warehouse Inventory System.
            All rights reserved.
        </footer>

    </section>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>

document.addEventListener('DOMContentLoaded', function() {

    // =====================================
    // TOP MATERIALS BY STOCK (BAR CHART)
    // =====================================

    const stockLevelCanvas = document.getElementById('stockLevelChart');

    if (stockLevelCanvas) {

        const labels = <?= json_encode(array_column($topStockData, 'material_name')) ?>;
        const values = <?= json_encode(array_column($topStockData, 'quantity')) ?>;

        new Chart(stockLevelCanvas.getContext('2d'), {

            type: 'bar',

            data: {
                labels: labels,
                datasets: [{
                    label: 'Current Stock',
                    data: values,
                    backgroundColor: '#1478ff',
                    hoverBackgroundColor: '#0d5cdb',
                    borderRadius: 6,
                    barThickness: 28
                }]
            },

            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,

                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        backgroundColor: '#1a2332',
                        padding: 12,
                        cornerRadius: 8,
                        displayColors: false,
                        titleFont: {
                            size: 13,
                            family: 'Inter',
                            weight: '600'
                        },
                        bodyFont: {
                            size: 13,
                            family: 'Inter'
                        },
                        callbacks: {
                            label: function(context) {
                                return 'Stock: ' + context.parsed.x + ' units';
                            }
                        }
                    }
                },

                scales: {
                    x: {
                        beginAtZero: true,
                        grid: {
                            color: '#eef1f6',
                            drawBorder: false
                        },
                        ticks: {
                            color: '#8a93a5',
                            font: {
                                size: 11,
                                family: 'Inter'
                            },
                            stepSize: 10
                        }
                    },
                    y: {
                        grid: {
                            display: false,
                            drawBorder: false
                        },
                        ticks: {
                            color: '#1a2332',
                            font: {
                                size: 12,
                                weight: '600',
                                family: 'Inter'
                            }
                        }
                    }
                }
            }
        });
    }


    // =====================================
    // NOTIFICATION BELL
    // =====================================

    const bell = document.getElementById('notificationBell');
    const notifDropdown = document.getElementById('notificationDropdown');

    if (bell && notifDropdown) {
        bell.addEventListener('click', function(e) {
            e.stopPropagation();
            notifDropdown.classList.toggle('show');
        });
    }


    // =====================================
    // PROFILE DROPDOWN
    // =====================================

    const profileToggle = document.getElementById('profileToggle');
    const profileDropdown = document.getElementById('profileDropdown');

    if (profileToggle && profileDropdown) {
        profileToggle.addEventListener('click', function(e) {
            e.stopPropagation();
            profileDropdown.classList.toggle('show');
        });
    }


    // =====================================
    // CLOSE DROPDOWNS ON OUTSIDE CLICK
    // =====================================

    document.addEventListener('click', function(e) {

        if (bell && notifDropdown &&
            !notifDropdown.contains(e.target) &&
            !bell.contains(e.target)) {
            notifDropdown.classList.remove('show');
        }

        if (profileToggle && profileDropdown &&
            !profileDropdown.contains(e.target) &&
            !profileToggle.contains(e.target)) {
            profileDropdown.classList.remove('show');
        }
    });


    // =====================================
    // CLOSE DROPDOWNS ON ESCAPE
    // =====================================

    document.addEventListener('keydown', function(e) {

        if (e.key === 'Escape') {

            if (notifDropdown) notifDropdown.classList.remove('show');
            if (profileDropdown) profileDropdown.classList.remove('show');
        }
    });


    // =====================================
    // MARK NOTIFICATION AS READ
    // =====================================

    const notificationItems = document.querySelectorAll('.notification-item');

    notificationItems.forEach(function(item) {

        item.addEventListener('click', function() {

            const key = item.getAttribute('data-key');
            const count = item.getAttribute('data-count');

            if (!key) return;

            fetch('mark_read.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded'
                },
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