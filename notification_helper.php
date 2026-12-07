<?php
/**
 * NOTIFICATION HELPER (with read/unread tracking + count-based re-trigger)
 * 
 * Tracks which notifications have been read by user.
 * Uses `notification_reads` table with `last_count` column.
 * 
 * Pag tumaas yung count (bagong low stock, bagong pending, etc.),
 * mag-re-reappear yung notification as UNREAD.
 */

if (!function_exists('buildNotifications')) {

    function buildNotifications($conn, $userRole, $userId) {

        $notifications = [];

        // =====================================
        // GET READ NOTIFICATIONS WITH LAST COUNT
        // =====================================

        $readData = [];

        $readStmt = $conn->prepare("
            SELECT notification_key, last_count
            FROM notification_reads
            WHERE user_id = ?
        ");

        if ($readStmt) {

            $readStmt->bind_param("i", $userId);
            $readStmt->execute();

            $readResult = $readStmt->get_result();

            while ($row = $readResult->fetch_assoc()) {
                $readData[$row['notification_key']] = (int)$row['last_count'];
            }

            $readStmt->close();
        }


        // =====================================
        // 1. LOW STOCK ALERT
        // =====================================

        $lowStockQuery = $conn->query("
            SELECT COUNT(*) AS total
            FROM inventory
            WHERE quantity < 10 AND quantity > 0
        ");

        $lowStock = (int)($lowStockQuery->fetch_assoc()['total'] ?? 0);

        if ($lowStock > 0) {

            $lastCount = $readData['low_stock'] ?? -1;
            $isRead = ($lowStock <= $lastCount);

            $notifications[] = [
                'type'    => 'low_stock',
                'key'     => 'low_stock',
                'icon'    => 'bi-exclamation-triangle-fill',
                'color'   => 'yellow',
                'title'   => 'Low Stock Alert',
                'message' => $lowStock . ' item' . ($lowStock > 1 ? 's are' : ' is') . ' running low on stock',
                'link'    => 'inventory.php?filter=lowstock',
                'count'   => $lowStock,
                'read'    => $isRead
            ];
        }


        // =====================================
        // 2. OUT OF STOCK ALERT
        // =====================================

        $outStockQuery = $conn->query("
            SELECT COUNT(*) AS total
            FROM inventory
            WHERE quantity = 0
        ");

        $outStock = (int)($outStockQuery->fetch_assoc()['total'] ?? 0);

        if ($outStock > 0) {

            $lastCount = $readData['out_of_stock'] ?? -1;
            $isRead = ($outStock <= $lastCount);

            $notifications[] = [
                'type'    => 'out_of_stock',
                'key'     => 'out_of_stock',
                'icon'    => 'bi-x-circle-fill',
                'color'   => 'red',
                'title'   => 'Out of Stock Alert',
                'message' => $outStock . ' item' . ($outStock > 1 ? 's are' : ' is') . ' out of stock',
                'link'    => 'inventory.php?filter=outofstock',
                'count'   => $outStock,
                'read'    => $isRead
            ];
        }


        // =====================================
        // 3. PENDING REORDER REQUESTS (ADMIN ONLY)
        // =====================================

        if ($userRole === 'admin') {

            $pendingReorderQuery = $conn->query("
                SELECT COUNT(*) AS total
                FROM reorder_requests
                WHERE status = 'Pending Approval'
            ");

            $pendingReorder = (int)($pendingReorderQuery->fetch_assoc()['total'] ?? 0);

            if ($pendingReorder > 0) {

                $lastCount = $readData['pending_reorder'] ?? -1;
                $isRead = ($pendingReorder <= $lastCount);

                $notifications[] = [
                    'type'    => 'pending_reorder',
                    'key'     => 'pending_reorder',
                    'icon'    => 'bi-hourglass-split',
                    'color'   => 'blue',
                    'title'   => 'Pending Reorder Requests',
                    'message' => $pendingReorder . ' reorder request' . ($pendingReorder > 1 ? 's are' : ' is') . ' waiting for your approval',
                    'link'    => 'reorder_requests.php',
                    'count'   => $pendingReorder,
                    'read'    => $isRead
                ];
            }
        }


        // =====================================
        // 4. SUPPLIER CONFIRMATION PENDING
        // =====================================

        if ($userRole === 'admin' || $userRole === 'staff') {

            $supplierConfirmQuery = $conn->query("
                SELECT COUNT(*) AS total
                FROM reorder_requests
                WHERE status = 'Approved'
            ");

            $supplierConfirm = (int)($supplierConfirmQuery->fetch_assoc()['total'] ?? 0);

            if ($supplierConfirm > 0) {

                $lastCount = $readData['supplier_confirm'] ?? -1;
                $isRead = ($supplierConfirm <= $lastCount);

                $notifications[] = [
                    'type'    => 'supplier_confirm',
                    'key'     => 'supplier_confirm',
                    'icon'    => 'bi-truck',
                    'color'   => 'purple',
                    'title'   => 'Awaiting Supplier Confirmation',
                    'message' => $supplierConfirm . ' approved request' . ($supplierConfirm > 1 ? 's are' : ' is') . ' pending supplier response',
                    'link'    => 'reorder_requests.php',
                    'count'   => $supplierConfirm,
                    'read'    => $isRead
                ];
            }
        }
        // =====================================
        // 5. SUPPLIER CONFIRMED — READY FOR STOCK IN
        // =====================================

        if ($userRole === 'admin' || $userRole === 'staff') {

            $readyForStockInQuery = $conn->query("
                SELECT COUNT(*) AS total
                FROM reorder_requests
                WHERE status = 'Supplier Confirmed'
                  AND delivery_status = 'Pending'
            ");

            $readyForStockIn = (int)($readyForStockInQuery->fetch_assoc()['total'] ?? 0);

            if ($readyForStockIn > 0) {

                $lastCount = $readData['ready_for_stock'] ?? -1;
                $isRead = ($readyForStockIn <= $lastCount);

                $notifications[] = [
                    'type'    => 'ready_for_stock',
                    'key'     => 'ready_for_stock',
                    'icon'    => 'bi-box-arrow-in-down',
                    'color'   => 'green',
                    'title'   => 'Ready for Stock In',
                    'message' => $readyForStockIn . ' supplier-confirmed reorder' . ($readyForStockIn > 1 ? 's are' : ' is') . ' ready to receive',
                    'link'    => 'reorder_requests.php',
                    'count'   => $readyForStockIn,
                    'read'    => $isRead
                ];
            }
        }

        return $notifications;
    }
}
      


if (!function_exists('renderNotificationBell')) {

    function renderNotificationBell($conn, $userRole, $userId) {

        $notifications = buildNotifications($conn, $userRole, $userId);


        // =====================================
        // COUNT UNREAD ONLY
        // =====================================

        $unreadCount = 0;

        foreach ($notifications as $notif) {
            if (empty($notif['read'])) {
                $unreadCount++;
            }
        }


        ob_start();

        ?>

        <div class="notification-wrapper">

            <button type="button"
                    class="notification-bell"
                    id="notificationBell"
                    aria-label="Notifications">

                <i class="bi bi-bell-fill"></i>

                <?php if ($unreadCount > 0): ?>
                    <span class="notification-badge">
                        <?= $unreadCount ?>
                    </span>
                <?php endif; ?>

            </button>


            <div class="notification-dropdown" id="notificationDropdown">

                <div class="notification-header">
                    <span>Notifications</span>
                    <?php if ($unreadCount > 0): ?>
                        <span class="notification-count">
                            <?= $unreadCount ?>
                        </span>
                    <?php endif; ?>
                </div>

                <div class="notification-body">

                    <?php if (empty($notifications)): ?>

                        <div class="notification-empty">
                            <i class="bi bi-bell-slash"></i>
                            <p>No notifications</p>
                        </div>

                    <?php else: ?>

                        <?php foreach ($notifications as $notif): ?>

                            <a href="<?= htmlspecialchars($notif['link']) ?>"
                               class="notification-item <?= !empty($notif['read']) ? 'notification-read' : '' ?>"
                               data-key="<?= htmlspecialchars($notif['key']) ?>"
                               data-count="<?= (int)$notif['count'] ?>">

                                <div class="notification-icon notification-<?= htmlspecialchars($notif['color']) ?>">
                                    <i class="bi <?= htmlspecialchars($notif['icon']) ?>"></i>
                                </div>

                                <div class="notification-content">
                                    <div class="notification-title">
                                        <?= htmlspecialchars($notif['title']) ?>
                                    </div>
                                    <div class="notification-message">
                                        <?= htmlspecialchars($notif['message']) ?>
                                    </div>
                                </div>

                                <?php if (empty($notif['read'])): ?>
                                    <span class="notification-dot"></span>
                                <?php endif; ?>

                                <i class="bi bi-chevron-right notification-arrow"></i>

                            </a>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>

            </div>

        </div>

        <?php

        return ob_get_clean();
    }
}
?>