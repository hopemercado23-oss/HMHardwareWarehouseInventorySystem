<?php
session_start();
include "config.php";
include "log_helper.php";

date_default_timezone_set('Asia/Manila');

// =====================================
// PROTECT PAGE
// =====================================

if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

$userName = $_SESSION['user'] ?? 'User';
$userRole = $_SESSION['role'] ?? 'staff';
$user_id  = $_SESSION['user_id'] ?? 0;

$message = '';
$messageType = '';

// =====================================
// CHANGE PASSWORD
// =====================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $currentPassword  = $_POST['current_password']  ?? '';
    $newPassword      = $_POST['new_password']      ?? '';
    $confirmPassword  = $_POST['confirm_password']  ?? '';

    // VALIDATION

    if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {

        $message = "Please fill in all fields.";
        $messageType = "danger";

    } elseif (strlen($newPassword) < 6) {

        $message = "New password must be at least 6 characters.";
        $messageType = "danger";

    } elseif ($newPassword !== $confirmPassword) {

        $message = "New password and confirm password do not match.";
        $messageType = "danger";

    } elseif (md5($currentPassword) === md5($newPassword)) {

        $message = "New password must be different from your current password.";
        $messageType = "danger";

    } else {

        // GET CURRENT USER

        $stmt = $conn->prepare("
            SELECT id, username, password
            FROM users
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0) {

            $message = "User not found.";
            $messageType = "danger";

        } else {

            $user = $result->fetch_assoc();

            // VERIFY CURRENT PASSWORD

            if (md5($currentPassword) !== $user['password']) {

                $message = "Current password is incorrect.";
                $messageType = "danger";

            } else {

                // UPDATE PASSWORD

                $newPasswordHash = md5($newPassword);

                $updateStmt = $conn->prepare("
                    UPDATE users
                    SET password = ?
                    WHERE id = ?
                ");

                $updateStmt->bind_param("si", $newPasswordHash, $user_id);

                if ($updateStmt->execute()) {

                    // LOG ACTIVITY

                    logActivity(
                        $conn,
                        'Password Changed',
                        $user['username'],
                        "User changed their password."
                    );

                    // FORCE LOGOUT

                    session_unset();
                    session_destroy();

                    // REDIRECT SA LOGIN WITH SUCCESS

                    header("Location: login.php?password_changed=1");
                    exit();

                } else {

                    $message = "Failed to update password. Please try again.";
                    $messageType = "danger";
                }

                $updateStmt->close();
            }
        }

        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Change Password</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="style.css?v=<?= time() ?>">

</head>

<body>

<!-- SIDEBAR -->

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
            <a href="add.php">
                <i class="bi bi-plus-circle-fill"></i>
                <span>Add Material</span>
            </a>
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


<!-- MAIN -->

<main class="main">

    <header class="top-header">

        <div class="system-name">
            HM Hardware Warehouse Inventory System
        </div>

        <div class="header-right">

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

                    <a href="change_password.php" class="profile-dropdown-item active">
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

        <!-- PAGE HEADER -->

        <div class="card-box">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

                <div>

                    <h2 class="page-title">
                        <i class="bi bi-key-fill"></i>
                        Change Password
                    </h2>

                    <p class="page-subtitle">
                        Update your account password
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

                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>

            </div>

        <?php endif; ?>


        <!-- FORM -->

        <div class="card-box">

            <div class="form-card">

                <form method="POST">

                    <!-- CURRENT PASSWORD -->

                    <div class="mb-3">

                        <label class="form-label">
                            Current Password
                        </label>

                        <div class="input-group">

                            <span class="input-group-text">
                                <i class="bi bi-lock-fill"></i>
                            </span>

                            <input
                                type="password"
                                name="current_password"
                                class="form-control"
                                placeholder="Enter current password"
                                required
                            >

                        </div>

                    </div>


                    <!-- NEW PASSWORD -->

                    <div class="mb-3">

                        <label class="form-label">
                            New Password
                        </label>

                        <div class="input-group">

                            <span class="input-group-text">
                                <i class="bi bi-key-fill"></i>
                            </span>

                            <input
                                type="password"
                                name="new_password"
                                class="form-control"
                                placeholder="Enter new password (min. 6 characters)"
                                minlength="6"
                                required
                            >

                        </div>

                    </div>


                    <!-- CONFIRM PASSWORD -->

                    <div class="mb-3">

                        <label class="form-label">
                            Confirm New Password
                        </label>

                        <div class="input-group">

                            <span class="input-group-text">
                                <i class="bi bi-key-fill"></i>
                            </span>

                            <input
                                type="password"
                                name="confirm_password"
                                class="form-control"
                                placeholder="Re-enter new password"
                                minlength="6"
                                required
                            >

                        </div>

                    </div>


                    <div class="divider"></div>


                    <!-- BUTTONS -->

                    <div class="d-flex gap-2">

                        <button type="submit"
                                class="btn btn-primary">

                            <i class="bi bi-check-circle"></i>
                            Update Password

                        </button>

                        <a href="dashboard.php"
                           class="btn btn-secondary">

                            Cancel

                        </a>

                    </div>

                </form>

            </div>

        </div>


        <!-- INFO BOX -->

        <div class="info-box">

            <i class="bi bi-info-circle-fill"></i>

            <div>
                <strong>Note:</strong>
                After changing your password, you will be logged out and need to log in again with your new password.
            </div>

        </div>


        <!-- FOOTER -->

        <footer class="footer">
            © 2026 HM Hardware Warehouse Inventory System.
            All rights reserved.
        </footer>

    </section>

</main>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>

document.addEventListener('DOMContentLoaded', function () {

    const profileToggle = document.getElementById('profileToggle');
    const profileDropdown = document.getElementById('profileDropdown');

    if (!profileToggle || !profileDropdown) return;

    profileToggle.addEventListener('click', function (e) {
        e.stopPropagation();
        profileDropdown.classList.toggle('show');
    });

    document.addEventListener('click', function (e) {
        if (!profileDropdown.contains(e.target) && !profileToggle.contains(e.target)) {
            profileDropdown.classList.remove('show');
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            profileDropdown.classList.remove('show');
        }
    });

});

</script>

</body>

</html>