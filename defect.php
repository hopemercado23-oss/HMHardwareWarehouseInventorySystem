<?php

session_start();
include "config.php";


// =====================================
// PROTECT PAGE
// =====================================

if (!isset($_SESSION['user'])) {

    header("Location: login.php");
    exit();

}

$userRole = $_SESSION['role'] ?? 'staff';
$userName = $_SESSION['user'] ?? 'User';


// =====================================
// SAVE DEFECT
// =====================================

$message = "";
$messageType = "";

if (isset($_POST['save_defect'])) {

    $inventory_id = intval($_POST['inventory_id']);
    $quantity = intval($_POST['quantity']);


    // =================================
    // VALIDATION
    // =================================

    if ($inventory_id <= 0 || $quantity <= 0) {

        $message = "Please select a material and enter a valid quantity.";
        $messageType = "danger";

    } else {


        // =================================
        // GET INVENTORY
        // =================================

        $stmt = $conn->prepare("
            SELECT
                id,
                material_name,
                category,
                quantity,
                price,
                total_stock_value
            FROM inventory
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->bind_param("i", $inventory_id);
        $stmt->execute();

        $result = $stmt->get_result();


        if ($result->num_rows == 0) {

            $message = "Material not found.";
            $messageType = "danger";

        } else {

            $item = $result->fetch_assoc();

            $currentStock = intval($item['quantity']);
            $price = floatval($item['price']);
            $currentValue = floatval($item['total_stock_value']);


            // =================================
            // CHECK STOCK
            // =================================

            if ($quantity > $currentStock) {

                $message =
                    "Defective quantity cannot be greater than the current stock.";

                $messageType = "danger";

            } else {


                // =================================
                // CALCULATE NEW VALUES
                // =================================

                $newQuantity =
                    $currentStock - $quantity;


                // Value of defective materials

                $defectValue =
                    $quantity * $price;


                // Deduct defect value

                $newTotalValue =
                    $currentValue - $defectValue;


                // Prevent negative value

                if ($newTotalValue < 0) {

                    $newTotalValue = 0;

                }


                // =================================
                // UPDATE INVENTORY
                // =================================

                $update = $conn->prepare("
                    UPDATE inventory
                    SET
                        quantity = ?,
                        total_stock_value = ?
                    WHERE id = ?
                ");


                $update->bind_param(
                    "idi",
                    $newQuantity,
                    $newTotalValue,
                    $inventory_id
                );


                if ($update->execute()) {

                    $message =
                        "Defective material successfully recorded. " .
                        "Inventory quantity and total value have been deducted.";

                    $messageType = "success";

                } else {

                    $message =
                        "Unable to update inventory.";

                    $messageType = "danger";

                }

                $update->close();

            }

        }

        $stmt->close();

    }

}


// =====================================
// GET INVENTORY
// =====================================

$inventoryResult = $conn->query("
    SELECT
        id,
        material_name,
        category,
        quantity,
        price
    FROM inventory
    ORDER BY material_name ASC
");

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>
        Defect Monitoring - HM Hardware Warehouse Inventory System
    </title>


    <!-- BOOTSTRAP -->

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"
        rel="stylesheet">


    <!-- BOOTSTRAP ICONS -->

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">


    <style>

        * {
            box-sizing: border-box;
        }


        body {

            margin: 0;

            background: #f5f7fb;

            font-family: Arial, sans-serif;

            color: #14213d;

        }


        /* =====================================
           SIDEBAR
        ====================================== */

        .sidebar {

            width: 240px;

            height: 100vh;

            position: fixed;

            left: 0;

            top: 0;

            background:
                linear-gradient(
                    180deg,
                    #073b8f 0%,
                    #0754bd 55%,
                    #06459f 100%
                );

            color: white;

            padding: 25px 18px;

            display: flex;

            flex-direction: column;

            box-shadow:
                5px 0 20px rgba(0,0,0,0.08);

        }


        .brand {

            text-align: center;

            padding-bottom: 25px;

        }


        .brand-icon {

            width: 58px;

            height: 58px;

            margin: auto;

            border-radius: 16px;

            background: rgba(255,255,255,0.15);

            display: flex;

            align-items: center;

            justify-content: center;

            font-size: 29px;

            margin-bottom: 10px;

        }


        .brand-title {

            font-size: 17px;

            font-weight: 800;

        }


        .brand-subtitle {

            font-size: 10px;

            letter-spacing: 1.5px;

            opacity: .85;

            margin-top: 4px;

        }


        .sidebar-menu {

            margin-top: 15px;

        }


        .sidebar-menu a {

            display: flex;

            align-items: center;

            gap: 14px;

            color: rgba(255,255,255,.9);

            text-decoration: none;

            padding: 13px 15px;

            border-radius: 12px;

            margin-bottom: 7px;

            font-size: 14px;

            font-weight: 600;

            transition: .2s;

        }


        .sidebar-menu a:hover {

            background: rgba(255,255,255,.13);

            color: white;

        }


        .sidebar-menu a.active {

            background: #1478ff;

            color: white;

        }


        .sidebar-menu i {

            width: 24px;

            text-align: center;

            font-size: 19px;

        }


        .sidebar-bottom {

            margin-top: auto;

        }


        .logout-link {

            display: flex;

            align-items: center;

            gap: 14px;

            padding: 13px 15px;

            border-radius: 12px;

            color: white;

            text-decoration: none;

            background: rgba(0,0,0,.18);

            font-weight: 600;

        }


        .logout-link:hover {

            background: #dc3545;

            color: white;

        }


        /* =====================================
           MAIN
        ====================================== */

        .main {

            margin-left: 240px;

            min-height: 100vh;

        }


        .top-header {

            height: 78px;

            background: white;

            border-bottom: 1px solid #e8ebf0;

            display: flex;

            align-items: center;

            justify-content: space-between;

            padding: 0 35px;

        }


        .system-name {

            font-size: 20px;

            font-weight: 800;

        }


        .profile {

            display: flex;

            align-items: center;

            gap: 10px;

        }


        .profile-icon {

            width: 42px;

            height: 42px;

            border-radius: 50%;

            background: #e9f2ff;

            color: #1478ff;

            display: flex;

            align-items: center;

            justify-content: center;

            font-size: 21px;

        }


        .profile-name {

            font-weight: 700;

            font-size: 14px;

        }


        .profile-role {

            color: #7a8395;

            font-size: 12px;

        }


        /* =====================================
           CONTENT
        ====================================== */

        .content {

            padding: 32px;

        }


        .page-title {

            font-size: 34px;

            font-weight: 800;

            margin-bottom: 5px;

        }


        .page-subtitle {

            color: #657087;

            margin-bottom: 28px;

        }


        .form-card {

            max-width: 850px;

            background: white;

            border-radius: 17px;

            border: 1px solid #edf0f5;

            padding: 30px;

            box-shadow:
                0 5px 18px rgba(0,0,0,.04);

        }


        .form-title {

            font-size: 20px;

            font-weight: 800;

            margin-bottom: 5px;

        }


        .form-subtitle {

            color: #7a8395;

            margin-bottom: 25px;

        }


        .form-label {

            font-weight: 700;

            margin-bottom: 7px;

        }


        .form-control,
        .form-select {

            height: 48px;

            border-radius: 9px;

        }


        .defect-info {

            background: #fff4d6;

            border: 1px solid #ffe08a;

            color: #735500;

            border-radius: 10px;

            padding: 14px 16px;

            margin-bottom: 25px;

        }


        .btn {

            border-radius: 9px;

            padding: 10px 18px;

            font-weight: 600;

        }


        .footer {

            text-align: center;

            padding: 25px;

            color: #667085;

            font-size: 13px;

        }


        @media(max-width: 992px) {

            .sidebar {

                width: 75px;

                padding: 20px 10px;

            }


            .brand-title,
            .brand-subtitle,
            .sidebar-menu span,
            .logout-link span {

                display: none;

            }


            .brand-icon {

                width: 48px;

                height: 48px;

                font-size: 24px;

            }


            .sidebar-menu a,
            .logout-link {

                justify-content: center;

                padding: 13px 5px;

            }


            .main {

                margin-left: 75px;

            }

        }


        @media(max-width: 768px) {

            .content {

                padding: 20px;

            }


            .top-header {

                padding: 0 18px;

            }


            .system-name {

                font-size: 15px;

            }


            .profile-name,
            .profile-role {

                display: none;

            }

        }

    </style>

</head>


<body>


<!-- =====================================
     SIDEBAR
====================================== -->

<aside class="sidebar">


    <div class="brand">

        <div class="brand-icon">

            <i class="bi bi-fire"></i>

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


        <?php if ($userRole == 'admin'): ?>

            

        <?php endif; ?>


        <a
            href="defect.php"
            class="active">

            <i class="bi bi-tools"></i>

            <span>Defect</span>

        </a>


        <a href="reports.php">

            <i class="bi bi-bar-chart-fill"></i>

            <span>Reports</span>

        </a>


        <?php if ($userRole == 'admin'): ?>

            <a href="add_staff.php">

                <i class="bi bi-people-fill"></i>

                <span>Users</span>

            </a>

        <?php endif; ?>


    </div>


    <div class="sidebar-bottom">

        <a
            href="logout.php"
            class="logout-link">

            <i class="bi bi-box-arrow-right"></i>

            <span>Logout</span>

        </a>

    </div>


</aside>



<!-- =====================================
     MAIN
====================================== -->

<main class="main">


    <header class="top-header">

        <div class="system-name">
            HM Hardware Warehouse Inventory System
        </div>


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

        </div>

    </header>



    <section class="content">


        <h1 class="page-title">
            Defect Monitoring
        </h1>


        <p class="page-subtitle">
            Record defective or damaged welding shop materials.
        </p>


        <div class="form-card">


            <div class="form-title">

                <i class="bi bi-tools"></i>

                Record Defective Material

            </div>


            <div class="form-subtitle">

                Record materials that are defective or damaged.

            </div>


            <div class="defect-info">

                <i class="bi bi-exclamation-triangle-fill"></i>

                <strong> Important:</strong>

                Recording a defect will automatically deduct
                the defective quantity and its corresponding
                value from the inventory.

            </div>



            <!-- =====================================
                 FORM
            ====================================== -->

            <form method="POST">


                <!-- MATERIAL -->

                <div class="mb-4">

                    <label class="form-label">

                        Material

                        <span class="text-danger">*</span>

                    </label>


                    <select
                        name="inventory_id"
                        class="form-select"
                        required>

                        <option value="">

                            Select material

                        </option>


                        <?php

                        if ($inventoryResult) {

                            while ($item = $inventoryResult->fetch_assoc()) {

                        ?>

                            <option
                                value="<?= $item['id'] ?>">

                                <?= htmlspecialchars(
                                    $item['material_name']
                                ) ?>

                                -
                                <?= htmlspecialchars(
                                    $item['category']
                                ) ?>

                                (Stock:
                                <?= $item['quantity'] ?>)

                            </option>

                        <?php

                            }

                        }

                        ?>

                    </select>

                </div>



                <!-- QUANTITY -->

                <div class="mb-4">

                    <label class="form-label">

                        Defective Quantity

                        <span class="text-danger">*</span>

                    </label>


                    <input
                        type="number"
                        name="quantity"
                        class="form-control"
                        min="1"
                        placeholder="Enter defective quantity"
                        required>

                </div>



                <!-- BUTTONS -->

                <button
                    type="submit"
                    name="save_defect"
                    class="btn btn-danger">

                    <i class="bi bi-tools"></i>

                    Record Defect

                </button>


                <a
                    href="inventory.php"
                    class="btn btn-light border ms-2">

                    Cancel

                </a>


            </form>



            <!-- =====================================
                 MESSAGE
            ====================================== -->

            <?php if ($message != ""): ?>

                <div
                    class="alert alert-<?= $messageType ?> mt-4 mb-0">

                    <?php if ($messageType == "success"): ?>

                        <i class="bi bi-check-circle-fill"></i>

                    <?php else: ?>

                        <i class="bi bi-exclamation-circle-fill"></i>

                    <?php endif; ?>


                    <?= htmlspecialchars($message) ?>

                </div>

            <?php endif; ?>


        </div>


    </section>


    <footer class="footer">

        © 2026 HM Hardware Warehouse Inventory System.
        All rights reserved.

    </footer>


</main>


</body>

</html>