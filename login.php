<?php

declare(strict_types=1);

/**
 * Сторінка автентифікації персоналу сервісного центру CyberFix.
 * Перевіряє облікові дані працівника, його робочий статус та перенаправляє відповідно до ролі.
 */

session_start();
require_once 'config/db.php';

$error = '';

// Перенаправлення вже авторизованого користувача на відповідну сторінку адмін-панелі
if (isset($_SESSION['admin_id'])) {
    $role = strtolower(trim((string)($_SESSION['admin_role'] ?? '')));
    $targetPage = ($role === 'accountant') ? 'admin/reports.php' : 'admin/index.php';
    header("Location: {$targetPage}");
    exit;
}

// Обробка форми входу в систему
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = trim((string)($_POST['password'] ?? ''));

    // Пошук облікового запису та перевірка поточного робочого статусу працівника
    $stmt = $pdo->prepare("
        SELECT
            a.admin_id,
            a.employee_id,
            a.password,
            a.role,
            CONCAT(e.first_name, ' ', e.last_name) AS full_name,
            e.work_status
        FROM Admins a
        JOIN Employees e ON a.employee_id = e.employee_id
        WHERE a.username = :user
    ");
    $stmt->execute(['user' => $username]);
    $admin = $stmt->fetch();

    if ($admin && password_verify($password, $admin['password'])) {
        if ($admin['work_status'] !== 'Active') {
            $error = 'Your employee account is not active.';
        } else {
            $_SESSION['admin_id']    = (int)$admin['admin_id'];
            $_SESSION['employee_id'] = (int)$admin['employee_id'];
            $_SESSION['admin_name']  = $admin['full_name'];
            $_SESSION['admin_role']  = $admin['role'];

            $role = strtolower(trim((string)$admin['role']));
            $targetPage = ($role === 'accountant') ? 'admin/reports.php' : 'admin/index.php';
            header("Location: {$targetPage}");
            exit;
        }
    } else {
        $error = 'Wrong login or password!';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CyberFix - Staff Login</title>
    <link rel="stylesheet" href="assets/css/style_admin.css?v=6">
    <link rel="icon" type="image/png" href="assets/img/logo.png">
</head>
<body>
    <div class="container login-wrapper">
        <div class="login-card">
            <div class="login-header">
                <img src="assets/img/logo.png" alt="CyberFix">
                <h2>CyberFix Control</h2>
                <p>Login for staff and admins</p>
            </div>

            <?php if ($error !== ''): ?>
                <div class="alert-message alert-danger login-alert">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form action="login.php" method="POST" class="login-form">
                <div class="form-group">
                    <label>Login</label>
                    <input type="text" name="username" required placeholder="admin">
                </div>
                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="password" required placeholder="••••••••">
                </div>
                <button type="submit" class="btn-primary login-btn">Sign In</button>
            </form>
        </div>
    </div>
</body>
</html>