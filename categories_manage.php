<?php
session_start();
include "config.php";
include "log_helper.php";

if (!isset($_SESSION['user']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit();
}

$userRole = $_SESSION['role'] ?? 'staff';
$userName = $_SESSION['user'] ?? 'User';

$addError = ''; 

// HANDLE ADD CATEGORY
if (isset($_POST['add_category']) && !empty($_POST['category_name'])) {
    $catName = trim($_POST['category_name']);
    $checkStmt = $conn->prepare("SELECT id FROM categories WHERE category_name = ?");
    $checkStmt->bind_param("s", $catName);
    $checkStmt->execute();
    
    if ($checkStmt->get_result()->num_rows > 0) {
        $addError = "Category already exists!";
    } else {
        $stmt = $conn->prepare("INSERT INTO categories (category_name) VALUES (?)");
        $stmt->bind_param("s", $catName);
        if ($stmt->execute()) {
            // INALIS ANG DASH, GINAWANG '—' AT INAYOS ANG FORMAT
            logActivity($conn, 'Category Added', '—', "Added new category: $catName");
            $_SESSION['message'] = "Category '$catName' added successfully!";
            $_SESSION['message_type'] = "success";
        }
        $stmt->close();
        header("Location: categories_manage.php");
        exit();
    }
    $checkStmt->close();
}

// HANDLE EDIT CATEGORY
if (isset($_POST['edit_category']) && !empty($_POST['category_name']) && !empty($_POST['edit_category_id'])) {
    $editId = intval($_POST['edit_category_id']);
    $catName = trim($_POST['category_name']);
    $checkStmt = $conn->prepare("SELECT id FROM categories WHERE category_name = ? AND id != ?");
    $checkStmt->bind_param("si", $catName, $editId);
    $checkStmt->execute();
    
    if ($checkStmt->get_result()->num_rows > 0) {
        $_SESSION['message'] = "Cannot update: Category '$catName' already exists.";
        $_SESSION['message_type'] = "danger";
    } else {
        $oldNameQuery = $conn->query("SELECT category_name FROM categories WHERE id = $editId");
        $oldName = $oldNameQuery->fetch_assoc()['category_name'] ?? 'Unknown';
        $stmt = $conn->prepare("UPDATE categories SET category_name = ? WHERE id = ?");
        $stmt->bind_param("si", $catName, $editId);
        if ($stmt->execute()) {
            // PINALITAN NG '—' ANG SUBJECT
            logActivity($conn, 'Category Updated', '—', "Updated category ID #$editId from '$oldName' to: '$catName'");
            $_SESSION['message'] = "Category updated successfully!";
            $_SESSION['message_type'] = "success";
        }
        $stmt->close();
    }
    $checkStmt->close();
    header("Location: categories_manage.php");
    exit();
}

// HANDLE DELETE CATEGORY
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $deleteId = intval($_GET['delete']);
    $nameCheck = $conn->query("SELECT category_name FROM categories WHERE id = $deleteId");
    $catNameToDelete = $nameCheck->fetch_assoc()['category_name'] ?? 'Unknown';

    $check = $conn->query("SELECT id FROM inventory WHERE category_id = $deleteId LIMIT 1");
    if ($check->num_rows > 0) {
        $otherId = $conn->query("SELECT id FROM categories WHERE category_name = 'Other'")->fetch_assoc()['id'] ?? 0;
        if ($otherId > 0) {
            $conn->query("UPDATE inventory SET category_id = $otherId WHERE category_id = $deleteId");
            $conn->query("DELETE FROM categories WHERE id = $deleteId");
            // PINALITAN NG '—' ANG SUBJECT
            logActivity($conn, 'Category Deleted', '—', "Deleted category '$catNameToDelete' and moved its items to 'Other'.");
        } else {
            $conn->query("INSERT INTO categories (category_name) VALUES ('Other')");
            $newOtherId = $conn->insert_id;
            $conn->query("UPDATE inventory SET category_id = $newOtherId WHERE category_id = $deleteId");
            $conn->query("DELETE FROM categories WHERE id = $deleteId");
            // PINALITAN NG '—' ANG SUBJECT
            logActivity($conn, 'Category Deleted', '—', "Deleted category '$catNameToDelete'. Created 'Other' and moved items.");
        }
    } else {
        $conn->query("DELETE FROM categories WHERE id = $deleteId");
        // PINALITAN NG '—' ANG SUBJECT
        logActivity($conn, 'Category Deleted', '—', "Deleted unused category: $catNameToDelete");
    }
    $_SESSION['message'] = "Category '$catNameToDelete' deleted.";
    $_SESSION['message_type'] = "success";
    header("Location: categories_manage.php");
    exit();
}

$message = $_SESSION['message'] ?? '';
$messageType = $_SESSION['message_type'] ?? '';
unset($_SESSION['message']);
unset($_SESSION['message_type']);

$categoriesResult = $conn->query("SELECT * FROM categories ORDER BY category_name ASC");
?>
<!DOCTYPE html>
<html>
<head>
    <title>Manage Categories</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="style.css?v=<?= time() ?>">
</head>
<body class="iframe-modal-body">

<section class="content iframe-content">

    <?php if ($message): ?>
        <div class="alert alert-<?= htmlspecialchars($messageType) ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Add Category Form -->
    <div class="card-box card-box-flat" style="display: block !important;">
        <h4 class="mb-3"><i class="bi bi-plus-circle text-primary"></i> Add New Category</h4>
        <form method="POST" class="row g-3" id="addCategoryForm">
            <div class="col-md-8">
                <input type="text" name="category_name" id="addCategoryInput" 
                       class="form-control <?= $addError ? 'is-invalid' : '' ?>" 
                       value="<?= $addError && isset($_POST['category_name']) ? htmlspecialchars($_POST['category_name']) : '' ?>" 
                       placeholder="Enter category name..." required autocomplete="off">
                
                <!-- ITO YUNG CONTAINER NG ERROR -->
                <div id="categoryError" class="text-danger mt-1 <?= $addError ? '' : 'd-none' ?>" style="font-size: 13px; font-weight: 500;">
                    <i class="bi bi-exclamation-triangle-fill"></i> <span id="errorText"><?= $addError ?></span>
                </div>
            </div>
            <div class="col-md-4">
                <button type="submit" name="add_category" id="addCategoryBtn" class="btn btn-primary w-100" <?= $addError ? 'disabled' : '' ?>>
                    <i class="bi bi-plus-circle"></i> Add Category
                </button>
            </div>
        </form>
    </div>

    <!-- Categories Table -->
    <div class="card-box card-box-flat mt-3">
        <h4 class="mb-3"><i class="bi bi-list text-primary"></i> Categories List</h4>
        <div class="table-responsive">
            <table class="table-modern">
                <thead>
                    <tr>
                        <th>Category Name</th>
                        <th class="text-start" style="width: 170px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($categoriesResult && $categoriesResult->num_rows > 0): ?>
                        <?php while ($row = $categoriesResult->fetch_assoc()): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($row['category_name']) ?></strong></td>
                                <td class="text-start">
                                    <button type="button" class="btn btn-secondary btn-sm btn-edit me-1" data-id="<?= $row['id'] ?>" data-name="<?= htmlspecialchars($row['category_name'], ENT_QUOTES) ?>">
                                        <i class="bi bi-pencil-square"></i> Edit
                                    </button>
                                    <a href="?delete=<?= $row['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Are you sure you want to delete this category?')">
                                        <i class="bi bi-trash"></i> Delete
                                    </a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="2" class="text-center text-muted empty-state-cell">
                                <i class="bi bi-inbox empty-state-icon"></i>
                                No categories found.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</section>

<!-- HIDDEN FORM PARA SA EDIT -->
<form id="editForm" method="POST" style="display: none;">
    <input type="hidden" name="edit_category" value="1">
    <input type="hidden" name="edit_category_id" id="edit_category_id">
    <input type="hidden" name="category_name" id="edit_category_name">
</form>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // EDIT SCRIPT
    document.querySelectorAll('.btn-edit').forEach(button => {
        button.addEventListener('click', function() {
            var id = this.getAttribute('data-id');
            var currentName = this.getAttribute('data-name');
            var newName = prompt("Edit Category Name:", currentName);
            if (newName !== null && newName.trim() !== "") {
                document.getElementById('edit_category_id').value = id;
                document.getElementById('edit_category_name').value = newName.trim();
                document.getElementById('editForm').submit();
            }
        });
    });

    // REAL-TIME VALIDATION SCRIPT
    const inputField = document.getElementById('addCategoryInput');
    const errorMsg = document.getElementById('categoryError');
    const submitBtn = document.getElementById('addCategoryBtn');

    inputField.addEventListener('input', function() {
        let categoryName = this.value.trim();

        if (categoryName === '') {
            inputField.classList.remove('is-invalid', 'is-valid');
            errorMsg.classList.add('d-none');
            submitBtn.disabled = false;
            return;
        }

        fetch('save_ajax.php?action=check_category&name=' + encodeURIComponent(categoryName))
            .then(response => response.json())
            .then(data => {
                if (data.exists) {
                    inputField.classList.add('is-invalid');
                    inputField.classList.remove('is-valid');
                    errorMsg.classList.remove('d-none');
                    
                    // ITO ANG PINAKA-SIGURADONG PARAAN PARA LUMABAS ANG TEXT
                    errorMsg.innerHTML = '<i class="bi bi-exclamation-triangle-fill"></i> Category already exists!';
                    
                    submitBtn.disabled = true; 
                } else {
                    inputField.classList.remove('is-invalid');
                    inputField.classList.add('is-valid');
                    errorMsg.classList.add('d-none');
                    submitBtn.disabled = false; 
                }
            })
            .catch(error => console.error('Error:', error));
    });
</script>
</body>
</html>