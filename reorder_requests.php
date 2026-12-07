<?php

session_start();

include "config.php";
include "log_helper.php";
include "notification_helper.php"; // IDINAGDAG PARA SA NOTIFICATION BELL

/*
|--------------------------------------------------------------------------
| LOGIN CHECK
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION['user'])) {

    header("Location: login.php");
    exit();

}

$user_id = $_SESSION['user_id'] ?? 0;
$userName = $_SESSION['user'] ?? 'User';
$userRole = $_SESSION['role'] ?? 'staff';


/*
|--------------------------------------------------------------------------
| MESSAGE
|--------------------------------------------------------------------------
*/

$message = '';
$messageType = '';


/*
|--------------------------------------------------------------------------
| ADMIN APPROVAL / REJECTION
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';
    $requestId = (int)($_POST['request_id'] ?? 0);


    /*
    |--------------------------------------------------------------------------
    | ADMIN APPROVE / REJECT
    |--------------------------------------------------------------------------
    */

    if (
        $userRole === 'admin' &&
        (
            $action === 'approve' ||
            $action === 'reject'
        )
    ) {

        $adminRemarks =
            trim($_POST['admin_remarks'] ?? '');


        /*
        |--------------------------------------------------------------------------
        | VALIDATE REQUEST
        |--------------------------------------------------------------------------
        */

        if ($requestId <= 0) {

            $message =
                "Invalid reorder request.";

            $messageType = "danger";

        } else {

            /*
            |--------------------------------------------------------------------------
            | GET CURRENT REQUEST
            |--------------------------------------------------------------------------
            */

            $checkStmt = $conn->prepare("
                SELECT
                    id,
                    status
                FROM reorder_requests
                WHERE id = ?
                LIMIT 1
            ");

            $checkStmt->bind_param(
                "i",
                $requestId
            );

            $checkStmt->execute();

            $checkResult =
                $checkStmt->get_result();


            if ($checkResult->num_rows === 0) {

                $message =
                    "Reorder request not found.";

                $messageType = "danger";

            } else {

                $request =
                    $checkResult->fetch_assoc();


                /*
                |--------------------------------------------------------------------------
                | ONLY PENDING REQUESTS CAN BE PROCESSED
                |--------------------------------------------------------------------------
                */

                if (
                    $request['status']
                    !== 'Pending Approval'
                ) {

                    $message =
                        "This reorder request has already been processed.";

                    $messageType = "warning";

                } else {


                    /*
                    |--------------------------------------------------------------------------
                    | APPROVE
                    |--------------------------------------------------------------------------
                    */

                    if ($action === 'approve') {

                        $newStatus = 'Approved';


                        $updateStmt = $conn->prepare("
                            UPDATE reorder_requests
                            SET
                                status = ?,
                                approved_by = ?,
                                approved_at = NOW(),
                                admin_remarks = ?
                            WHERE id = ?
                              AND status = 'Pending Approval'
                        ");

                        $updateStmt->bind_param(
                            "sisi",
                            $newStatus,
                            $user_id,
                            $adminRemarks,
                            $requestId
                        );


                        if ($updateStmt->execute()) {

                            // ==========================================
                            // LOG ADMIN APPROVAL
                            // ==========================================

                            $requestMaterial = 'Unknown Material';

                            $materialStmt = $conn->prepare("
                                SELECT material_name
                                FROM reorder_requests
                                WHERE id = ?
                                LIMIT 1
                            ");

                            $materialStmt->bind_param(
                                "i",
                                $requestId
                            );

                            $materialStmt->execute();

                            $materialResult =
                                $materialStmt->get_result();

                            if ($materialResult->num_rows > 0) {

                                $requestMaterial =
                                    $materialResult
                                        ->fetch_assoc()['material_name'];
                            }

                            $materialStmt->close();

                            logActivity(
                                $conn,
                                'Reorder Approved',
                                $requestMaterial,
                                "Admin approved Reorder Request #$requestId."
                                . (
                                    $adminRemarks !== ''
                                        ? " Admin remarks: $adminRemarks"
                                        : ""
                                )
                            );

                            $message =
                                "Reorder request #"
                                . $requestId
                                . " has been approved.";

                            $messageType = "success";

                        } else {

                            $message =
                                "Failed to approve reorder request: "
                                . $updateStmt->error;

                            $messageType = "danger";
                        }


                        $updateStmt->close();

                    }


                    /*
                    |--------------------------------------------------------------------------
                    | REJECT
                    |--------------------------------------------------------------------------
                    */

                    elseif ($action === 'reject') {

    if ($adminRemarks === '') {

        $message =
            "Please provide a reason before rejecting the request.";

        $messageType = "warning";

    } else {

        $newStatus = 'Rejected';

        $deliveryStatus = 'Failed';


        $updateStmt = $conn->prepare("
            UPDATE reorder_requests
            SET
                status = ?,
                approved_by = ?,
                approved_at = NOW(),
                admin_remarks = ?,
                delivery_status = ?
            WHERE id = ?
              AND status = 'Pending Approval'
        ");

        $updateStmt->bind_param(
            "sissi",
            $newStatus,
            $user_id,
            $adminRemarks,
            $deliveryStatus,
            $requestId
        );

                            if ($updateStmt->execute()) {

                                // ==========================================
                                // LOG ADMIN REJECTION
                                // ==========================================

                                $requestMaterial = 'Unknown Material';

                                $materialStmt = $conn->prepare("
                                    SELECT material_name
                                    FROM reorder_requests
                                    WHERE id = ?
                                    LIMIT 1
                                ");

                                $materialStmt->bind_param(
                                    "i",
                                    $requestId
                                );

                                $materialStmt->execute();

                                $materialResult =
                                    $materialStmt->get_result();

                                if ($materialResult->num_rows > 0) {

                                    $requestMaterial =
                                        $materialResult
                                            ->fetch_assoc()['material_name'];
                                }

                                $materialStmt->close();

                                logActivity(
                                    $conn,
                                    'Reorder Rejected',
                                    $requestMaterial,
                                    "Admin rejected Reorder Request #$requestId. "
                                    . "Reason: $adminRemarks"
                                );

                                $message =
                                    "Reorder request #"
                                    . $requestId
                                    . " has been rejected.";

                                $messageType = "success";

                            } else {

                                $message =
                                    "Failed to reject reorder request: "
                                    . $updateStmt->error;

                                $messageType = "danger";
                            }


                            $updateStmt->close();
                        }
                    }
                }
            }


            $checkStmt->close();
        }
    }


    /*
    |--------------------------------------------------------------------------
    | STAFF - SUPPLIER CONFIRMATION
    |--------------------------------------------------------------------------
    */

    // BINAGO: Pinayagan na rin ang Admin na mag-confirm ng supplier response
    elseif (
        ($userRole === 'staff' || $userRole === 'admin') &&
        (
            $action === 'supplier_confirmed' ||
            $action === 'supplier_rejected'
        )
    ) {

        $supplierRemarks =
            trim($_POST['supplier_remarks'] ?? '');


        /*
        |--------------------------------------------------------------------------
        | VALIDATE
        |--------------------------------------------------------------------------
        */

        if ($requestId <= 0) {

            $message =
                "Invalid reorder request.";

            $messageType = "danger";

        } elseif ($supplierRemarks === '') {

            $message =
                "Please enter the supplier's response.";

            $messageType = "warning";

        } else {


            /*
            |--------------------------------------------------------------------------
            | GET CURRENT REQUEST
            |--------------------------------------------------------------------------
            */

            $checkStmt = $conn->prepare("
                SELECT
                    id,
                    status,
                    supplier_status
                FROM reorder_requests
                WHERE id = ?
                LIMIT 1
            ");

            $checkStmt->bind_param(
                "i",
                $requestId
            );

            $checkStmt->execute();

            $checkResult =
                $checkStmt->get_result();


            if ($checkResult->num_rows === 0) {

                $message =
                    "Reorder request not found.";

                $messageType = "danger";

            } else {

                $request =
                    $checkResult->fetch_assoc();


                /*
                |--------------------------------------------------------------------------
                | ONLY APPROVED REQUESTS
                |--------------------------------------------------------------------------
                */

                if (
                    $request['status']
                    !== 'Approved'
                ) {

                    $message =
                        "Only approved reorder requests can receive supplier confirmation.";

                    $messageType = "warning";

                } else {


                    /*
                    |--------------------------------------------------------------------------
                    | SUPPLIER CONFIRMED
                    |--------------------------------------------------------------------------
                    */

                    if (
                        $action === 'supplier_confirmed'
                    ) {

                        $newStatus =
                            'Supplier Confirmed';

                        $supplierStatus =
                            'Confirmed';

                        $deliveryStatus =
                            'Pending';

                    }


                    /*
|--------------------------------------------------------------------------
| SUPPLIER REJECTED
|--------------------------------------------------------------------------
*/

else {

    $newStatus =
        'Supplier Rejected';

    $supplierStatus =
        'Rejected';

    $deliveryStatus =
        'Failed';
}


                    /*
                    |--------------------------------------------------------------------------
                    | SAVE SUPPLIER RESPONSE
                    |--------------------------------------------------------------------------
                    */

                    $updateStmt = $conn->prepare("
                        UPDATE reorder_requests
                        SET
                            status = ?,
                            supplier_status = ?,
                            supplier_confirmed_at = NOW(),
                            supplier_remarks = ?,
                            delivery_status = ?
                        WHERE id = ?
                          AND status = 'Approved'
                    ");

                    $updateStmt->bind_param(
                        "ssssi",
                        $newStatus,
                        $supplierStatus,
                        $supplierRemarks,
                        $deliveryStatus,
                        $requestId
                    );


                    if ($updateStmt->execute()) {

                        // ==========================================
                        // LOG STAFF SUPPLIER ACTION
                        // ==========================================

                        $requestMaterial = 'Unknown Material';

                        $materialStmt = $conn->prepare("
                            SELECT material_name
                            FROM reorder_requests
                            WHERE id = ?
                            LIMIT 1
                        ");

                        $materialStmt->bind_param(
                            "i",
                            $requestId
                        );

                        $materialStmt->execute();

                        $materialResult =
                            $materialStmt->get_result();

                        if ($materialResult->num_rows > 0) {

                            $requestMaterial =
                                $materialResult
                                    ->fetch_assoc()['material_name'];
                        }

                        $materialStmt->close();


                        if (
                            $action === 'supplier_confirmed'
                        ) {

                            logActivity(
                                $conn,
                                'Supplier Confirmed',
                                $requestMaterial,
                                ucfirst($userRole) . " confirmed supplier response for Reorder Request #$requestId. "
                                . "Supplier remarks: $supplierRemarks"
                            );

                            $message =
                                "Supplier confirmation recorded. Request is now ready for delivery.";

                        } else {

                            logActivity(
                                $conn,
                                'Supplier Rejected',
                                $requestMaterial,
                                ucfirst($userRole) . " recorded supplier rejection for Reorder Request #$requestId. "
                                . "Reason: $supplierRemarks"
                            );

                            $message =
                                "Supplier rejection recorded.";

                        }

                        $messageType = "success";

                    } else {

                        $message =
                            "Failed to save supplier response: "
                            . $updateStmt->error;

                        $messageType = "danger";
                    }


                    $updateStmt->close();
                }
            }


            $checkStmt->close();
        }
    }


    /*
    |--------------------------------------------------------------------------
    | INVALID ACTION
    |--------------------------------------------------------------------------
    */

    else {

        $message =
            "Invalid action or you do not have permission.";

        $messageType = "danger";
    }
}


/*
|--------------------------------------------------------------------------
| GET REORDER REQUESTS
|--------------------------------------------------------------------------
*/
/*
|--------------------------------------------------------------------------
| AUTO-APPROVE ADMIN REQUESTS
|--------------------------------------------------------------------------
| Kapag ang nag-request ay admin, awtomatikong i-approve ang status
| para dumiretso na sa Supplier Confirmation.
*/

$conn->query("
    UPDATE reorder_requests rr
    INNER JOIN users u ON rr.requested_by = u.id
    SET 
        rr.status = 'Approved',
        rr.approved_by = u.id,
        rr.approved_at = NOW(),
        rr.admin_remarks = COALESCE(NULLIF(rr.admin_remarks, ''), 'Auto-approved (Requested by Admin)')
    WHERE rr.status = 'Pending Approval'
      AND u.role = 'admin'
");

/*
|--------------------------------------------------------------------------
| GET REORDER REQUESTS
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        rr.id,
        rr.inventory_id,
        rr.material_name,
        rr.current_stock,
        rr.requested_quantity,
        rr.reason,
        rr.requested_at,
        rr.status,
        rr.supplier_status,
        rr.supplier_remarks,
        rr.delivery_status,
        rr.admin_remarks,
        rr.approved_at,
        rr.supplier_confirmed_at,

        s.supplier_name,

        CONCAT(
            COALESCE(u.firstname, ''),
            ' ',
            COALESCE(u.lastname, '')
        ) AS requested_by_name,

        u.username AS requested_by_username

    FROM reorder_requests rr

    LEFT JOIN suppliers s
        ON rr.supplier_id = s.id

    LEFT JOIN users u
        ON rr.requested_by = u.id

    ORDER BY rr.requested_at DESC
";


$result = $conn->query($sql);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Reorder Requests</title>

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

    <!-- JQUERY -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

    <!-- SWEETALERT -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

</head>


<body class="reorder-requests-page">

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

        <a href="inventory.php">
            <i class="bi bi-box-fill"></i>
            <span>Inventory</span>
        </a>

        <a href="reorder_requests.php" class="active">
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

            <!-- BAGONG DAGDAG: NOTIFICATION BELL -->
            <?= renderNotificationBell($conn, $userRole, $user_id) ?>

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


    <!-- CONTENT -->
    <section class="content">


        <!-- PAGE HEADER -->
        <div class="card-box">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

                <div>

                    <h2 class="page-title">
                        <i class="bi bi-arrow-repeat"></i>
                        Reorder Requests
                    </h2>

                    <p class="page-subtitle">
                        View and manage inventory reorder requests
                    </p>

                </div>

                <div>

                    <a href="dashboard.php" class="back-btn">
                        <i class="bi bi-arrow-left"></i>
                        Back to Dashboard
                    </a>

                </div>

            </div>

        </div>


        <!-- MESSAGE -->
        <?php if ($message !== ''): ?>

            <div class="alert alert-<?= htmlspecialchars($messageType) ?> alert-dismissible fade show"
                 role="alert">

                <i class="bi bi-info-circle-fill me-2"></i>

                <?= htmlspecialchars($message) ?>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="alert"></button>

            </div>

        <?php endif; ?>


        <!-- REQUEST LIST -->
        <div class="card-box">

            <?php if ($result && $result->num_rows > 0): ?>

                <div class="table-responsive">

                    <table class="table-modern">

                        <thead>
                            <tr>

                                <th>#</th>
                                <th>Material</th>
                                <th>Stock</th>
                                <th>Requested</th>
                                <th>Supplier</th>
                                <th>Requested By</th>
                                <th>Date</th>
                                <th>Status</th>

                                <?php if ($userRole === 'admin' || $userRole === 'staff'): ?>
                                    <th>Action</th>
                                <?php endif; ?>

                            </tr>
                        </thead>

                        <tbody>

                        <?php while ($row = $result->fetch_assoc()): ?>

                            <?php

                            /*
                            |--------------------------------------------------------------------------
                            | REQUESTED BY
                            |--------------------------------------------------------------------------
                            */

                            $requestedBy =
                                trim($row['requested_by_name']);

                            if ($requestedBy === '') {

                                $requestedBy =
                                    $row['requested_by_username']
                                    ?? 'Unknown';
                            }


                            /*
                            |--------------------------------------------------------------------------
                            | STATUS BADGE
                            |--------------------------------------------------------------------------
                            */

                            $statusBadge = 'badge-lowstock';

if ($row['status'] === 'Approved') {
    $statusBadge = 'badge-instock';
} elseif ($row['status'] === 'Rejected') {
    $statusBadge = 'badge-outofstock';
} elseif ($row['status'] === 'Supplier Confirmed') {
    $statusBadge = 'badge-instock';
} elseif ($row['status'] === 'Supplier Rejected') {
    $statusBadge = 'badge-outofstock';
} elseif ($row['status'] === 'Completed') {
    $statusBadge = 'badge-instock';
} elseif ($row['status'] === 'Pending Approval') {
    $statusBadge = 'badge-lowstock';
}
                            ?>


                            <tr>

                                <!-- ID -->
                                <td>
                                    <strong>#<?= (int)$row['id'] ?></strong>
                                </td>


                                <!-- MATERIAL -->
<td>

    <strong>
        <?= htmlspecialchars($row['material_name']) ?>
    </strong>

</td>


                                <!-- CURRENT STOCK -->
                                <td>
                                    <?= (int)$row['current_stock'] ?>
                                </td>


                                <!-- REQUESTED -->
                                <td>
                                    <span class="reorder-requested-qty">
                                        <?= (int)$row['requested_quantity'] ?>
                                    </span>
                                </td>


                                <!-- SUPPLIER -->
                                <td>
                                    <?= htmlspecialchars($row['supplier_name'] ?? 'N/A') ?>
                                </td>


                                <!-- REQUESTED BY -->
                                <td>
                                    <?= htmlspecialchars($requestedBy) ?>
                                </td>


                                <!-- DATE -->
                                <td class="reorder-date-cell text-center">
                                    <div style="font-size: 12px; font-weight: 600; color: #1a2332;">
                                        <?= date('M d', strtotime($row['requested_at'])) ?>
                                    </div>
                                    <div style="font-size: 10px; color: #64748b;">
                                        <?= date('h:i A', strtotime($row['requested_at'])) ?>
                                    </div>
                                </td>


                                <!-- STATUS -->
                                <td>
                                    <span class="badge-modern <?= $statusBadge ?>">
                                        <?= htmlspecialchars($row['status']) ?>
                                    </span>
                                </td>


                                <!-- ACTION -->
                                <?php if ($userRole === 'admin' || $userRole === 'staff'): ?>

                                    <td>

                                        <?php if ($row['status'] === 'Pending Approval'): ?>

                                            <?php if ($userRole === 'admin'): ?>

                                                <form method="POST" class="reorder-action-form">

                                                    <input type="hidden"
                                                           name="request_id"
                                                           value="<?= (int)$row['id'] ?>">

                                                    <input type="text"
                                                           name="admin_remarks"
                                                           class="form-control form-control-sm reorder-remarks-input"
                                                           placeholder="Remarks">

                                                    <div class="reorder-action-buttons">

                                                        <button type="submit"
                                                                name="action"
                                                                value="approve"
                                                                class="btn btn-success inventory-main-btn"
                                                                title="Approve">

                                                            <i class="bi bi-check-circle"></i>
                                                            <span>Approve</span>

                                                        </button>

                                                        <button type="submit"
                                                                name="action"
                                                                value="reject"
                                                                class="btn btn-danger inventory-main-btn"
                                                                title="Reject"
                                                                onclick="this.form.querySelector('[name=admin_remarks]').required=true;">

                                                            <i class="bi bi-x-circle"></i>
                                                            <span>Reject</span>

                                                        </button>

                                                    </div>

                                                </form>

                                            <?php else: ?>

                                                <span class="badge-modern reorder-badge-waiting">
                                                    Waiting for Admin
                                                </span>

                                            <?php endif; ?>

                                        <?php elseif ($row['status'] === 'Approved'): ?>

                                            <!-- BINAGO: Pinayagan na rin ang Admin na makita ito -->
                                            <form method="POST" class="reorder-action-form">

                                                <input type="hidden"
                                                       name="request_id"
                                                       value="<?= (int)$row['id'] ?>">

                                                <input type="text"
                                                       name="supplier_remarks"
                                                       class="form-control form-control-sm"
                                                       placeholder="Supplier response"
                                                       required>

                                                <div class="d-flex gap-1">

                                                    <button type="submit"
                                                            name="action"
                                                            value="supplier_confirmed"
                                                            class="btn btn-success btn-sm">

                                                        <i class="bi bi-check-circle"></i>
                                                        Confirmed

                                                    </button>

                                                    <button type="submit"
                                                            name="action"
                                                            value="supplier_rejected"
                                                            class="btn btn-danger btn-sm">

                                                        <i class="bi bi-x-circle"></i>
                                                        Rejected

                                                    </button>

                                                </div>

                                            </form>

                                        <?php elseif ($row['status'] === 'Supplier Confirmed'): ?>

                                            <!-- PINALINIS: Tanggal redundant badge, Receive button na lang -->
                                            <button type="button" 
                                                    class="btn btn-success btn-sm open-receive-modal w-100" 
                                                    data-id="<?= (int)$row['inventory_id'] ?>"
                                                    data-reorder-id="<?= (int)$row['id'] ?>">
                                                <i class="bi bi-box-arrow-in-down"></i> Receive
                                            </button>

                                                                                <?php elseif ($row['status'] === 'Supplier Rejected'): ?>

                                            <span class="badge-modern badge-outofstock">
                                                Supplier Rejected
                                            </span>

                                        <?php elseif ($row['status'] === 'Completed'): ?>
                                            
                                            <!-- Dito natin nilagay ang Completed status imbes na Processed -->
                                            <span class="badge-modern badge-instock">
                                                <i class="bi bi-check-circle"></i> Completed
                                            </span>

                                        <?php else: ?>

                                            <span class="badge-modern reorder-badge-processed">
                                                Processed
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                <?php endif; ?>

                            </tr>


                            <!-- DETAILS ROW -->
                            <tr class="reorder-details-row">
                                <td colspan="<?= ($userRole === 'admin' || $userRole === 'staff') ? '9' : '8' ?>">

                                    <div class="reorder-details-content">

                                        <div class="reorder-detail-item">
                                            <strong>Reason:</strong>
                                            <span><?= htmlspecialchars($row['reason'] ?? 'No reason provided.') ?></span>
                                        </div>

                                        <?php if (!empty($row['admin_remarks'])): ?>
                                            <div class="reorder-detail-item">
                                                <strong>Admin Remarks:</strong>
                                                <span><?= htmlspecialchars($row['admin_remarks']) ?></span>
                                            </div>
                                        <?php endif; ?>

                                        <?php if (!empty($row['supplier_remarks'])): ?>
                                            <div class="reorder-detail-item">
                                                <strong>Supplier Response:</strong>
                                                <span><?= htmlspecialchars($row['supplier_remarks']) ?></span>
                                            </div>
                                        <?php endif; ?>

                                        <?php if (!empty($row['supplier_status']) && $row['supplier_status'] !== 'Pending'): ?>
                                            <div class="reorder-detail-item">
                                                <strong>Supplier Status:</strong>
                                                <span><?= htmlspecialchars($row['supplier_status']) ?></span>
                                            </div>
                                        <?php endif; ?>

                                        <?php if (!empty($row['delivery_status'])): ?>
                                            <div class="reorder-detail-item">
                                                <strong>Delivery Status:</strong>
                                                <span><?= htmlspecialchars($row['delivery_status']) ?></span>
                                            </div>
                                        <?php endif; ?>

                                    </div>

                                </td>
                            </tr>

                        <?php endwhile; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="reorder-empty-state">

                    <i class="bi bi-arrow-repeat"></i>

                    <h5>No Reorder Requests</h5>

                    <p>There are currently no reorder requests.</p>

                </div>

            <?php endif; ?>

        </div>


        <!-- FOOTER -->
        <footer class="footer">
            © 2026 HM Hardware Warehouse Inventory System. All rights reserved.
        </footer>

    </section>

</main>

<!-- =========================================
     RECEIVE STOCK MODAL (INAYOS PARA SAKTO LANG ANG LAKI)
========================================= -->
<div class="modal fade" id="receiveModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content" style="border-radius: 12px; overflow: hidden;">
            <div class="modal-header" style="background-color: #f8fafc;">
                <h5 class="modal-title" style="font-weight: 700;">
                    <i class="bi bi-box-arrow-in-down text-success"></i> Receive Stock
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <!-- Saktong height lang (650px) para kaparehas ng Add Staff -->
            <div class="modal-body p-0" style="height: 600px; overflow: hidden;"> 
                <iframe id="receiveIframe" src="" style="width: 100%; height: 100%; border: none;"></iframe>
            </div>
        </div>
    </div>
</div>


<!-- BOOTSTRAP JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<!-- =========================================
     JAVASCRIPT PARA SA NOTIFICATION BELL AT RECEIVE
========================================= -->
<script>
// DINAGDAG: Function na tatawagin mula sa loob ng iframe (stock.php)
window.closeReceiveModal = function() {
    var modalElement = document.getElementById('receiveModal');
    var modalInstance = bootstrap.Modal.getInstance(modalElement);
    if (modalInstance) {
        modalInstance.hide(); // Isasara nito ang modal at magti-trigger ng location.reload()
    }
};

document.addEventListener('DOMContentLoaded', function() {
    
    // =========================================
    // 1. NOTIFICATION BELL LOGIC
    // =========================================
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


    // =========================================
    // 2. RECEIVE STOCK MODAL LOGIC
    // =========================================
    
    // Function para itago ang sidebar/header sa loob ng iframe
    // AT PARA IPILIT NA MAGKATABI YUNG MGA CARDS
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
            
            /* Itago yung unang card na may "Back to Inventory" */
            .content > .card-box:first-child { display: none !important; }
            .card-box { box-shadow: none !important; border: none !important; padding: 0 !important; background: transparent !important; }
            .form-card { padding: 0 !important; }
            
            /* I-force na maging 2 columns yung info boxes */
            .row > [class*="col-"] { flex: 0 0 auto; width: 50% !important; }

            ::-webkit-scrollbar { width: 8px; }
            ::-webkit-scrollbar-track { background: transparent; }
            ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        `;
        iframeDoc.head.appendChild(style);
        
        // DAGDAG: Pilitin i-scroll pataas para lumabas yung info boxes
        if (iframeDoc.documentElement) iframeDoc.documentElement.scrollTop = 0;
        if (iframeDoc.body) iframeDoc.body.scrollTop = 0;
    
    }

    // Kapag clinick yung Receive Button
    $(".open-receive-modal").click(function() {
        var inventoryId = $(this).data("id");
        var reorderId = $(this).data("reorder-id");
        var iframe = document.getElementById("receiveIframe");
        
        // I-load ang stock.php
        iframe.src = "stock.php?id=" + inventoryId + "&reorder_id=" + reorderId;
        
        // Ipakita ang modal
        let receiveModalInstance = new bootstrap.Modal(document.getElementById('receiveModal'));
        receiveModalInstance.show();
    });

    // Kapag nag-load na yung iframe, patakbuhin yung pangitago ng sidebar at force 2 columns
    $("#receiveIframe").on("load", function() {
        try {
            hideRogueElements(this.contentDocument || this.contentWindow.document);
        } catch (e) {
            console.log("Iframe styling prevented: ", e);
        }
    });

    // I-refresh ang page pagkasara ng modal para mag-update yung status to "Completed"
    $('#receiveModal').on('hidden.bs.modal', function () {
        location.reload(); 
    });

});
</script>

</body>

</html>