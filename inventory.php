<?php
session_start();
include "config.php";
include "notification_helper.php"; // PARA SA NOTIFICATION BELL

if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

$userRole = $_SESSION['role'] ?? 'staff';
$userName = $_SESSION['user'] ?? 'User';
$userId = $_SESSION['user_id'] ?? 0; // PARA SA NOTIFICATION BELL

/* =========================================
   FILTER VALUES
========================================= */

$searchMaterial = trim($_GET['search_material'] ?? '');
$searchSupplier = trim($_GET['search_supplier'] ?? '');
$categoryFilter = (int)($_GET['category'] ?? 0);
$supplierFilter = (int)($_GET['supplier'] ?? 0);
$stockFilter = $_GET['filter'] ?? '';

$conditions = [];
$params = [];
$types = "";

/* =========================================
   MATERIAL SEARCH
========================================= */

if ($searchMaterial !== '') {
    $conditions[] = "i.material_name LIKE ?";
    $params[] = "%" . $searchMaterial . "%";
    $types .= "s";
}

/* =========================================
   SUPPLIER SEARCH
========================================= */

if ($searchSupplier !== '') {
    $conditions[] = "
        EXISTS (
            SELECT 1
            FROM inventory_batches ib_search
            INNER JOIN suppliers s_search
                ON s_search.id = ib_search.supplier_id
            WHERE ib_search.inventory_id = i.id
              AND ib_search.supplier_id IS NOT NULL
              AND ib_search.remaining_quantity > 0
              AND s_search.supplier_name LIKE ?
        )
    ";
    $params[] = "%" . $searchSupplier . "%";
    $types .= "s";
}

/* =========================================
   CATEGORY FILTER
========================================= */

if ($categoryFilter > 0) {
    $conditions[] = "i.category_id = ?";
    $params[] = $categoryFilter;
    $types .= "i";
}

/* =========================================
   SUPPLIER FILTER
========================================= */

if ($supplierFilter > 0) {
    $conditions[] = "
        EXISTS (
            SELECT 1
            FROM inventory_batches ib_supplier
            WHERE ib_supplier.inventory_id = i.id
              AND ib_supplier.supplier_id = ?
              AND ib_supplier.remaining_quantity > 0
        )
    ";
    $params[] = $supplierFilter;
    $types .= "i";
}

/* =========================================
   STOCK FILTER
========================================= */

if ($stockFilter === 'instock') {
    $conditions[] = "i.quantity >= 10";
} elseif ($stockFilter === 'outofstock') {
    $conditions[] = "i.quantity = 0";
} elseif ($stockFilter === 'lowstock') {
    $conditions[] = "i.quantity > 0 AND i.quantity < 10";
}

/* =========================================
   BUILD QUERY
========================================= */

$sql = "
    SELECT
        i.*,
        c.category_name,
        (
            SELECT GROUP_CONCAT(
                DISTINCT s.supplier_name
                ORDER BY s.supplier_name ASC
                SEPARATOR ', '
            )
            FROM inventory_batches ib
            INNER JOIN suppliers s
                ON s.id = ib.supplier_id
            WHERE ib.inventory_id = i.id
              AND ib.supplier_id IS NOT NULL
              AND ib.remaining_quantity > 0
        ) AS supplier_names
    FROM inventory i
    LEFT JOIN categories c
        ON i.category_id = c.id
";

if (!empty($conditions)) {
    $sql .= " WHERE " . implode(" AND ", $conditions);
}

$sql .= " ORDER BY i.material_name ASC";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Inventory query failed: " . $conn->error);
}

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

/* =========================================
   CATEGORY LIST
========================================= */

$categoryResult = $conn->query("
    SELECT id, category_name
    FROM categories
    ORDER BY
        CASE WHEN category_name = 'Other' THEN 999 ELSE 1 END,
        category_name ASC
");

/* =========================================
   SUPPLIER LIST
========================================= */

$supplierResult = $conn->query("
    SELECT id, supplier_name
    FROM suppliers
    ORDER BY supplier_name ASC
");

/* =========================================
   SESSION MESSAGE
========================================= */

$message = $_SESSION['message'] ?? '';
$messageType = $_SESSION['message_type'] ?? '';

unset($_SESSION['message']);
unset($_SESSION['message_type']);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Inventory</title>

    <!-- BOOTSTRAP -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- INTER FONT -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- BOOTSTRAP ICONS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- SYSTEM CSS -->
    <link rel="stylesheet" href="style.css?v=<?= time() ?>">

    <!-- JQUERY -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

    <!-- SWEETALERT -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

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

    <header class="top-header">
        <div class="system-name">
            HM Hardware Warehouse Inventory System
        </div>

        <div class="header-right">
            
            <!-- NOTIFICATION BELL -->
            <?= renderNotificationBell($conn, $userRole, $userId) ?>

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

        <div class="card-box inventory-page-header">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div>
                    <h2 class="page-title">
                        <i class="bi bi-box-seam"></i>
                        Inventory
                    </h2>
                    <p class="page-subtitle">
                        Manage your welding shop materials and stock levels
                    </p>
                </div>

                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <a href="dashboard.php" class="back-btn">
                        <i class="bi bi-arrow-left"></i>
                        Back to Dashboard
                    </a>

                    <?php if ($userRole == 'admin'): ?>
                        <button type="button" class="open-categories-modal" style="background-color: #4a5568; color: #ffffff; border: 1px solid #4a5568; border-radius: 10px; padding: 9px 18px; display: inline-flex; align-items: center; gap: 8px; font-weight: 500; font-size: 14px;">
                            <i class="bi bi-tags-fill"></i> Manage Categories
                        </button>

                        <button type="button" class="btn btn-primary open-add-modal">
                            <i class="bi bi-plus-circle"></i>
                            Add Item
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?= htmlspecialchars($messageType) ?> alert-dismissible fade show"
                 role="alert">
                <?= htmlspecialchars($message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="card-box inventory-search-card">
            <div class="inventory-search-row">
                <div class="inventory-live-search">
                    <input type="text" id="searchInput" class="form-control search-input"
                           placeholder="Search materials or item code..." autocomplete="off">
                </div>
                <div class="inventory-stock-filters">
                    <div class="btn-group btn-group-sm">
                        <a href="inventory.php" class="btn <?= $stockFilter === '' ? 'btn-secondary' : 'btn-outline-secondary' ?>">All</a>
                        <a href="inventory.php?filter=instock" class="btn <?= $stockFilter === 'instock' ? 'btn-success' : 'btn-outline-success' ?>">In Stock</a>
                        <a href="inventory.php?filter=lowstock" class="btn <?= $stockFilter === 'lowstock' ? 'btn-warning' : 'btn-outline-warning' ?>">Low Stock</a>
                        <a href="inventory.php?filter=outofstock" class="btn <?= $stockFilter === 'outofstock' ? 'btn-danger' : 'btn-outline-danger' ?>">Out of Stock</a>
                    </div>
                </div>
            </div>
        </div>

        <div class="card-box inventory-filter-card">
            <form method="GET" action="inventory.php" id="filterForm">
                <div class="inventory-filter-box">
                    <div class="inventory-filter-row">
                        <div class="inventory-filter-supplier-search">
                            <label class="form-label">Search Supplier</label>
                            <input type="text" id="supplierSearchInput" class="form-control"
                                   placeholder="Search supplier..." autocomplete="off">
                        </div>

                        <div class="inventory-filter-category">
                            <label class="form-label">Category</label>
                            <select name="category" class="form-select">
                                <option value="0">All Categories</option>
                                <?php if ($categoryResult): ?>
                                    <?php while ($category = $categoryResult->fetch_assoc()): ?>
                                        <option value="<?= (int)$category['id'] ?>" <?= $categoryFilter == $category['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($category['category_name']) ?>
                                        </option>
                                    <?php endwhile; ?>
                                <?php endif; ?>
                            </select>
                        </div>

                        <div class="inventory-filter-supplier">
                            <label class="form-label">Supplier</label>
                            <select name="supplier" class="form-select">
                                <option value="0">All Suppliers</option>
                                <?php if ($supplierResult): ?>
                                    <?php while ($supplier = $supplierResult->fetch_assoc()): ?>
                                        <option value="<?= (int)$supplier['id'] ?>" <?= $supplierFilter == $supplier['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($supplier['supplier_name']) ?>
                                        </option>
                                    <?php endwhile; ?>
                                <?php endif; ?>
                            </select>
                        </div>

                        <div class="inventory-filter-apply">
                            <button type="submit" class="btn btn-primary inventory-apply-btn">
                                <i class="bi bi-funnel"></i> Apply Filters
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <div class="card-box">
            <div class="table-responsive">
                <table class="table-modern" id="inventoryTable">
                    <thead>
                        <tr>
                            <!-- DINAGDAG ANG ITEM CODE HEADER -->
                            <th>Item Code</th>
                            <th>Name</th>
                            <th>Category</th>
                            <th>Qty</th>
                            <th>Price</th>
                            <th>Suppliers</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($result && $result->num_rows > 0): ?>
                        <?php while ($row = $result->fetch_assoc()): ?>
                            <?php
                            // =========================================
                            // UNIQUE CODE GENERATOR (3 Numbers + 2 Letters)
                            // =========================================
                            
                            // 1. Kunin ang 3-digit Material ID
                            $mat_num = str_pad($row['id'], 3, '0', STR_PAD_LEFT);
                            
                            // 2. Kunin ang 2-letter Category Initials
                            $cat_name = $row['category_name'] ?? $row['category'] ?? 'Unknown';
                            $clean_cat = preg_replace('/[^a-zA-Z]/', '', $cat_name);
                            $cat_initials = strtoupper(substr($clean_cat, 0, 2));
                            if (strlen($cat_initials) < 2) $cat_initials = str_pad($cat_initials, 2, 'X');
                            
                            // 3. Pagsamahin (e.g., 042WE)
                            $unique_code = $mat_num . $cat_initials;
                            ?>
                            <tr id="row<?= (int)$row['id'] ?>">
                                <!-- ITEM CODE COLUMN (Walang CSS) -->
                                <td><?= $unique_code ?></td>
                                
                                <!-- NAME COLUMN -->
                                <td><strong><?= htmlspecialchars($row['material_name']) ?></strong></td>
                                
                                <td><?= htmlspecialchars($row['category_name'] ?? $row['category'] ?? 'N/A') ?></td>
                                <td>
                                    <?= (int)$row['quantity'] ?>
                                    <?php if ($row['quantity'] == 0): ?>
                                        <span class="badge-modern badge-outofstock">Out of Stock</span>
                                    <?php elseif ($row['quantity'] < 10): ?>
                                        <span class="badge-modern badge-lowstock">Low Stock</span>
                                    <?php else: ?>
                                        <span class="badge-modern badge-instock">In Stock</span>
                                    <?php endif; ?>
                                </td>
                                <td>₱<?= number_format($row['price'], 2) ?></td>
                                
                                <td>
                                    <?php if (!empty($row['supplier_names'])): ?>
                                        <span title="<?= htmlspecialchars($row['supplier_names']) ?>"><?= htmlspecialchars($row['supplier_names']) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">N/A</span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <div class="actions-row">
                                        <div class="quick-add-actions">
                                            <button type="button" class="btn btn-outline-success quick-add-btn" data-id="<?= (int)$row['id'] ?>" data-name="<?= htmlspecialchars($row['material_name'], ENT_QUOTES) ?>" data-qty="5">+5</button>
                                            <button type="button" class="btn btn-outline-success quick-add-btn" data-id="<?= (int)$row['id'] ?>" data-name="<?= htmlspecialchars($row['material_name'], ENT_QUOTES) ?>" data-qty="10">+10</button>
                                        </div>
                                        <div class="inventory-main-actions">
                                            <button type="button" class="btn btn-success inventory-main-btn open-stock-modal" data-id="<?= (int)$row['id'] ?>">
                                                <i class="bi bi-box-seam"></i><span>Stock</span>
                                            </button>
                                            <button type="button" class="btn btn-warning inventory-main-btn open-reorder-modal" data-id="<?= (int)$row['id'] ?>">
                                                <i class="bi bi-arrow-repeat"></i><span>Reorder</span>
                                            </button>
                                            <button type="button" class="btn btn-primary inventory-main-btn open-details-modal" data-id="<?= (int)$row['id'] ?>">
                                                <i class="bi bi-info-circle"></i><span>Details</span>
                                            </button>
                                            <?php if ($userRole == 'admin'): ?>
                                                <button type="button" class="btn btn-warning inventory-main-btn open-edit-modal" data-id="<?= (int)$row['id'] ?>">
                                                    <i class="bi bi-pencil-square"></i><span>Edit</span>
                                                </button>
                                                <button type="button" class="btn btn-dark inventory-main-btn deleteBtn" data-id="<?= (int)$row['id'] ?>">
                                                    <i class="bi bi-trash"></i><span>Delete</span>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <!-- PINALITAN ANG COLSPAN MULA 6 NAGING 7 -->
                            <td colspan="7" class="text-center text-muted" style="padding:40px 0;">
                                <i class="bi bi-inbox" style="font-size:32px;display:block;margin-bottom:10px;color:#d5dbe5;"></i>
                                No inventory records found
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <footer class="footer">
            © 2026 HM Hardware Warehouse Inventory System. All rights reserved.
        </footer>

    </section>

</main>

<!-- BOOTSTRAP JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<!-- =========================================
     STOCK MODAL
========================================= -->
<div class="modal fade" id="stockModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content stock-modal-content">
            <div class="modal-header stock-modal-header">
                <h5 class="modal-title stock-modal-title">
                    <i class="bi bi-box-seam text-success"></i> Stock Management
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close" id="closeStockModal"></button>
            </div>
            <div class="modal-body p-0 stock-modal-body">
                <iframe id="stockIframe" src="" class="stock-iframe"></iframe>
            </div>
        </div>
    </div>
</div>

<!-- =========================================
     REORDER MODAL
========================================= -->
<div class="modal fade" id="reorderModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content stock-modal-content">
            <div class="modal-header stock-modal-header">
                <h5 class="modal-title stock-modal-title">
                    <i class="bi bi-arrow-repeat text-warning"></i> Reorder Request
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close" id="closeReorderModal"></button>
            </div>
            <div class="modal-body p-0 stock-modal-body">
                <iframe id="reorderIframe" src="" class="stock-iframe"></iframe>
            </div>
        </div>
    </div>
</div>

<!-- =========================================
     DETAILS MODAL
========================================= -->
<div class="modal fade" id="detailsModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content stock-modal-content">
            <div class="modal-header stock-modal-header">
                <h5 class="modal-title stock-modal-title">
                    <i class="bi bi-info-circle text-primary"></i> Material Details
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close" id="closeDetailsModal"></button>
            </div>
            <div class="modal-body p-0 stock-modal-body">
                <iframe id="detailsIframe" src="" class="stock-iframe"></iframe>
            </div>
        </div>
    </div>
</div>

<!-- =========================================
     EDIT MODAL 
========================================= -->
<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content stock-modal-content">
            <div class="modal-header stock-modal-header">
                <h5 class="modal-title stock-modal-title">
                    <i class="bi bi-pencil-square text-warning"></i> Edit Material
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close" id="closeEditModal"></button>
            </div>
            <div class="modal-body p-0 stock-modal-body">
                <iframe id="editIframe" src="" class="stock-iframe"></iframe>
            </div>
        </div>
    </div>
</div>

<!-- =========================================
     ADD ITEM MODAL
========================================= -->
<div class="modal fade" id="addModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content stock-modal-content">
            <div class="modal-header stock-modal-header">
                <h5 class="modal-title stock-modal-title">
                    <i class="bi bi-plus-circle text-primary"></i> Add New Item
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0 stock-modal-body">
                <iframe id="addIframe" src="" class="stock-iframe"></iframe>
            </div>
        </div>
    </div>
</div>

<!-- =========================================
     CATEGORIES MODAL (BAGONG DAGDAG)
========================================= -->
<div class="modal fade" id="categoriesModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content stock-modal-content">
            <div class="modal-header stock-modal-header">
                <h5 class="modal-title stock-modal-title">
                    <i class="bi bi-tags-fill text-primary"></i> Manage Categories
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0 stock-modal-body" style="height: 600px;">
                <iframe id="categoriesIframe" src="" class="stock-iframe" style="height: 100%;"></iframe>
            </div>
        </div>
    </div>
</div>

<!-- =========================================
     JAVASCRIPT
========================================= -->

<script>

$(document).ready(function() {

    /* =========================================
       FUNCTION PARA I-REFRESH ANG TABLE NANG WALANG RELOAD
    ========================================= */
    function refreshInventoryTable() {
        $.ajax({
            url: window.location.href,
            type: 'GET',
            success: function(response) {
                // Kunin yung bagong table body
                var $newDoc = $('<div>').html(response);
                var newTbody = $newDoc.find('#inventoryTable tbody').html();
                var newNotif = $newDoc.find('.notification-wrapper').html();

                // I-replace yung laman ng table
                $('#inventoryTable tbody').html(newTbody);
                
                // I-update din yung notification bell
                if (newNotif) {
                    $('.notification-wrapper').html(newNotif);
                }
            }
        });
    }

    /* =========================================
       NOTIFICATION BELL 
    ========================================= */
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

    /* =========================================
       MARK NOTIFICATION AS READ
    ========================================= */
    const notificationItems = document.querySelectorAll('.notification-item');
    notificationItems.forEach(function(item) {
        item.addEventListener('click', function() {
            const key = item.getAttribute('data-key');
            const count = item.getAttribute('data-count');

            const dot = item.querySelector('.notification-dot');
            if (dot) dot.style.display = 'none';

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

            const data = 'key=' + encodeURIComponent(key) + '&count=' + encodeURIComponent(count);
            
            if (navigator.sendBeacon) {
                const blob = new Blob([data], { type: 'application/x-www-form-urlencoded' });
                navigator.sendBeacon('mark_read.php', blob);
            } else {
                fetch('mark_read.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: data
                }).catch(function() {});
            }
        });
    });


    /* =========================================
       LIVE MATERIAL SEARCH
    ========================================= */

    $("#searchInput").on("input", function() {
        filterInventory();
    });


    /* =========================================
       LIVE SUPPLIER SEARCH
    ========================================= */

    $("#supplierSearchInput").on("input", function() {
        filterInventory();
    });


    /* =========================================
       COMBINED LIVE SEARCH
    ========================================= */

    function filterInventory() {

        var materialValue = $("#searchInput").val().trim().toLowerCase();
        var supplierValue = $("#supplierSearchInput").val().trim().toLowerCase();

        $("#inventoryTable tbody tr").each(function() {

            var row = $(this);

            if (row.find("td").length < 7) {
                return;
            }

            // Kukunin nito yung Item Code (td 1) at Material Name (td 2)
            var itemCode = row.find("td:nth-child(1)").text().trim().toLowerCase();
            var materialName = row.find("td:nth-child(2)").text().trim().toLowerCase();
            
            // Pang-anim na td na ngayon ang Supplier
            var supplierName = row.find("td:nth-child(6)").text().trim().toLowerCase();

            var materialMatch = (itemCode + " " + materialName).indexOf(materialValue) !== -1;
            var supplierMatch = supplierName.indexOf(supplierValue) !== -1;

            if (materialMatch && supplierMatch) {
                row.show();
            } else {
                row.hide();
            }

        });
    }


    /* =========================================
       QUICK ADD (EVENT DELEGATION)
    ========================================= */

    $(document).on('click', '.quick-add-btn', function(e) {

        e.preventDefault();

        var id = $(this).data("id");
        var name = $(this).data("name");
        var qty = $(this).data("qty");

        Swal.fire({
            title: "Add " + qty + " stocks?",
            text: 'Are you sure you want to add ' + qty + ' stocks to "' + name + '"?',
            icon: "question",
            showCancelButton: true,
            confirmButtonColor: "#198754",
            cancelButtonColor: "#6c757d",
            confirmButtonText: "Yes, add it!",
            cancelButtonText: "Cancel"
        }).then((result) => {

            if (result.isConfirmed) {
                window.location.href =
                    "quick_stock.php?id=" + id +
                    "&qty=" + qty +
                    "&action=in";
            }

        });

    });


    /* =========================================
       DELETE (EVENT DELEGATION)
    ========================================= */

    $(document).on('click', '.deleteBtn', function() {

        var id = $(this).data("id");

        Swal.fire({
            title: "Are you sure?",
            text: "This item will be deleted permanently!",
            icon: "warning",
            showCancelButton: true,
            confirmButtonColor: "#d33",
            cancelButtonColor: "#6c757d",
            confirmButtonText: "Yes, delete it!",
            cancelButtonText: "Cancel"
        }).then((result) => {

            if (result.isConfirmed) {

                $.ajax({

                    url: "delete_ajax.php",
                    type: "POST",
                    data: { id: id },

                    success: function(response) {

                        $("#row" + id).fadeOut(300, function() {
                            $(this).remove();
                        });

                        Swal.fire({
                            title: "Deleted!",
                            text: "Item has been removed.",
                            icon: "success",
                            confirmButtonColor: "#198754"
                        });

                    },

                    error: function() {
                        Swal.fire({
                            title: "Error!",
                            text: "Unable to delete item.",
                            icon: "error",
                            confirmButtonColor: "#d33"
                        });
                    }

                });

            }

        });

    });

    // Clean CSS Injection (Walang JS loop para hindi mawala ang form)
    function hideRogueElements(iframeDoc) {
        var style = iframeDoc.createElement("style");
        style.innerHTML = `
            .sidebar, .top-header, .footer, .navbar, .header { display: none !important; }
            [class*="toggle"], [class*="hamburger"], [class*="menu-btn"], [class*="sidebar-btn"], .navbar-toggler {
                display: none !important; 
                visibility: hidden !important;
            }
            body, html { background: #ffffff !important; margin: 0 !important; padding: 0 !important; overflow-x: hidden !important; }
            .main, .wrapper, .content-wrapper { margin-left: 0 !important; padding: 0 !important; width: 100% !important; background: #fff !important; }
            .content { padding: 24px !important; margin: 0 auto !important; max-width: 100% !important; }
            .content > .card-box:first-child { display: none !important; }
            .card-box { box-shadow: none !important; border: none !important; padding: 0 !important; background: transparent !important; }
            .form-card { padding: 0 !important; }
            ::-webkit-scrollbar { width: 8px; }
            ::-webkit-scrollbar-track { background: transparent; }
            ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        `;
        iframeDoc.head.appendChild(style);
    }

    /* =========================================
       OPEN STOCK MODAL (EVENT DELEGATION)
    ========================================= */
    let stockModalInstance = new bootstrap.Modal(document.getElementById('stockModal'));

    $(document).on('click', '.open-stock-modal', function() {
        var id = $(this).data("id");
        var iframe = document.getElementById("stockIframe");
        
        iframe.src = "stock.php?id=" + id;
        stockModalInstance.show();
    });

    $("#stockIframe").on("load", function() {
        try {
            hideRogueElements(this.contentDocument || this.contentWindow.document);
        } catch (e) {
            console.log("Iframe styling prevented: ", e);
        }
    });

    $('#stockModal').on('hidden.bs.modal', function () {
        refreshInventoryTable(); // PALITAN ANG RELOAD NG REFRESH
    });

    /* =========================================
       OPEN REORDER MODAL (EVENT DELEGATION)
    ========================================= */
    let reorderModalInstance = new bootstrap.Modal(document.getElementById('reorderModal'));

    $(document).on('click', '.open-reorder-modal', function() {
        var id = $(this).data("id");
        var iframe = document.getElementById("reorderIframe");
        
        iframe.src = "reorder.php?id=" + id;
        reorderModalInstance.show();
    });

    $("#reorderIframe").on("load", function() {
        try {
            hideRogueElements(this.contentDocument || this.contentWindow.document);
        } catch (e) {
            console.log("Iframe styling prevented: ", e);
        }
    });

    $('#reorderModal').on('hidden.bs.modal', function () {
        refreshInventoryTable(); // PALITAN ANG RELOAD NG REFRESH
    });

    /* =========================================
       OPEN DETAILS MODAL (EVENT DELEGATION)
    ========================================= */
    let detailsModalInstance = new bootstrap.Modal(document.getElementById('detailsModal'));

    $(document).on('click', '.open-details-modal', function() {
        var id = $(this).data("id");
        var iframe = document.getElementById("detailsIframe");
        
        iframe.src = "material_details.php?id=" + id;
        detailsModalInstance.show();
    });

    $("#detailsIframe").on("load", function() {
        try {
            hideRogueElements(this.contentDocument || this.contentWindow.document);
        } catch (e) {
            console.log("Iframe styling prevented: ", e);
        }
    });

    $('#detailsModal').on('hidden.bs.modal', function () {
        refreshInventoryTable(); // PALITAN ANG RELOAD NG REFRESH
    });

    /* =========================================
       OPEN EDIT MODAL (EVENT DELEGATION)
    ========================================= */
    let editModalInstance = new bootstrap.Modal(document.getElementById('editModal'));

    $(document).on('click', '.open-edit-modal', function() {
        var id = $(this).data("id");
        var iframe = document.getElementById("editIframe");
        
        iframe.src = "edit.php?id=" + id;
        editModalInstance.show();
    });

    $("#editIframe").on("load", function() {
        try {
            hideRogueElements(this.contentDocument || this.contentWindow.document);
        } catch (e) {
            console.log("Iframe styling prevented: ", e);
        }
    });

    $('#editModal').on('hidden.bs.modal', function () {
        refreshInventoryTable(); // PALITAN ANG RELOAD NG REFRESH
    });

    /* =========================================
       OPEN ADD MODAL (EVENT DELEGATION)
    ========================================= */
    let addModalInstance = new bootstrap.Modal(document.getElementById('addModal'));

    $(document).on('click', '.open-add-modal', function() {
        var iframe = document.getElementById("addIframe");
        
        iframe.src = "add.php";
        addModalInstance.show();
    });

    $("#addIframe").on("load", function() {
        try {
            hideRogueElements(this.contentDocument || this.contentWindow.document);
        } catch (e) {
            console.log("Iframe styling prevented: ", e);
        }
    });

    $('#addModal').on('hidden.bs.modal', function () {
        refreshInventoryTable(); // PALITAN ANG RELOAD NG REFRESH
    });

    /* =========================================
       OPEN CATEGORIES MODAL (BAGONG DAGDAG)
    ========================================= */
    let categoriesModalInstance = new bootstrap.Modal(document.getElementById('categoriesModal'));

    $(document).on('click', '.open-categories-modal', function() {
        var iframe = document.getElementById("categoriesIframe");
        
        iframe.src = "categories_manage.php";
        categoriesModalInstance.show();
    });

    $("#categoriesIframe").on("load", function() {
        try {
            hideRogueElements(this.contentDocument || this.contentWindow.document);
        } catch (e) {
            console.log("Iframe styling prevented: ", e);
        }
    });

    // I-reload ang buong page kapag nagsara ang Categories modal
    // Para mag-update yung dropdown sa Filter at Add Item
    $('#categoriesModal').on('hidden.bs.modal', function () {
        location.reload(); 
    });

});
</script>

</body>
</html>