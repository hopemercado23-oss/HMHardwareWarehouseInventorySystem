<?php

session_start();

require_once "config.php";
require_once "log_helper.php";
require_once "notification_helper.php"; // IDINAGDAG PARA SA NOTIFICATION BELL


// =====================================
// PROTECT PAGE
// =====================================

if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}


// =====================================
// USER INFO
// =====================================

$userName = $_SESSION['user'] ?? 'User';
$userRole = $_SESSION['role'] ?? 'staff';
$userId = $_SESSION['user_id'] ?? 0; // IDINAGDAG PARA SA NOTIFICATION BELL


// =====================================
// MESSAGE
// =====================================

$message = "";
$messageType = "";


// =====================================
// ADD SUPPLIER
// ADMIN ONLY
// =====================================

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["add_supplier"]) &&
    $userRole === "admin"
) {

    $supplierName = trim($_POST["supplier_name"] ?? "");
    $contactNumber = trim($_POST["contact_number"] ?? "");
    $address = trim($_POST["address"] ?? "");
    $email = trim($_POST["email"] ?? "");

    if ($supplierName === "") {

        $message = "Supplier Name is required.";
        $messageType = "danger";

    } else {

        // BAGONG DAGDAG: Check kung existing na ang supplier name
        $checkStmt = $conn->prepare("SELECT id FROM suppliers WHERE supplier_name = ?");
        $checkStmt->bind_param("s", $supplierName);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();

        if ($checkResult->num_rows > 0) {
            $message = "Supplier '$supplierName' already exists!";
            $messageType = "danger";
            $checkStmt->close();
        } else {
            $checkStmt->close();

            $stmt = $conn->prepare("
                INSERT INTO suppliers
                (
                    supplier_name,
                    contact_number,
                    address,
                    email
                )
                VALUES (?, ?, ?, ?)
            ");

            if ($stmt) {

                $stmt->bind_param(
                    "ssss",
                    $supplierName,
                    $contactNumber,
                    $address,
                    $email
                );

                if ($stmt->execute()) {

                    // DINAGDAG: Address at Email sa Logs (Subject is '—')
                    logActivity(
                        $conn,
                        "Supplier Added",
                        '—',
                        "Name: $supplierName | Contact: $contactNumber | Address: $address | Email: $email"
                    );


                    // =====================================
                    // ACTIVITY 3
                    // ADD SUPPLIER EVENT
                    // =====================================

                    // EVENT DATA
                    $eventData = [
                        "supplierName" => $supplierName,
                        "contactNumber" => $contactNumber,
                        "email" => $email,
                        "dateAdded" => date("Y-m-d H:i:s")
                    ];


                    // =====================================
                    // HANDLER 1
                    // =====================================

                    $handleSupplierAdded = function($data) {

                        error_log(
                            "Handler 1: Supplier Added - "
                            . $data["supplierName"]
                        );

                    };


                    // =====================================
                    // HANDLER 2
                    // =====================================

                    $handleSupplierContact = function($data) {

                        error_log(
                            "Handler 2: Contact Recorded - "
                            . $data["contactNumber"]
                        );

                    };


                    // =====================================
                    // HANDLER 3
                    // =====================================

                    $handleSupplierDate = function($data) {

                        error_log(
                            "Handler 3: Date Recorded - "
                            . $data["dateAdded"]
                        );

                    };


                    // =====================================
                    // LAMBDA / ANONYMOUS HANDLER
                    // =====================================

                    $lambdaHandler = function($data) {

                        error_log(
                            "Lambda: New Supplier Detected - "
                            . $data["supplierName"]
                        );

                    };


                    // =====================================
                    // ONE EVENT → MULTIPLE RESPONSES
                    // =====================================

                    $handleSupplierAdded($eventData);

                    $handleSupplierContact($eventData);

                    $handleSupplierDate($eventData);

                    $lambdaHandler($eventData);


                    $message = "Supplier added successfully.";
                    $messageType = "success";

                } else {

                    $message = "Failed to add supplier.";
                    $messageType = "danger";
                }

                $stmt->close();

            } else {

                $message = "Database error.";
                $messageType = "danger";
            }
        }
    }
}


// =====================================
// EDIT SUPPLIER
// ADMIN ONLY
// =====================================

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["edit_supplier"]) &&
    $userRole === "admin"
) {

    $supplierId = (int)($_POST["supplier_id"] ?? 0);
    $supplierName = trim($_POST["supplier_name"] ?? "");
    $contactNumber = trim($_POST["contact_number"] ?? "");
    $address = trim($_POST["address"] ?? "");
    $email = trim($_POST["email"] ?? "");

    if ($supplierId <= 0) {

        $message = "Invalid supplier.";
        $messageType = "danger";

    } elseif ($supplierName === "") {

        $message = "Supplier Name is required.";
        $messageType = "danger";

    } else {

        // BAGONG DAGDAG: Kunin lahat ng lumang data para ma-compare
        $oldStmt = $conn->prepare("
            SELECT supplier_name, contact_number, address, email
            FROM suppliers
            WHERE id = ?
        ");

        $oldData = [];

        if ($oldStmt) {

            $oldStmt->bind_param("i", $supplierId);
            $oldStmt->execute();
            $oldResult = $oldStmt->get_result();

            if ($oldRow = $oldResult->fetch_assoc()) {
                $oldData = $oldRow;
            }

            $oldStmt->close();
        }


        $stmt = $conn->prepare("
            UPDATE suppliers
            SET
                supplier_name = ?,
                contact_number = ?,
                address = ?,
                email = ?
            WHERE id = ?
        ");

        if ($stmt) {

            $stmt->bind_param(
                "ssssi",
                $supplierName,
                $contactNumber,
                $address,
                $email,
                $supplierId
            );

            if ($stmt->execute()) {

                // BAGONG DAGDAG: Titingnan kung ano lang ang nabago
                $changes = [];

                if (isset($oldData['supplier_name']) && $oldData['supplier_name'] !== $supplierName) {
                    $changes[] = "Name: " . htmlspecialchars($oldData['supplier_name']) . " → " . htmlspecialchars($supplierName);
                }
                if (isset($oldData['contact_number']) && $oldData['contact_number'] !== $contactNumber) {
                    $changes[] = "Contact: " . htmlspecialchars($oldData['contact_number']) . " → " . htmlspecialchars($contactNumber);
                }
                if (isset($oldData['address']) && $oldData['address'] !== $address) {
                    $changes[] = "Address: " . htmlspecialchars($oldData['address']) . " → " . htmlspecialchars($address);
                }
                if (isset($oldData['email']) && $oldData['email'] !== $email) {
                    $changes[] = "Email: " . htmlspecialchars($oldData['email']) . " → " . htmlspecialchars($email);
                }

                // I-save sa logs kung may nabago
                if (!empty($changes)) {
                    $details = implode(" | ", $changes);
                    logActivity(
                        $conn,
                        "Supplier Updated",
                        '—',
                        $details
                    );
                }

                $message = "Supplier updated successfully.";
                $messageType = "success";

            } else {

                $message =
                    "Failed to update supplier.";

                $messageType = "danger";
            }

            $stmt->close();

        } else {

            $message = "Database error.";
            $messageType = "danger";
        }
    }
}


// =====================================
// DELETE SUPPLIER
// ADMIN ONLY
// =====================================

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["delete_supplier"]) &&
    $userRole === "admin"
) {

    $supplierId =
        (int)($_POST["supplier_id"] ?? 0);

    if ($supplierId <= 0) {

        $message = "Invalid supplier.";
        $messageType = "danger";

    } else {

        // Get supplier name before deleting

        $nameStmt = $conn->prepare("
            SELECT supplier_name
            FROM suppliers
            WHERE id = ?
        ");

        $supplierName = "";

        if ($nameStmt) {

            $nameStmt->bind_param(
                "i",
                $supplierId
            );

            $nameStmt->execute();

            $nameResult =
                $nameStmt->get_result();

            if (
                $nameRow =
                $nameResult->fetch_assoc()
            ) {

                $supplierName =
                    $nameRow["supplier_name"];
            }

            $nameStmt->close();
        }


        if ($supplierName === "") {

            $message = "Supplier not found.";
            $messageType = "danger";

        } else {

            $stmt = $conn->prepare("
                DELETE FROM suppliers
                WHERE id = ?
            ");

            if ($stmt) {

                $stmt->bind_param(
                    "i",
                    $supplierId
                );

                if ($stmt->execute()) {

                    logActivity(
                        $conn,
                        "Supplier Deleted",
                        '—',
                        "Deleted supplier: "
                        . $supplierName
                    );

                    $message =
                        "Supplier deleted successfully.";

                    $messageType = "success";

                } else {

                    $message =
                        "Failed to delete supplier.";

                    $messageType = "danger";
                }

                $stmt->close();

            } else {

                $message = "Database error.";
                $messageType = "danger";
            }
        }
    }
}


// =====================================
// GET SUPPLIERS
// =====================================

$suppliers = $conn->query("
    SELECT
        id,
        supplier_name,
        contact_number,
        address,
        email,
        created_at
    FROM suppliers
    ORDER BY supplier_name ASC
");

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Supplier Management</title>


    <!-- BOOTSTRAP -->

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >


    <!-- INTER FONT -->

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
        rel="stylesheet"
    >


    <!-- BOOTSTRAP ICONS -->

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    >


    <!-- MAIN STYLE -->

    <link
        rel="stylesheet"
        href="style.css?v=<?= time() ?>"
    >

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


        <!-- DASHBOARD -->

        <a href="dashboard.php">

            <i class="bi bi-house-fill"></i>

            <span>
                Dashboard
            </span>

        </a>


        <!-- INVENTORY -->

        <a href="inventory.php">

            <i class="bi bi-box-fill"></i>

            <span>
                Inventory
            </span>

        </a>

        <a href="reorder_requests.php">
            <i class="bi bi-arrow-repeat"></i>
            <span>Reorder Requests</span>
        </a>


        <!-- ADD MATERIAL -->
        <!-- ADMIN ONLY -->

        <?php if ($userRole === "admin"): ?>

            

        <?php endif; ?>


        <!-- SUPPLIER MANAGEMENT -->

        <a
            href="supplier.php"
            class="active"
        >

            <i class="bi bi-truck"></i>

            <span>
                Supplier Management
            </span>

        </a>


        <!-- REPORTS -->

        <a href="reports.php">

            <i class="bi bi-bar-chart-fill"></i>

            <span>
                Reports
            </span>

        </a>


        <!-- ADMIN ONLY -->

        <?php if ($userRole === "admin"): ?>


            <!-- LOGS -->

            <a href="logs.php">

                <i class="bi bi-clock-history"></i>

                <span>
                    Logs
                </span>

            </a>


            <!-- USERS -->

            <a href="add_staff.php">

                <i class="bi bi-people-fill"></i>

                <span>
                    Users
                </span>

            </a>


        <?php endif; ?>


    </div>


    <!-- LOGOUT -->

    <div class="sidebar-bottom">

        <a
            href="logout.php"
            class="logout-link"
        >

            <i class="bi bi-box-arrow-right"></i>

            <span>
                Logout
            </span>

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
            <?= renderNotificationBell($conn, $userRole, $userId) ?>

            <div class="profile">

                <div class="profile-icon">

                    <i class="bi bi-person-fill"></i>

                </div>


                <div>

                    <div class="profile-name">

                        <?= htmlspecialchars(
                            ucfirst($userName)
                        ) ?>

                    </div>


                    <div class="profile-role">

                        <?= htmlspecialchars(
                            ucfirst($userRole)
                        ) ?>

                    </div>

                </div>


                <i class="bi bi-chevron-down"></i>

            </div>

        </div>

    </header>



    <!-- =========================================
         CONTENT
    ========================================== -->

    <section class="content">


        <!-- =================================
             PAGE HEADER
        ================================== -->

        <div class="card-box">

            <div
                class="d-flex justify-content-between align-items-center flex-wrap gap-3"
            >

                <div>

                    <h1 class="page-title">

                        <i class="bi bi-truck"></i>

                        Supplier Management

                    </h1>


                    <p class="page-subtitle">

                        Manage your welding material suppliers

                    </p>

                </div>


                <div>

                    <a
                        href="dashboard.php"
                        class="back-btn"
                    >

                        <i class="bi bi-arrow-left"></i>

                        Back to Dashboard

                    </a>

                </div>


            </div>

        </div>



        <!-- =================================
             MESSAGE
        ================================== -->

        <?php if ($message !== ""): ?>

            <div
                class="alert alert-<?= htmlspecialchars($messageType) ?>"
                role="alert"
            >

                <?php if ($messageType === "success"): ?>

                    <i class="bi bi-check-circle-fill me-2"></i>

                <?php else: ?>

                    <i class="bi bi-exclamation-circle-fill me-2"></i>

                <?php endif; ?>


                <?= htmlspecialchars($message) ?>

            </div>

        <?php endif; ?>



        <!-- =================================
             SUPPLIER LIST
        ================================== -->

        <div class="overview-card">


            <div class="overview-header supplier-list-header">

                <h3 class="overview-title">

                    <i class="bi bi-people-fill"></i>

                    Supplier List

                </h3>


                <?php if ($userRole === "admin"): ?>

                    <button
                        type="button"
                        class="btn btn-primary supplier-add-trigger"
                        data-bs-toggle="modal"
                        data-bs-target="#addSupplierModal"
                    >

                        <i class="bi bi-plus-circle me-1"></i>

                        Add Supplier

                    </button>

                <?php endif; ?>


            </div>


            <div class="overview-body">


                <div class="supplier-table-wrapper">


                    <table class="table-modern">


                        <thead>

                            <tr>

                                <th>
                                    Supplier
                                </th>

                                <th>
                                    Contact Number
                                </th>

                                <th>
                                    Address
                                </th>

                                <th>
                                    Email
                                </th>

                                <th>
                                    Date Added
                                </th>


                                <?php if ($userRole === "admin"): ?>

                                    <th>
                                        Actions
                                    </th>

                                <?php endif; ?>


                            </tr>

                        </thead>


                        <tbody>


                        <?php if (
                            $suppliers &&
                            $suppliers->num_rows > 0
                        ): ?>


                            <?php while (
                                $supplier =
                                $suppliers->fetch_assoc()
                            ): ?>


                                <tr>


                                    <!-- SUPPLIER -->

                                    <td>

                                        <div class="supplier-name">

                                            <?= htmlspecialchars(
                                                $supplier["supplier_name"]
                                            ) ?>

                                        </div>

                                    </td>



                                    <!-- CONTACT -->

                                    <td>

                                        <?php

                                        echo $supplier["contact_number"]
                                            ? htmlspecialchars(
                                                $supplier["contact_number"]
                                            )
                                            : '<span class="supplier-muted">—</span>';

                                        ?>

                                    </td>



                                    <!-- ADDRESS -->

                                    <td>

                                        <?php

                                        echo $supplier["address"]
                                            ? htmlspecialchars(
                                                $supplier["address"]
                                            )
                                            : '<span class="supplier-muted">—</span>';

                                        ?>

                                    </td>



                                    <!-- EMAIL -->

                                    <td>

                                        <?php

                                        echo $supplier["email"]
                                            ? htmlspecialchars(
                                                $supplier["email"]
                                            )
                                            : '<span class="supplier-muted">—</span>';

                                        ?>

                                    </td>



                                    <!-- DATE ADDED -->

                                    <td>

                                        <span class="supplier-muted">

                                            <?= htmlspecialchars(
                                                date(
                                                    "M d, Y",
                                                    strtotime(
                                                        $supplier["created_at"]
                                                    )
                                                )
                                            ) ?>

                                        </span>

                                    </td>



                                    <!-- ADMIN ACTIONS -->

                                    <?php if ($userRole === "admin"): ?>

                                        <td class="supplier-actions">


                                            <!-- EDIT -->

                                            <button
                                                type="button"
                                                class="btn supplier-action-btn supplier-edit-btn"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editSupplierModal"
                                                data-id="<?= (int)$supplier["id"] ?>"
                                                data-name="<?= htmlspecialchars(
                                                    $supplier["supplier_name"],
                                                    ENT_QUOTES
                                                ) ?>"
                                                data-contact="<?= htmlspecialchars(
                                                    $supplier["contact_number"],
                                                    ENT_QUOTES
                                                ) ?>"
                                                data-address="<?= htmlspecialchars(
                                                    $supplier["address"],
                                                    ENT_QUOTES
                                                ) ?>"
                                                data-email="<?= htmlspecialchars(
                                                    $supplier["email"],
                                                    ENT_QUOTES
                                                ) ?>"
                                            >

                                                <i class="bi bi-pencil-fill"></i>

                                                Edit

                                            </button>



                                            <!-- DELETE -->

                                            <form
                                                method="POST"
                                                style="display:inline;"
                                                onsubmit="return confirm('Are you sure you want to delete this supplier?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="supplier_id"
                                                    value="<?= (int)$supplier["id"] ?>"
                                                >


                                                <button
                                                    type="submit"
                                                    name="delete_supplier"
                                                    class="btn supplier-action-btn supplier-delete-btn"
                                                >

                                                    <i class="bi bi-trash-fill"></i>

                                                    Delete

                                                </button>

                                            </form>


                                        </td>

                                    <?php endif; ?>


                                </tr>


                            <?php endwhile; ?>


                        <?php else: ?>


                            <tr>

                                <td
                                    colspan="<?= $userRole === "admin" ? 6 : 5 ?>"
                                    class="empty-supplier"
                                >

                                    <i class="bi bi-truck"></i>

                                    No suppliers added yet.

                                </td>

                            </tr>


                        <?php endif; ?>


                        </tbody>

                    </table>

                </div>

            </div>

        </div>



        <!-- =========================================
             ADD SUPPLIER MODAL
             ADMIN ONLY
        ========================================= -->

        <?php if ($userRole === "admin"): ?>

            <div
                class="modal fade"
                id="addSupplierModal"
                tabindex="-1"
                aria-hidden="true"
            >

                <div
                    class="modal-dialog modal-dialog-centered supplier-add-dialog"
                >

                    <div class="modal-content">


                        <!-- MODAL HEADER -->

                        <div class="modal-header">

                            <h5 class="modal-title">

                                <i class="bi bi-person-plus-fill me-2"></i>

                                Add Supplier

                            </h5>


                            <button
                                type="button"
                                class="btn-close"
                                data-bs-dismiss="modal"
                                aria-label="Close"
                            ></button>

                        </div>



                        <!-- ADD SUPPLIER FORM -->

                        <form
                            method="POST"
                            id="addSupplierForm"
                        >

                            <div class="modal-body">


                                <!-- SUPPLIER NAME -->

                                <div class="mb-3">

                                    <label
                                        for="supplier_name"
                                        class="form-label"
                                    >

                                        Supplier Name

                                    </label>


                                    <input
                                        type="text"
                                        id="supplier_name"
                                        name="supplier_name"
                                        class="form-control"
                                        placeholder="Enter supplier name"
                                        required
                                    >

                                    <!-- ITO YUNG BAGONG DAGDAG PARA SA ERROR MESSAGE -->
                                    <div id="supplierNameError" class="text-danger mt-1 d-none" style="font-size: 13px; font-weight: 500;">
                                        <i class="bi bi-exclamation-triangle-fill"></i> Supplier already exists!
                                    </div>

                                </div>



                                <!-- CONTACT NUMBER -->

                                <div class="mb-3">

                                    <label
                                        for="contact_number"
                                        class="form-label"
                                    >

                                        Contact Number

                                    </label>


                                    <input
                                        type="text"
                                        id="contact_number"
                                        name="contact_number"
                                        class="form-control"
                                        placeholder="Enter contact number"
                                        maxlength="11"
                                        inputmode="numeric"
                                        pattern="[0-9]{11}"
                                        oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 11);"
                                        required
                                    >

                                </div>



                                <!-- ADDRESS -->

                                <div class="mb-3">

                                    <label
                                        for="address"
                                        class="form-label"
                                    >

                                        Address

                                    </label>


                                    <textarea
                                        id="address"
                                        name="address"
                                        class="form-control"
                                        rows="2"
                                        placeholder="Enter supplier address"
                                    ></textarea>

                                </div>



                                <!-- EMAIL -->

                                <div class="mb-2">

                                    <label
                                        for="email"
                                        class="form-label"
                                    >

                                        Email

                                        <span class="supplier-muted">
                                            (Optional)
                                        </span>

                                    </label>


                                    <input
                                        type="email"
                                        id="email"
                                        name="email"
                                        class="form-control"
                                        placeholder="Enter email address"
                                    >

                                </div>


                            </div>



                            <!-- MODAL FOOTER -->

                            <div class="modal-footer">


                                <button
                                    type="button"
                                    class="btn btn-secondary"
                                    data-bs-dismiss="modal"
                                >

                                    Cancel

                                </button>


                                <button
                                    type="submit"
                                    name="add_supplier"
                                    class="btn btn-primary supplier-save-btn"
                                >

                                    <i class="bi bi-check-circle me-1"></i>

                                    Save Supplier

                                </button>


                            </div>


                        </form>

                    </div>

                </div>

            </div>

        <?php endif; ?>



        <!-- =================================
             EDIT SUPPLIER MODAL
             ADMIN ONLY
        ================================== -->

        <?php if ($userRole === "admin"): ?>

            <div
                class="modal fade"
                id="editSupplierModal"
                tabindex="-1"
                aria-hidden="true"
            >

                <div
                    class="modal-dialog modal-lg modal-dialog-centered"
                >

                    <div class="modal-content">


                        <!-- MODAL HEADER -->

                        <div class="modal-header">

                            <h5 class="modal-title">

                                <i class="bi bi-pencil-square me-2"></i>

                                Edit Supplier

                            </h5>


                            <button
                                type="button"
                                class="btn-close"
                                data-bs-dismiss="modal"
                                aria-label="Close"
                            ></button>

                        </div>



                        <!-- EDIT FORM -->

                        <form method="POST">


                            <div class="modal-body">


                                <input
                                    type="hidden"
                                    name="supplier_id"
                                    id="edit_supplier_id"
                                >


                                <div class="supplier-form-grid">


                                    <!-- SUPPLIER NAME -->

                                    <div>

                                        <label
                                            for="edit_supplier_name"
                                            class="form-label"
                                        >

                                            Supplier Name

                                        </label>


                                        <input
                                            type="text"
                                            id="edit_supplier_name"
                                            name="supplier_name"
                                            class="form-control"
                                            required
                                        >

                                    </div>



                                    <!-- CONTACT -->

                                    <div>

                                        <label
                                            for="edit_contact_number"
                                            class="form-label"
                                        >

                                            Contact Number

                                        </label>


                                        <input
                                            type="text"
                                            id="edit_contact_number"
                                            name="contact_number"
                                            class="form-control"
                                        >

                                    </div>



                                    <!-- ADDRESS -->

                                    <div class="supplier-form-full">

                                        <label
                                            for="edit_address"
                                            class="form-label"
                                        >

                                            Address

                                        </label>


                                        <textarea
                                            id="edit_address"
                                            name="address"
                                            class="form-control"
                                            rows="3"
                                        ></textarea>

                                    </div>



                                    <!-- EMAIL -->

                                    <div>

                                        <label
                                            for="edit_email"
                                            class="form-label"
                                        >

                                            Email

                                        </label>


                                        <input
                                            type="email"
                                            id="edit_email"
                                            name="email"
                                            class="form-control"
                                        >

                                    </div>


                                </div>

                            </div>



                            <!-- MODAL FOOTER -->

                            <div class="modal-footer">


                                <button
                                    type="button"
                                    class="btn btn-secondary"
                                    data-bs-dismiss="modal"
                                >

                                    Cancel

                                </button>


                                <button
                                    type="submit"
                                    name="edit_supplier"
                                    class="btn btn-primary"
                                >

                                    <i class="bi bi-check-circle me-1"></i>

                                    Save Changes

                                </button>


                            </div>


                        </form>

                    </div>

                </div>

            </div>

        <?php endif; ?>



        <!-- =================================
             FOOTER
        ================================== -->

        <footer class="footer">

            © 2026 HM Hardware Warehouse Inventory System.
            All rights reserved.

        </footer>


    </section>

</main>



<!-- =========================================
     BOOTSTRAP JS
========================================= -->

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"
></script>



<!-- =========================================
     EDIT SUPPLIER SCRIPT
========================================= -->

<?php if ($userRole === "admin"): ?>

<script>

document.addEventListener(
    "DOMContentLoaded",
    function () {

        const editModal =
            document.getElementById(
                "editSupplierModal"
            );


        if (!editModal) {
            return;
        }


        editModal.addEventListener(
            "show.bs.modal",
            function (event) {

                const button =
                    event.relatedTarget;


                if (!button) {
                    return;
                }


                document.getElementById(
                    "edit_supplier_id"
                ).value =
                    button.getAttribute(
                        "data-id"
                    ) || "";


                document.getElementById(
                    "edit_supplier_name"
                ).value =
                    button.getAttribute(
                        "data-name"
                    ) || "";


                document.getElementById(
                    "edit_contact_number"
                ).value =
                    button.getAttribute(
                        "data-contact"
                    ) || "";


                document.getElementById(
                    "edit_address"
                ).value =
                    button.getAttribute(
                        "data-address"
                    ) || "";


                document.getElementById(
                    "edit_email"
                ).value =
                    button.getAttribute(
                        "data-email"
                    ) || "";

            }
        );

    }
);

</script>

<?php endif; ?>



<!-- =========================================
     ACTIVITY 3
     ADD SUPPLIER EVENT
     BROWSER CONSOLE
========================================= -->

<?php if ($userRole === "admin"): ?>

<script>

document.addEventListener(
    "DOMContentLoaded",
    function () {

        const addSupplierForm =
            document.getElementById(
                "addSupplierForm"
            );


        if (!addSupplierForm) {
            return;
        }

        // =====================================
        // BAGONG DAGDAG: REAL-TIME VALIDATION
        // =====================================
        const supplierInput = document.getElementById('supplier_name');
        const supplierError = document.getElementById('supplierNameError');

        if (supplierInput) {
            supplierInput.addEventListener('input', function() {
                let name = this.value.trim();

                if (name === '') {
                    this.classList.remove('is-invalid', 'is-valid');
                    if (supplierError) supplierError.classList.add('d-none');
                    return;
                }

                fetch('save_ajax.php?action=check_supplier&name=' + encodeURIComponent(name))
                    .then(res => res.json())
                    .then(data => {
                        if (data.exists) {
                            // Kapag existing na
                            this.classList.add('is-invalid');
                            this.classList.remove('is-valid');
                            if (supplierError) supplierError.classList.remove('d-none');
                        } else {
                            // Kapag pwede pa
                            this.classList.remove('is-invalid');
                            this.classList.add('is-valid');
                            if (supplierError) supplierError.classList.add('d-none');
                        }
                    })
                    .catch(err => console.error('Error checking supplier:', err));
            });
        }


        // =====================================
        // EVENT
        // Add Supplier Form Submit
        // =====================================

        addSupplierForm.addEventListener(
            "submit",
            function (event) {

                // PIGILAN ANG SUBMIT KUNG MAY DUPLICATE
                if (supplierInput && supplierInput.classList.contains('is-invalid')) {
                    event.preventDefault();
                    return false;
                }

                // =====================================
                // EVENT DATA
                // =====================================

                const eventData = {

                    supplierName:
                        document
                            .getElementById(
                                "supplier_name"
                            )
                            .value
                            .trim(),

                    contactNumber:
                        document
                            .getElementById(
                                "contact_number"
                            )
                            .value
                            .trim(),

                    email:
                        document
                            .getElementById(
                                "email"
                            )
                            .value
                            .trim(),

                    dateAdded:
                        new Date()
                            .toLocaleString()

                };


                // =====================================
                // HANDLER 1
                // =====================================

                const handleSupplierAdded =
                    (data) => {

                        console.log(
                            "Handler 1: Supplier Added"
                        );

                        console.log(
                            "Supplier Name:",
                            data.supplierName
                        );

                    };


                // =====================================
                // HANDLER 2
                // =====================================

                const handleSupplierContact =
                    (data) => {

                        console.log(
                            "Handler 2: Supplier Contact Recorded"
                        );

                        console.log(
                            "Contact Number:",
                            data.contactNumber
                        );

                    };


                // =====================================
                // HANDLER 3
                // =====================================

                const handleSupplierEmail =
                    (data) => {

                        console.log(
                            "Handler 3: Supplier Email Recorded"
                        );

                        console.log(
                            "Email:",
                            data.email
                        );

                    };


                // =====================================
                // LAMBDA / ANONYMOUS HANDLER
                // =====================================

                const lambdaHandler =
                    (data) => {

                        console.log(
                            "Lambda: New Supplier Detected!"
                        );

                        console.log(
                            "Lambda Supplier:",
                            data.supplierName
                        );

                        console.log(
                            "Date Added:",
                            data.dateAdded
                        );

                    };


                // =====================================
                // ONE EVENT → MULTIPLE RESPONSES
                // =====================================

                handleSupplierAdded(
                    eventData
                );

                handleSupplierContact(
                    eventData
                );

                handleSupplierEmail(
                    eventData
                );

                lambdaHandler(
                    eventData
                );

            }
        );

    }
);

</script>

<?php endif; ?>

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