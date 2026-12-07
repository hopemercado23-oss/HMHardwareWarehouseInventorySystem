<?php
session_start();
include "config.php";
include "notification_helper.php"; // IDINAGDAG PARA SA NOTIFICATION BELL

if (!isset($_SESSION['user']) || $_SESSION['role'] != 'admin') {
?>
<!DOCTYPE html>
<html>
<head>
    <title>Access Denied</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css?v=<?= time() ?>">
</head>
<body class="bg-light">

<div class="container mt-5">
    <div class="alert alert-danger text-center p-5">
        <h2>⛔ Access Denied</h2>
        <p class="mt-3">You do not have permission to access this page.</p>
        <a href="dashboard.php" class="btn btn-primary mt-3">⬅ Back to Dashboard</a>
    </div>
</div>

</body>
</html>
<?php
exit();
}

// Kailangan ito para mabasa ng notification bell kung sino ang naka-login
$userId = $_SESSION['user_id'] ?? 0; 
$userRole = $_SESSION['role'] ?? 'staff';
$userName = $_SESSION['user'] ?? 'User';

$categoriesResult = $conn->query("
    SELECT *
    FROM categories
    ORDER BY
        CASE WHEN category_name = 'Other' THEN 1 ELSE 0 END,
        category_name ASC
");

$suppliersResult = $conn->query("
    SELECT
        id,
        supplier_name
    FROM suppliers
    ORDER BY supplier_name ASC
");
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Add Material</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <link rel="stylesheet" href="style.css?v=<?= time() ?>">

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>

<body>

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

            <a href="add.php" class="active">
                <i class="bi bi-plus-circle-fill"></i>
                <span>Add Material</span>
            </a>

            <a href="supplier.php">
                <i class="bi bi-truck"></i>
                <span>Supplier Management</span>
            </a>

        <?php endif; ?>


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


        <div class="card-box">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

                <div>

                    <h2 class="page-title">
                        <i class="bi bi-plus-circle"></i>
                        Add New Item
                    </h2>

                    <p class="page-subtitle">
                        Fill in the item details below.
                    </p>

                </div>


                <a href="dashboard.php" class="back-btn">

                    <i class="bi bi-arrow-left"></i>

                    Back to Dashboard

                </a>

            </div>

        </div>



        <div class="card-box">

            <div class="form-card">


                <form id="addForm">


                    <!-- MATERIAL NAME -->

                    <div class="mb-3">

                        <label class="form-label">
                            Material Name
                        </label>


                        <input
                            type="text"
                            name="material_name"
                            id="material_name"
                            class="form-control"
                            placeholder="Enter material name..."
                            required
                        >


                        <div
                            id="nameCheck"
                            style="font-size:13px;margin-top:4px;"
                        ></div>

                    </div>



                    <!-- CATEGORY -->

                    <div class="mb-3">

                        <label class="form-label">
                            Category
                        </label>


                        <select
                            name="category_id"
                            class="form-select"
                            required
                        >

                            <option value="" disabled selected hidden>
                                Select Category
                            </option>


                            <?php while ($cat = $categoriesResult->fetch_assoc()): ?>

                                <option value="<?= $cat['id'] ?>">

                                    <?= htmlspecialchars($cat['category_name']) ?>

                                </option>

                            <?php endwhile; ?>

                        </select>

                    </div>



                    <!-- SUPPLIER -->

                    <div class="mb-3">

                        <label class="form-label">
                            Supplier
                        </label>


                        <select
                            name="supplier_id"
                            class="form-select"
                            required
                        >

                            <option value="" disabled selected hidden>
                                Select Supplier
                            </option>


                            <?php if ($suppliersResult): ?>

                                <?php while ($supplier = $suppliersResult->fetch_assoc()): ?>

                                    <option
                                        value="<?= (int)$supplier['id'] ?>"
                                    >

                                        <?= htmlspecialchars($supplier['supplier_name']) ?>

                                    </option>

                                <?php endwhile; ?>

                            <?php endif; ?>

                        </select>

                    </div>



                    <!-- PRICE -->

                    <div class="mb-3">

                        <label class="form-label">
                            Price per Unit (₱)
                        </label>


                        <input
                            type="number"
                            name="price"
                            class="form-control"
                            placeholder="Enter price..."
                            step="0.01"
                            min="0"
                            required
                        >

                    </div>



                    <!-- INFO BOX -->

                    <div class="info-box">

                        <i class="bi bi-info-circle"></i>

                        <div>

                            <strong>Note:</strong>

                            New items will start with
                            <strong>0 stock</strong>.

                            Use the Stock feature to add inventory
                            using a Stock In transaction.

                        </div>

                    </div>



                    <div class="divider"></div>



                    <!-- BUTTONS -->

                    <button
                        type="submit"
                        class="btn btn-primary"
                    >

                        <i class="bi bi-check-circle"></i>

                        Save Item

                    </button>


                    <a
                        href="inventory.php"
                        class="btn btn-light border"
                    >

                        Cancel

                    </a>


                </form>

            </div>

        </div>



        <footer class="footer">

            © 2026 HM Hardware Warehouse Inventory System.
            All rights reserved.

        </footer>


    </section>

</main>



<script>

$(document).ready(function() {


    // =========================================
    // DUPLICATE MATERIAL CHECK
    // =========================================

    $("#material_name").on("blur", function() {

        var name = $(this).val().trim();


        if (name.length > 2) {

            $.ajax({

                url: "check_material.php",

                type: "GET",

                data: {
                    name: name
                },


                success: function(response) {

                    response = response.trim();


                    if (response === "exists") {

                        $("#nameCheck").html(
                            "<span class='text-danger'>⚠️ Material already exists!</span>"
                        );

                    } else {

                        $("#nameCheck").html(
                            "<span class='text-success'>✅ Available</span>"
                        );

                    }

                }

            });


        } else {

            $("#nameCheck").html("");

        }

    });



    // =========================================
    // ACTIVITY 3
    // ONE EVENT → MULTIPLE RESPONSES
    // =========================================

    $("#addForm").submit(function(e) {

        // EVENT
        e.preventDefault();


        $.ajax({

            url: "save_ajax.php",

            type: "POST",

            data: $(this).serialize(),


            success: function(response) {

                response = response.trim();


                if (response === "success") {


                    // =========================================
                    // EVENT DATA
                    // =========================================

                    const eventData = {

                        materialName:
                            $("#material_name")
                            .val()
                            .trim(),

                        categoryId:
                            $("select[name='category_id']")
                            .val(),

                        submittedAt:
                            new Date()
                            .toLocaleString()

                    };



                    // =========================================
                    // HANDLER 1
                    // =========================================

                    const handleMaterialAdded = (data) => {

                        console.log(
                            "Handler 1: Material added successfully"
                        );

                        console.log(
                            "Material:",
                            data.materialName
                        );

                    };



                    // =========================================
                    // HANDLER 2
                    // =========================================

                    const handleInventoryUpdate = (data) => {

                        console.log(
                            "Handler 2: Inventory event recorded"
                        );

                        console.log(
                            "Category ID:",
                            data.categoryId
                        );

                    };



                    // =========================================
                    // HANDLER 3
                    // =========================================

                    const handleEventTime = (data) => {

                        console.log(
                            "Handler 3: Event time recorded"
                        );

                        console.log(
                            "Submitted At:",
                            data.submittedAt
                        );

                    };



                    // =========================================
                    // ANONYMOUS / LAMBDA HANDLER
                    // =========================================

                    ((data) => {

                        console.log(
                            "Lambda: New material detected!"
                        );

                        console.log(
                            "Lambda Material:",
                            data.materialName
                        );

                    })(eventData);



                    // =========================================
                    // TRIGGER MULTIPLE HANDLERS
                    // =========================================

                    handleMaterialAdded(eventData);

                    handleInventoryUpdate(eventData);

                    handleEventTime(eventData);



                    // =========================================
                    // SUCCESS MESSAGE
                    // =========================================

                    Swal.fire({

                        icon: "success",

                        title: "Item Added!",

                        text:
                            "The material was successfully added with 0 stock.",

                        confirmButtonText: "OK"

                    }).then(function() {

                        window.location.href =
                            "inventory.php";

                    });


                }


                else if (response === "duplicate") {


                    Swal.fire({

                        icon: "warning",

                        title: "Duplicate Material!",

                        text:
                            "This material already exists in the inventory.",

                        confirmButtonText: "OK"

                    });


                }


                else {


                    Swal.fire({

                        icon: "error",

                        title: "Error",

                        text:
                            response ||
                            "Failed to save material.",

                        confirmButtonText: "OK"

                    });

                }

            },


            // =========================================
            // AJAX ERROR
            // =========================================

            error: function() {

                Swal.fire({

                    icon: "error",

                    title: "Server Error",

                    text:
                        "Unable to connect to the server.",

                    confirmButtonText: "OK"

                });

            }

        });

    });

});

</script>

</body>
</html>