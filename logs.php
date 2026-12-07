<?php
session_start();
include "config.php";
include "notification_helper.php"; // IDINAGDAG PARA SA NOTIFICATION BELL

if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

if ($_SESSION['role'] != 'admin') {
    header("Location: dashboard.php");
    exit();
}

$userRole = $_SESSION['role'] ?? 'staff';
$userName = $_SESSION['user'] ?? 'User';
$userId = $_SESSION['user_id'] ?? 0; // IDINAGDAG PARA SA NOTIFICATION BELL

$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';
$userFilter = isset($_GET['user']) ? $_GET['user'] : 'all';
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

$where = "";

$actionFilters = [
    'login' => 'User Login',
    'logout' => 'User Logout',
    'stockin' => 'Stock In',
    'stockout' => 'Stock Out',
    'defect' => 'Defect',
    'add' => 'Add Material',
    'edit' => 'Edit Material',
    'delete' => 'Delete Item',
    'adjustment' => 'Stock Adjustment',
    'reorder_request' => 'Reorder Request',
    'reorder_approved' => 'Reorder Approved',
    'reorder_rejected' => 'Reorder Rejected',
    'supplier_confirmed' => 'Supplier Confirmed',
    'supplier_added' => 'Supplier Added',
    'password_changed' => 'Password Changed'
];

if (isset($actionFilters[$filter])) {
    $selectedAction = $conn->real_escape_string($actionFilters[$filter]);
    $where .= " WHERE action = '$selectedAction'";
}

if ($userFilter != 'all') {
    $userFilter = $conn->real_escape_string($userFilter);
    $where .= ($where ? " AND" : " WHERE") . " username = '$userFilter'";
}

if (!empty($search)) {
    $search = $conn->real_escape_string($search);
    $where .= ($where ? " AND" : " WHERE") .
        " (material_name LIKE '%$search%' OR username LIKE '%$search%' OR details LIKE '%$search%')";
}

$logsResult = $conn->query(
    "SELECT * FROM activity_logs $where ORDER BY created_at DESC LIMIT 500"
);

$usersResult = $conn->query("SELECT username FROM users ORDER BY username");

$users = [];
while ($row = $usersResult->fetch_assoc()) {
    $users[] = $row['username'];
}

/* =====================================
   ACTION BADGE FUNCTION
===================================== */

function getActionBadge($action) {

    $actions = [
        // LOGIN / LOGOUT
        'User Login' => ['class' => 'action-login', 'icon' => 'bi-box-arrow-in-right'],
        'User Logout' => ['class' => 'action-logout', 'icon' => 'bi-box-arrow-right'],
        
        // INVENTORY
        'Stock In' => ['class' => 'action-stock-in', 'icon' => 'bi-arrow-down-circle'],
        'Stock Out' => ['class' => 'action-stock-out', 'icon' => 'bi-arrow-up-circle'],
        'Stock Adjustment' => ['class' => 'action-stock-adjustment', 'icon' => 'bi-arrow-left-right'],
        'Defect' => ['class' => 'action-defect', 'icon' => 'bi-exclamation-triangle'],
        'Add Material' => ['class' => 'action-add-material', 'icon' => 'bi-plus-circle'],
        'Edit Material' => ['class' => 'action-edit-material', 'icon' => 'bi-pencil-square'],
        'Delete Item' => ['class' => 'action-delete-item', 'icon' => 'bi-trash'],
        
        // REORDER
        'Reorder Request' => ['class' => 'action-reorder-request', 'icon' => 'bi-arrow-repeat'],
        'Reorder Approved' => ['class' => 'action-reorder-approved', 'icon' => 'bi-check-circle'],
        'Reorder Rejected' => ['class' => 'action-reorder-rejected', 'icon' => 'bi-x-circle'],
        
        // SUPPLIER
        'Supplier Confirmed' => ['class' => 'action-supplier-confirmed', 'icon' => 'bi-truck'],
        'Supplier Added' => ['class' => 'action-supplier-added', 'icon' => 'bi-truck'],
        'Supplier Updated' => ['class' => 'action-supplier-updated', 'icon' => 'bi-pencil-square'],
        'Supplier Deleted' => ['class' => 'action-supplier-deleted', 'icon' => 'bi-trash'],
        
        // CATEGORY
        'Category Added' => ['class' => 'action-category-added', 'icon' => 'bi-plus-square'],
        'Category Updated' => ['class' => 'action-category-updated', 'icon' => 'bi-pencil-square'],
        'Category Deleted' => ['class' => 'action-category-deleted', 'icon' => 'bi-trash'],
        
        // OTHERS
        'Password Changed' => ['class' => 'action-password-changed', 'icon' => 'bi-shield-lock']
    ];

    $badge = $actions[$action] ?? [
        'class' => 'action-unknown',
        'icon' => 'bi-record-circle'
    ];

    return '<span class="action-badge ' .
        $badge['class'] . '">' .
        '<i class="bi ' . $badge['icon'] . '"></i> ' .
        htmlspecialchars($action, ENT_QUOTES, 'UTF-8') .
        '</span>';
}

?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Activity Logs</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="style.css?v=<?= time() ?>">
</head>

<body>

<aside class="sidebar">

    <div class="brand">
        <div class="brand-icon">
            <i class="bi bi-tools"></i>
        </div>
        <div class="brand-title">HM HARDWARE WAREHOUSE</div>
        <div class="brand-subtitle">INVENTORY SYSTEM</div>
    </div>

    <div class="sidebar-menu">
        <a href="dashboard.php"><i class="bi bi-house-fill"></i><span>Dashboard</span></a>
        <a href="inventory.php"><i class="bi bi-box-fill"></i><span>Inventory</span></a>
        <a href="reorder_requests.php"><i class="bi bi-arrow-repeat"></i><span>Reorder Requests</span></a>
        <?php if ($userRole == 'admin'): ?>
            <a href="supplier.php"><i class="bi bi-truck"></i><span>Supplier Management</span></a>
        <?php endif; ?>
        <a href="reports.php"><i class="bi bi-bar-chart-fill"></i><span>Reports</span></a>
        <?php if ($userRole == 'admin'): ?>
            <a href="logs.php" class="active"><i class="bi bi-clock-history"></i><span>Logs</span></a>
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
            <?= renderNotificationBell($conn, $userRole, $userId) ?>
            <div class="profile">
                <div class="profile-icon"><i class="bi bi-person-fill"></i></div>
                <div>
                    <div class="profile-name"><?= htmlspecialchars(ucfirst($userName), ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="profile-role"><?= htmlspecialchars(ucfirst($userRole), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <i class="bi bi-chevron-down"></i>
            </div>
        </div>
    </header>

    <section class="content">

        <div class="card-box">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h2 class="page-title"><i class="bi bi-clock-history"></i> Activity Logs</h2>
                    <p class="page-subtitle">Audit trail of all user actions in the system</p>
                </div>
                <a href="dashboard.php" class="back-btn"><i class="bi bi-arrow-left"></i> Back to Dashboard</a>
            </div>
        </div>

        <div class="card-box">
            <div class="filter-section">
                <form method="GET" class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label fw-bold small">Action</label>
                        <select name="filter" class="form-select form-select-sm">
                            <option value="all" <?= $filter == 'all' ? 'selected' : '' ?>>All Actions</option>
                            <option value="login" <?= $filter == 'login' ? 'selected' : '' ?>>User Login</option>
                            <option value="logout" <?= $filter == 'logout' ? 'selected' : '' ?>>User Logout</option>
                            <option value="add" <?= $filter == 'add' ? 'selected' : '' ?>>Add Material</option>
                            <option value="stockin" <?= $filter == 'stockin' ? 'selected' : '' ?>>Stock In</option>
                            <option value="stockout" <?= $filter == 'stockout' ? 'selected' : '' ?>>Stock Out</option>
                            <option value="defect" <?= $filter == 'defect' ? 'selected' : '' ?>>Defect</option>
                            <option value="edit" <?= $filter == 'edit' ? 'selected' : '' ?>>Edit Material</option>
                            <option value="delete" <?= $filter == 'delete' ? 'selected' : '' ?>>Delete Item</option>
                            <option value="adjustment" <?= $filter == 'adjustment' ? 'selected' : '' ?>>Stock Adjustment</option>
                            <option value="reorder_request" <?= $filter == 'reorder_request' ? 'selected' : '' ?>>Reorder Request</option>
                            <option value="reorder_approved" <?= $filter == 'reorder_approved' ? 'selected' : '' ?>>Reorder Approved</option>
                            <option value="reorder_rejected" <?= $filter == 'reorder_rejected' ? 'selected' : '' ?>>Reorder Rejected</option>
                            <option value="supplier_confirmed" <?= $filter == 'supplier_confirmed' ? 'selected' : '' ?>>Supplier Confirmed</option>
                            <option value="supplier_added" <?= $filter == 'supplier_added' ? 'selected' : '' ?>>Supplier Added</option>
                            <option value="password_changed" <?= $filter == 'password_changed' ? 'selected' : '' ?>>Password Changed</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold small">User</label>
                        <select name="user" class="form-select form-select-sm">
                            <option value="all" <?= $userFilter == 'all' ? 'selected' : '' ?>>All Users</option>
                            <?php foreach ($users as $u): ?>
                                <option value="<?= htmlspecialchars($u, ENT_QUOTES, 'UTF-8') ?>" <?= $userFilter == $u ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($u, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold small">Search</label>
                        <input type="text" name="search" class="form-control form-control-sm" placeholder="Material or details..." value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-funnel"></i> Apply Filters</button>
                    </div>
                </form>
            </div>

            <div class="mt-3 d-flex gap-2">
                <a href="logs.php" class="btn btn-outline-primary btn-sm"><i class="bi bi-arrow-clockwise"></i> Refresh</a>
                <a href="#" onclick="exportLogs(); return false;" class="btn btn-export btn-sm"><i class="bi bi-download"></i> Export CSV</a>
            </div>
        </div>

        <div class="card-box">
            <div class="table-responsive">
                <table class="table-modern">
                    <thead>
                        <tr>
                            <th style="width:160px;">Date &amp; Time</th>
                            <th style="width:100px;">User</th>
                            <th style="width:180px;">Action</th>
                            <th style="width:150px;">Subject</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($logsResult && $logsResult->num_rows > 0): ?>
                            <?php while ($row = $logsResult->fetch_assoc()): ?>
                                <tr>
                                    <td><?= date('M d, Y h:i A', strtotime($row['created_at'])) ?></td>
                                    <td><span class="badge bg-dark"><?= htmlspecialchars($row['username'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <td><?= getActionBadge($row['action']) ?></td>
                                    <td>
                                        <?= !empty($row['material_name'])
                                            ? '<strong>' . htmlspecialchars($row['material_name'], ENT_QUOTES, 'UTF-8') . '</strong>'
                                            : '<span class="text-muted">—</span>' ?>
                                    </td>
                                    <td style="max-width:300px;"><small class="text-muted"><?= htmlspecialchars($row['details'] ?? '—', ENT_QUOTES, 'UTF-8') ?></small></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5">
                                    <div class="empty-state">
                                        <i class="bi bi-inbox"></i>
                                        <h6 class="mt-2">No activity logs found</h6>
                                        <p class="text-muted">Actions will appear here as users interact with the system.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <footer class="footer">© 2026 HM Hardware Warehouse Inventory System. All rights reserved.</footer>

    </section>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
function exportLogs() {
    window.location.href = 'export_logs.php';
}
</script>

<!-- =========================================
     NOTIFICATION BELL SCRIPT
========================================= -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const bell = document.getElementById('notificationBell');
    const notifDropdown = document.getElementById('notificationDropdown');

    if (bell && notifDropdown) {
        bell.addEventListener('click', function(e) {
            e.stopPropagation();
            notifDropdown.classList.toggle('show');
        });
    }

    document.addEventListener('click', function(e) {
        if (bell && notifDropdown && !notifDropdown.contains(e.target) && !bell.contains(e.target)) {
            notifDropdown.classList.remove('show');
        }
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            if (notifDropdown) notifDropdown.classList.remove('show');
        }
    });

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

            fetch('mark_read.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'key=' + encodeURIComponent(key) + '&count=' + encodeURIComponent(count)
            }).catch(function() {});
        });
    });
});
</script>

</body>
</html>