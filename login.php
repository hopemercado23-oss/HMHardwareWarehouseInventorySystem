<?php
session_start();
include "config.php";
include "log_helper.php"; // IDINAGDAG PARA SA LOGS

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = $_POST['username'];
    $password = md5($_POST['password']);

    $sql = "SELECT * FROM users WHERE username='$username' AND password='$password'";
    $result = $conn->query($sql);

    if ($result->num_rows == 1) {
        $user = $result->fetch_assoc();

        $_SESSION['user'] = $user['username'];
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['role'] = $user['role'];

        $user_id = $user['id'];
        $username = $user['username'];
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

        $stmt = $conn->prepare("
            INSERT INTO login_logs
            (user_id, username, action, ip_address)
            VALUES (?, ?, 'login', ?)
        ");

        $stmt->bind_param("iss", $user_id, $username, $ip);
        $stmt->execute();
        $stmt->close();

        // IDINAGDAG: I-save sa Activity Logs
        logActivity($conn, 'User Login', '—', "Successfully logged into the system.");
        
        header("Location: dashboard.php");
        exit();

    } else {
        $error = "Invalid username or password!";
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | HM Hardware Warehouse Inventory System</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="style.css?v=<?= time() ?>">
    
    <style>
        /* Custom tweaks para sa login page */
        .input-group:focus-within .input-group-text {
            border-color: #1478ff;
            color: #1478ff;
        }
        #togglePassword:hover {
            background-color: #e2e6ee !important;
            color: #1478ff !important;
        }
        .login-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(20, 120, 255, 0.35) !important;
            transition: all 0.3s ease;
        }
    </style>
</head>

<body class="login-page">

    <div class="login-bg-circle one"></div>
    <div class="login-bg-circle two"></div>

    <div class="login-wrapper">

        <div class="login-card">

            <div class="login-brand">

                <div class="login-brand-icon">
                    <i class="bi bi-tools"></i>
                </div>

                <h1 class="login-brand-title">
                    HM HARDWARE WAREHOUSE
                </h1>

                <p class="login-brand-subtitle">
                    INVENTORY MANAGEMENT SYSTEM
                </p>

            </div>

            <div class="login-heading">

                <h3>
                    Welcome Back
                </h3>

                <p>
                    Sign in to access your inventory system
                </p>

            </div>

            <?php if (isset($_GET['password_changed'])): ?>
                <div class="login-success">
                    <i class="bi bi-check-circle-fill"></i>
                    <span>Password changed successfully! Please log in with your new password.</span>
                </div>
            <?php endif; ?>

            <?php if (isset($error)): ?>
                <div class="alert alert-danger login-error">
                    <i class="bi bi-exclamation-circle me-1"></i>
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" id="loginForm">

                <div class="mb-3">
                    <label class="form-label">Username</label>
                    <div class="input-group">
                        <span class="input-group-text">
                            <i class="bi bi-person"></i>
                        </span>
                        <input
                            type="text"
                            name="username"
                            class="form-control"
                            placeholder="Enter username"
                            autocomplete="username"
                            required
                        >
                    </div>
                </div>

                <div class="mb-4"> <!-- Pinalitan ng mb-4 para may konting space bago ang Login button -->
                    <label class="form-label">Password</label>
                    <div class="input-group">
                        <span class="input-group-text">
                            <i class="bi bi-lock"></i>
                        </span>
                        <input
                            type="password"
                            name="password"
                            id="passwordInput"
                            class="form-control"
                            placeholder="Enter password"
                            autocomplete="current-password"
                            required
                        >
                        <!-- Eye Icon para sa Show/Hide Password -->
                        <span class="input-group-text" id="togglePassword" style="cursor: pointer; background-color: #fafbfc; border-left: none;">
                            <i class="bi bi-eye-slash" id="eyeIcon"></i>
                        </span>
                    </div>
                </div>

                <button type="submit" class="login-button" id="loginBtn">
                    <i class="bi bi-box-arrow-in-right" id="btnIcon"></i>
                    <span id="btnText">Login</span>
                </button>

            </form>

            <div class="login-footer">
                © 2026 HM Hardware Warehouse Inventory System.
                All rights reserved.
            </div>

        </div>

    </div>

    <!-- JAVASCRIPT PARA SA SHOW/HIDE AT LOADING SPINNER -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            
            // 1. SHOW/HIDE PASSWORD
            const togglePassword = document.getElementById('togglePassword');
            const passwordInput = document.getElementById('passwordInput');
            const eyeIcon = document.getElementById('eyeIcon');

            togglePassword.addEventListener('click', function () {
                // Toggle the type attribute
                const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordInput.setAttribute('type', type);
                
                // Toggle the eye / eye-slash icon
                if (type === 'text') {
                    eyeIcon.classList.remove('bi-eye-slash');
                    eyeIcon.classList.add('bi-eye');
                } else {
                    eyeIcon.classList.remove('bi-eye');
                    eyeIcon.classList.add('bi-eye-slash');
                }
            });

            // 2. LOADING SPINNER SA LOGIN BUTTON
            const loginForm = document.getElementById('loginForm');
            const loginBtn = document.getElementById('loginBtn');
            const btnIcon = document.getElementById('btnIcon');
            const btnText = document.getElementById('btnText');

            loginForm.addEventListener('submit', function() {
                // Palitan ang icon ng spinner at text
                btnIcon.className = 'spinner-border spinner-border-sm me-2';
                btnIcon.setAttribute('role', 'status');
                btnIcon.setAttribute('aria-hidden', 'true');
                btnText.textContent = 'Logging in...';
                
                // I-disable ang button para hindi ma-double click
                loginBtn.style.opacity = '0.8';
                loginBtn.style.pointerEvents = 'none';
            });

        });
    </script>

</body>

</html>