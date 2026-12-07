<?php
session_start();
include "config.php";
include "log_helper.php"; // IDINAGDAG PARA SA LOGS
include "notification_helper.php"; // IDINAGDAG PARA SA NOTIFICATION BELL

if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

if ($_SESSION['role'] != 'admin') {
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
$message = "";

// =====================================
// DELETE USER LOGIC
// =====================================
if (isset($_POST['delete_user'])) {
    $delete_id = (int)$_POST['user_id'];

    $checkStmt = $conn->prepare("SELECT username, firstname, lastname FROM users WHERE id = ?");
    $checkStmt->bind_param("i", $delete_id);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    if ($checkRow = $checkResult->fetch_assoc()) {
        $deleted_username = $checkRow['username'];
        $deleted_fullname = trim(($checkRow['firstname'] ?? '') . ' ' . ($checkRow['lastname'] ?? ''));

        if ($deleted_username === $userName) {
            $message = "<div class='alert alert-danger'>You cannot delete your own account!</div>";
        } else {
            $delStmt = $conn->prepare("DELETE FROM users WHERE id = ?");
            $delStmt->bind_param("i", $delete_id);
            if ($delStmt->execute()) {
                logActivity(
                    $conn,
                    "Delete Staff",
                    '—',
                    "Deleted staff account: " . $deleted_username
                );
                $message = "<div class='alert alert-success'>User deleted successfully!</div>";
            } else {
                $message = "<div class='alert alert-danger'>Failed to delete user.</div>";
            }
            $delStmt->close();
        }
    }
    $checkStmt->close();
}

// =====================================
// EDIT USER LOGIC
// =====================================
if (isset($_POST['edit_user'])) {
    $edit_id = (int)$_POST['edit_user_id'];
    $edit_firstname = trim($_POST['edit_firstname']);
    $edit_lastname = trim($_POST['edit_lastname']);
    $edit_contact = trim($_POST['edit_contact_number']);
    $edit_username = trim($_POST['edit_username']);
    $edit_password_text = $_POST['edit_password'];

    $edit_firstname = ucfirst(strtolower($edit_firstname));
    $edit_lastname = ucfirst(strtolower($edit_lastname));

    if (!preg_match('/^[0-9]{11}$/', $edit_contact)) {
        $message = "<div class='alert alert-danger'>Contact number must be exactly 11 digits.</div>";
    } else if (!preg_match('/^[A-Z][a-zA-Z]*$/', $edit_firstname)) {
        $message = "<div class='alert alert-danger'>First name must start with a capital letter and contain letters only.</div>";
    } else if (!preg_match('/^[A-Z][a-zA-Z]*$/', $edit_lastname)) {
        $message = "<div class='alert alert-danger'>Last name must start with a capital letter and contain letters only.</div>";
    } else {
        $checkUser = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
        $checkUser->bind_param("si", $edit_username, $edit_id);
        $checkUser->execute();
        $checkUserResult = $checkUser->get_result();

        if ($checkUserResult->num_rows > 0) {
            $message = "<div class='alert alert-danger'>Username already exists!</div>";
        } else {
            if (!empty($edit_password_text)) {
                if (strlen($edit_password_text) < 8 || !preg_match('/[A-Z]/', $edit_password_text) || !preg_match('/[0-9]/', $edit_password_text)) {
                    $message = "<div class='alert alert-danger'>Password must be at least 8 characters and contain 1 capital letter and 1 number.</div>";
                } else {
                    $hashed_password = md5($edit_password_text);
                    $updateStmt = $conn->prepare("UPDATE users SET firstname = ?, lastname = ?, contact_number = ?, username = ?, password = ? WHERE id = ?");
                    $updateStmt->bind_param("sssssi", $edit_firstname, $edit_lastname, $edit_contact, $edit_username, $hashed_password, $edit_id);
                    
                    if ($updateStmt->execute()) {
                        logActivity($conn, "Edit Staff", '—', "Updated staff account: $edit_username");
                        $message = "<div class='alert alert-success'>User updated successfully!</div>";
                    } else {
                        $message = "<div class='alert alert-danger'>Failed to update user.</div>";
                    }
                    $updateStmt->close();
                }
            } else {
                $updateStmt = $conn->prepare("UPDATE users SET firstname = ?, lastname = ?, contact_number = ?, username = ? WHERE id = ?");
                $updateStmt->bind_param("ssssi", $edit_firstname, $edit_lastname, $edit_contact, $edit_username, $edit_id);
                
                if ($updateStmt->execute()) {
                    logActivity($conn, "Edit Staff", '—', "Updated staff account: $edit_username");
                    $message = "<div class='alert alert-success'>User updated successfully!</div>";
                } else {
                    $message = "<div class='alert alert-danger'>Failed to update user.</div>";
                }
                $updateStmt->close();
            }
        }
        $checkUser->close();
    }
}


// =====================================
// CREATE STAFF ACCOUNT
// =====================================
if (isset($_POST['create'])) {
    $firstname = trim($_POST['firstname']);
    $lastname = trim($_POST['lastname']);
    $contact_number = trim($_POST['contact_number']);
    $username = $_POST['username'];
    $password_text = $_POST['password'];

    $firstname = ucfirst(strtolower($firstname));
    $lastname = ucfirst(strtolower($lastname));

    if (!preg_match('/^[0-9]{11}$/', $contact_number)) {
        $message = "<div class='alert alert-danger'>Contact number must be exactly 11 digits.</div>";
    } else if (!preg_match('/^[A-Z][a-zA-Z]*$/', $firstname)) {
        $message = "<div class='alert alert-danger'>First name must start with a capital letter and contain letters only.</div>";
    } else if (!preg_match('/^[A-Z][a-zA-Z]*$/', $lastname)) {
        $message = "<div class='alert alert-danger'>Last name must start with a capital letter and contain letters only.</div>";
    } else if (strlen($password_text) < 8 || !preg_match('/[A-Z]/', $password_text) || !preg_match('/[0-9]/', $password_text)) {
        $message = "<div class='alert alert-danger'>Password must be at least 8 characters and contain 1 capital letter and 1 number.</div>";
    } else {
        $password = md5($password_text);
        $role = "staff";
        $check = $conn->query("SELECT * FROM users WHERE username='$username'");

        if ($check->num_rows > 0) {
            $message = "<div class='alert alert-danger'>Username already exists!</div>";
        } else {
            $sql = "INSERT INTO users (firstname, lastname, contact_number, username, password, role)
                    VALUES ('$firstname', '$lastname', '$contact_number', '$username', '$password', '$role')";

            if ($conn->query($sql)) {
                logActivity($conn, "Add Staff", '—', "Created staff account: " . $username);
                $message = "<div class='alert alert-success'>Staff account created successfully!</div>";
            } else {
                $message = "<div class='alert alert-danger'>Error creating account!</div>";
            }
        }
    }
}

// =====================================
// GET ALL SYSTEM USERS
// =====================================
$users = $conn->query("
    SELECT id, firstname, lastname, contact_number, username, role
    FROM users
    ORDER BY id DESC
");

$showAddModal = isset($_POST['create']);
$showEditModal = isset($_POST['edit_user']);
?>

<!DOCTYPE html>
<html>
<head>
    <title>User Management</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="style.css?v=<?= time() ?>">
</head>

<body>

<aside class="sidebar">
    <div class="brand">
        <div class="brand-icon"><i class="bi bi-tools"></i></div>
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
            <a href="logs.php"><i class="bi bi-clock-history"></i><span>Logs</span></a>
            <a href="add_staff.php" class="active"><i class="bi bi-people-fill"></i><span>Users</span></a>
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
                    <div class="profile-name"><?= htmlspecialchars(ucfirst($userName)) ?></div>
                    <div class="profile-role"><?= htmlspecialchars(ucfirst($userRole)) ?></div>
                </div>
                <i class="bi bi-chevron-down"></i>
            </div>
        </div>
    </header>

    <section class="content">
        <div class="card-box">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h2 class="page-title"><i class="bi bi-people-fill"></i> User Management</h2>
                    <p class="page-subtitle">Manage system users and staff accounts</p>
                </div>
                <a href="dashboard.php" class="back-btn"><i class="bi bi-arrow-left"></i> Back to Dashboard</a>
            </div>
        </div>

        <div class="overview-card">
            <div class="overview-header">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h3 class="overview-title mb-0"><i class="bi bi-people-fill"></i> System Users</h3>
                    <button type="button" class="btn btn-primary supplier-add-trigger" data-bs-toggle="modal" data-bs-target="#addStaffModal">
                        <i class="bi bi-plus-circle me-1"></i> Add Staff
                    </button>
                </div>
            </div>

            <div class="overview-body">
                <?= $message ?>
                <div class="table-responsive">
                    <table class="table-modern">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Full Name</th>
                                <th>Contact Number</th>
                                <th>Username</th>
                                <th>Role</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($users && $users->num_rows > 0): ?>
                                <?php while ($user = $users->fetch_assoc()): ?>
                                    <?php
                                    $fullName = trim(($user['firstname'] ?? '') . ' ' . ($user['lastname'] ?? ''));
                                    ?>
                                    <tr>
                                        <td><?= (int)$user['id'] ?></td>
                                        <td><strong><?= htmlspecialchars($fullName !== '' ? $fullName : '—') ?></strong></td>
                                        <td><?= htmlspecialchars($user['contact_number'] ?? '—') ?></td>
                                        <td><?= htmlspecialchars($user['username'] ?? '—') ?></td>
                                        <td>
                                            <?php if (($user['role'] ?? '') === 'admin'): ?>
                                                <span class="badge-modern badge-admin">Admin</span>
                                            <?php else: ?>
                                                <span class="badge-modern badge-staff">Staff</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <button type="button" class="btn btn-warning btn-sm btn-edit-user me-1" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#editStaffModal"
                                                    data-id="<?= (int)$user['id'] ?>"
                                                    data-firstname="<?= htmlspecialchars($user['firstname'] ?? '', ENT_QUOTES) ?>"
                                                    data-lastname="<?= htmlspecialchars($user['lastname'] ?? '', ENT_QUOTES) ?>"
                                                    data-contact="<?= htmlspecialchars($user['contact_number'] ?? '', ENT_QUOTES) ?>"
                                                    data-username="<?= htmlspecialchars($user['username'] ?? '', ENT_QUOTES) ?>"
                                                    style="border-radius: 6px; padding: 6px 12px; font-size: 12px;">
                                                <i class="bi bi-pencil-square"></i> Edit
                                            </button>

                                            <form method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this user?');">
                                                <input type="hidden" name="user_id" value="<?= (int)$user['id'] ?>">
                                                <button type="submit" name="delete_user" class="btn btn-danger btn-sm" style="border-radius: 6px; padding: 6px 12px; font-size: 12px;">
                                                    <i class="bi bi-trash"></i> Delete
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center py-4 text-muted">No users found.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ADD STAFF MODAL -->
        <div class="modal fade" id="addStaffModal" tabindex="-1" aria-labelledby="addStaffModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered supplier-add-dialog">
                <div class="modal-content supplier-add-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="addStaffModalLabel"><i class="bi bi-person-plus-fill"></i> Create Staff Account</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label">First Name</label>
                                <input type="text" name="firstname" class="form-control" placeholder="Enter first name" pattern="[A-Za-z]+" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Last Name</label>
                                <input type="text" name="lastname" class="form-control" placeholder="Enter last name" pattern="[A-Za-z]+" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Contact Number</label>
                                <input type="text" name="contact_number" class="form-control" placeholder="Enter 11-digit contact number" maxlength="11" pattern="[0-9]{11}" oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 11);" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Username</label>
                                <input type="text" name="username" class="form-control" placeholder="Enter username" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Password</label>
                                <input type="password" name="password" id="password" class="form-control" placeholder="Enter password" onkeyup="checkPasswordStrength()" required>
                                <small id="passwordMessage"></small>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" name="create" class="btn btn-primary"><i class="bi bi-plus-circle"></i> Create Staff</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- EDIT STAFF MODAL -->
        <div class="modal fade" id="editStaffModal" tabindex="-1" aria-labelledby="editStaffModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered supplier-add-dialog">
                <div class="modal-content supplier-add-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="editStaffModalLabel"><i class="bi bi-pencil-square"></i> Edit Staff Account</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <form method="POST">
                            <input type="hidden" name="edit_user_id" id="edit_user_id">
                            
                            <div class="mb-3">
                                <label class="form-label">First Name</label>
                                <input type="text" name="edit_firstname" id="edit_firstname" class="form-control" placeholder="Enter first name" pattern="[A-Za-z]+" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Last Name</label>
                                <input type="text" name="edit_lastname" id="edit_lastname" class="form-control" placeholder="Enter last name" pattern="[A-Za-z]+" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Contact Number</label>
                                <input type="text" name="edit_contact_number" id="edit_contact_number" class="form-control" placeholder="Enter 11-digit contact number" maxlength="11" pattern="[0-9]{11}" oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 11);" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Username</label>
                                <input type="text" name="edit_username" id="edit_username" class="form-control" placeholder="Enter username" required>
                            </div>
                            
                            <!-- INAYOS: Nilagyan ng input-group at eye icon -->
                            <div class="mb-3">
                                <label class="form-label">New Password (Optional)</label>
                                <div class="input-group">
                                    <input type="password" name="edit_password" id="edit_password_input" class="form-control" placeholder="Leave blank to keep current password">
                                    <span class="input-group-text" id="toggleEditPassword" style="cursor: pointer; background-color: #fafbfc; border-left: none;">
                                        <i class="bi bi-eye-slash" id="editEyeIcon"></i>
                                    </span>
                                </div>
                                <small class="text-muted" style="font-size: 11px;">Must be 8+ characters, 1 capital, 1 number.</small>
                            </div>

                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" name="edit_user" class="btn btn-primary"><i class="bi bi-save"></i> Save Changes</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <footer class="footer">
            © 2026 HM Hardware Warehouse Inventory System. All rights reserved.
        </footer>
    </section>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
function checkPasswordStrength() {
    let password = document.getElementById("password").value;
    let message = document.getElementById("passwordMessage");

    if (password.length < 8) {
        message.innerHTML = "❌ Weak password. Use at least 8 characters.";
        message.style.color = "red";
    } else if (!/[A-Z]/.test(password) || !/[0-9]/.test(password)) {
        message.innerHTML = "⚠ Add at least 1 capital letter and 1 number";
        message.style.color = "orange";
    } else {
        message.innerHTML = "✅ Strong password";
        message.style.color = "green";
    }

    if (password === "") {
        message.innerHTML = "";
    }
}

document.addEventListener('DOMContentLoaded', function() {
    
    // POPULATE EDIT MODAL
    document.querySelectorAll('.btn-edit-user').forEach(button => {
        button.addEventListener('click', function() {
            const id = this.getAttribute('data-id');
            const firstname = this.getAttribute('data-firstname');
            const lastname = this.getAttribute('data-lastname');
            const contact = this.getAttribute('data-contact');
            const username = this.getAttribute('data-username');

            document.getElementById('edit_user_id').value = id;
            document.getElementById('edit_firstname').value = firstname;
            document.getElementById('edit_lastname').value = lastname;
            document.getElementById('edit_contact_number').value = contact;
            document.getElementById('edit_username').value = username;
            
            // Clear password field every time edit modal opens
            document.getElementById('edit_password_input').value = '';
            // Reset eye icon to hidden
            document.getElementById('edit_password_input').setAttribute('type', 'password');
            document.getElementById('editEyeIcon').classList.remove('bi-eye');
            document.getElementById('editEyeIcon').classList.add('bi-eye-slash');
        });
    });

    // TOGGLE PASSWORD SA EDIT MODAL
    const toggleEditPassword = document.getElementById('toggleEditPassword');
    const editPasswordInput = document.getElementById('edit_password_input');
    const editEyeIcon = document.getElementById('editEyeIcon');

    if (toggleEditPassword && editPasswordInput && editEyeIcon) {
        toggleEditPassword.addEventListener('click', function () {
            const type = editPasswordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            editPasswordInput.setAttribute('type', type);
            
            if (type === 'text') {
                editEyeIcon.classList.remove('bi-eye-slash');
                editEyeIcon.classList.add('bi-eye');
            } else {
                editEyeIcon.classList.remove('bi-eye');
                editEyeIcon.classList.add('bi-eye-slash');
            }
        });
    }

    // Reopen Add Modal after submission
    <?php if ($showAddModal): ?>
        let addStaffModal = new bootstrap.Modal(document.getElementById("addStaffModal"));
        addStaffModal.show();
    <?php endif; ?>

    // Reopen Edit Modal after submission
    <?php if ($showEditModal): ?>
        let editStaffModal = new bootstrap.Modal(document.getElementById("editStaffModal"));
        editStaffModal.show();
    <?php endif; ?>
});

</script>

<!-- NOTIFICATION BELL SCRIPT -->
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
});
</script>

</body>
</html>