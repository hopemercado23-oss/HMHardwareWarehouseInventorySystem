<?php
session_start();
include "config.php";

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

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: inventory.php");
    exit();
}

$id = intval($_GET['id']);
$stmt = $conn->prepare("SELECT * FROM inventory WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows == 0) {
    die("Material not found.");
}
$row = $result->fetch_assoc();

// If category_id is NULL, try to get from old category column
if (!isset($row['category_id']) || $row['category_id'] == 0) {
    $catCheck = $conn->query("SELECT id FROM categories WHERE category_name = '" . $conn->real_escape_string($row['category'] ?? '') . "' LIMIT 1");
    if ($catCheck->num_rows > 0) {
        $catRow = $catCheck->fetch_assoc();
        $row['category_id'] = $catRow['id'];
        $conn->query("UPDATE inventory SET category_id = {$row['category_id']} WHERE id = $id");
    } else {
        $otherCheck = $conn->query("SELECT id FROM categories WHERE category_name = 'Other' LIMIT 1");
        if ($otherCheck->num_rows > 0) {
            $otherRow = $otherCheck->fetch_assoc();
            $row['category_id'] = $otherRow['id'];
            $conn->query("UPDATE inventory SET category_id = {$row['category_id']} WHERE id = $id");
        }
    }
}

$batchQuery = $conn->query("SELECT COUNT(*) AS total_batches, SUM(remaining_quantity) AS total_remaining, AVG(price) AS avg_price FROM inventory_batches WHERE inventory_id = $id AND remaining_quantity > 0");
$batchInfo = $batchQuery->fetch_assoc();

$valueQuery = $conn->query("
    SELECT 
        COALESCE(SUM(remaining_quantity * price), 0) AS total_value
    FROM inventory_batches 
    WHERE inventory_id = $id 
      AND remaining_quantity > 0
");
$totalBatchValue = $valueQuery->fetch_assoc()['total_value'] ?? 0;

$userRole = $_SESSION['role'] ?? 'staff';
$userName = $_SESSION['user'] ?? 'User';

?>
<!DOCTYPE html>
<html>
<head>
    <title>Edit Material</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="style.css?v=<?= time() ?>">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<!-- Ibinabalik ang flex para umabot sa dulo at hindi mag-scroll ang buong page -->
<body style="background-color: #fff; margin: 0; padding: 0; height: 100vh; display: flex; flex-direction: column; overflow: hidden;">

    <div class="container-fluid" style="padding: 30px !important; display: flex; flex-direction: column; flex-grow: 1; overflow-y: auto;">
        
        <form id="editForm" style="display: flex; flex-direction: column; flex-grow: 1;">
            <input type="hidden" name="id" value="<?= intval($row['id']) ?>">
            
            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <div style="background-color: #eefbf3; border-left: 4px solid #198754; border-radius: 6px; padding: 14px 16px; height: 100%;">
                        <div style="font-size: 12px; color: #64748b; font-weight: 500; margin-bottom: 4px;">Current Quantity</div>
                        <div style="font-size: 16px; color: #1e293b; font-weight: 700;"><?= intval($row['quantity']) ?></div>
                        <small class="text-muted" style="font-size:11px;">Change via Stock In/Out</small>
                    </div>
                </div>
                <div class="col-md-6">
                    <div style="background-color: #eefbf3; border-left: 4px solid #198754; border-radius: 6px; padding: 14px 16px; height: 100%;">
                        <div style="font-size: 12px; color: #64748b; font-weight: 500; margin-bottom: 4px;">Total Value</div>
                        <div style="font-size: 16px; color: #1e293b; font-weight: 700;" class="text-success">₱<?= number_format($totalBatchValue, 2) ?></div>
                        <small class="text-muted" style="font-size:11px;">Based on current batches</small>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-12 mb-3">
                    <label class="form-label" style="font-weight: 600; font-size: 14px; color: #1a2332; margin-bottom: 6px;">Material Name</label>
                    <input type="text" name="material_name" value="<?= htmlspecialchars($row['material_name'], ENT_QUOTES, 'UTF-8') ?>" class="form-control" style="font-size: 14px; padding: 10px 14px; border-radius: 8px; border: 1px solid #e2e6ee; width: 100%;" required>
                </div>
                
                <div class="col-md-6 mb-4">
                    <label class="form-label" style="font-weight: 600; font-size: 14px; color: #1a2332; margin-bottom: 6px;">Category</label>
                    <?php
                    $categoriesResult = $conn->query("SELECT * FROM categories ORDER BY CASE WHEN category_name = 'Other' THEN 1 ELSE 0 END, category_name ASC");
                    ?>
                    <select name="category_id" class="form-select" style="font-size: 14px; padding: 10px 14px; border-radius: 8px; border: 1px solid #e2e6ee; width: 100%;" required>
                        <?php while ($cat = $categoriesResult->fetch_assoc()): ?>
                            <option value="<?= $cat['id'] ?>" <?= ($cat['id'] == ($row['category_id'] ?? 0)) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cat['category_name']) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <div class="col-md-6 mb-4">
                    <label class="form-label" style="font-weight: 600; font-size: 14px; color: #1a2332; margin-bottom: 6px;">Price</label>
                    <div class="input-group">
                        <span class="input-group-text" style="font-size: 14px; padding: 10px 14px; border-radius: 8px 0 0 8px; border: 1px solid #e2e6ee; background: #fafbfc;">₱</span>
                        <input type="number" step="0.01" min="0" name="price" id="priceInput" value="<?= htmlspecialchars($row['price'], ENT_QUOTES, 'UTF-8') ?>" class="form-control" style="font-size: 14px; padding: 10px 14px; border-radius: 0 8px 8px 0; border: 1px solid #e2e6ee; border-left: none;" required>
                    </div>
                    
                    <div id="pricePreview" class="mt-2"></div>
                </div>
            </div>

            <!-- Ibinabalik ang mt-auto para dumikit sa baba, nilagyan ng icon ang cancel -->
            <div class="d-flex gap-2 pt-3 mt-auto border-top">
                <button type="submit" class="btn btn-primary px-4 py-2" style="font-weight: 600; font-size: 14px; border-radius: 8px;">
                    <i class="bi bi-save"></i> Update Material
                </button>
                <a href="inventory.php" class="btn px-3 py-2" style="font-weight: 600; font-size: 13px; border-radius: 8px; background-color: #e2e8f0; color: #475569; border: none; display: inline-flex; align-items: center; gap: 6px;">
                    <i class="bi bi-x-circle"></i> Cancel
                </a>
            </div>
        </form>

    </div>

<script>
$(document).ready(function(){
    const initialMaterialName = $('input[name="material_name"]').val();
    const initialCategoryId = $('select[name="category_id"]').val();
    const initialPrice = $('input[name="price"]').val();

    const priceInput = document.getElementById('priceInput');
    const currentPrice = parseFloat(priceInput.value) || 0;
    const previewBox = document.getElementById('pricePreview');

    priceInput.addEventListener('input', function() {
        const newPrice = parseFloat(this.value) || 0;
        const diff = newPrice - currentPrice;
        if (newPrice > 0 && newPrice !== currentPrice) {
            previewBox.style.display = 'block';
            previewBox.innerHTML = `
                <div class="p-2 border rounded bg-light">
                    <strong class="text-primary">ⓘ Price Change Preview:</strong><br>
                    <div class="mt-1" style="font-size: 13px;">Old Price: <span class="text-danger fw-bold">₱${currentPrice.toFixed(2)}</span></div>
                    <div style="font-size: 13px;">New Price: <span class="text-success fw-bold">₱${newPrice.toFixed(2)}</span></div>
                    <div class="fw-bold mt-1" style="font-size: 13px;">Change: <span class="${diff > 0 ? 'text-success' : 'text-danger'}">${diff > 0 ? '+' : ''}₱${diff.toFixed(2)}</span></div>
                </div>
            `;
        } else {
            previewBox.style.display = 'none';
        }
    });

    $("#editForm").submit(function(e){
        e.preventDefault();

        const currentMaterialName = $('input[name="material_name"]').val();
        const currentCategoryId = $('select[name="category_id"]').val();
        const currentPriceVal = $('input[name="price"]').val();

        if (
            currentMaterialName === initialMaterialName &&
            currentCategoryId === initialCategoryId &&
            currentPriceVal === initialPrice
        ) {
            Swal.fire({
                icon: "info",
                title: "No Changes",
                text: "You didn't change any information.",
                confirmButtonText: "OK",
                heightAuto: false 
            });
            return; 
        }

        $.ajax({
            url: "update_ajax.php",
            type: "POST",
            data: $(this).serialize(),
            success: function(response){
                response = $.trim(response);
                if(response == "success"){
                    Swal.fire({
                        icon: "success",
                        title: "Updated!",
                        text: "Material information updated successfully.",
                        confirmButtonText: "OK",
                        heightAuto: false
                    }).then(() => {
                        window.location.href = "inventory.php";
                    });
                } else {
                    Swal.fire({
                        icon: "error",
                        title: "Error",
                        text: response || "Failed to update material. Please check the server log.",
                        confirmButtonText: "OK",
                        heightAuto: false
                    });
                }
            },
            error: function(xhr, status, error){
                Swal.fire({
                    icon: "error",
                    title: "Server Error",
                    text: "Unable to connect to the server. Error: " + error,
                    confirmButtonText: "OK",
                    heightAuto: false
                });
            }
        });
    });
});
</script>
</body>
</html>