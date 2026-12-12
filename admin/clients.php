<?php

declare(strict_types=1);

/**
 * Сторінка керування довідником клієнтів сервісного центру CyberFix.
 * Забезпечує реєстрацію, редагування, видалення, багатокритеріальну фільтрацію,
 * миттєвий AJAX-пошук та посторінкову навігацію.
 */

require_once '../includes/auth.php';
require_once '../includes/helpers.php';
require_once '../config/db.php';

checkAccess(['Superadmin', 'Operator']);

$isSuperadmin = (strtolower(trim((string)($_SESSION['admin_role'] ?? ''))) === 'superadmin');

// Обробка видалення клієнта (дозволено виключно Superadmin)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_client'])) {
    if (!$isSuperadmin) {
        setFlash('error', 'Access denied: only Superadmin can delete clients.');
        header('Location: clients.php');
        exit;
    }

    $clientId = (int)($_POST['client_id'] ?? 0);

    if ($clientId > 0) {
        try {
            $stmt = $pdo->prepare('DELETE FROM Clients WHERE client_id = :id');
            $stmt->execute(['id' => $clientId]);
            setFlash('success', 'Client deleted successfully!');
        } catch (PDOException $e) {
            // Захист цілісності: не можна видалити клієнта з прив'язаними пристроями чи замовленнями
            setFlash('error', 'Cannot delete client: they have registered devices or service orders!');
        }
    }

    header('Location: clients.php');
    exit;
}

// Обробка реєстрації нового клієнта
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_client'])) {
    $type  = (string)($_POST['client_type'] ?? 'Individual');
    $name  = trim((string)($_POST['name'] ?? ''));
    $phone = trim((string)($_POST['phone_number'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));

    $stmt = $pdo->prepare('
        INSERT INTO Clients (client_type, name, phone_number, email, registration_date)
        VALUES (:type, :name, :phone, :email, NOW())
    ');

    if ($stmt->execute([
        'type'  => $type,
        'name'  => $name,
        'phone' => $phone,
        'email' => $email,
    ])) {
        setFlash('success', "Client '{$name}' added successfully!");
    }

    header('Location: clients.php');
    exit;
}

// Обробка оновлення даних клієнта з модального вікна
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_client'])) {
    $clientId = (int)($_POST['client_id'] ?? 0);
    $type     = (string)($_POST['client_type'] ?? 'Individual');
    $name     = trim((string)($_POST['name'] ?? ''));
    $phone    = trim((string)($_POST['phone_number'] ?? ''));
    $email    = trim((string)($_POST['email'] ?? ''));

    $stmt = $pdo->prepare('
        UPDATE Clients
        SET client_type = :type, name = :name, phone_number = :phone, email = :email
        WHERE client_id = :id
    ');

    if ($stmt->execute([
        'type'  => $type,
        'name'  => $name,
        'phone' => $phone,
        'email' => $email,
        'id'    => $clientId,
    ])) {
        setFlash('success', "Client #{$clientId} updated successfully!");
    }

    header('Location: clients.php');
    exit;
}

// Формування параметрів фільтрації та живого пошуку
$searchQ    = trim((string)($_GET['q'] ?? ''));
$filterType = trim((string)($_GET['client_type'] ?? ''));
$dateFrom   = trim((string)($_GET['date_from'] ?? ''));
$dateTo     = trim((string)($_GET['date_to'] ?? ''));
$minOrders  = (int)($_GET['min_orders'] ?? 0);

$whereClauses = [];
$params       = [];

if ($searchQ !== '') {
    $whereClauses[]    = '(CAST(c.client_id AS CHAR) = :q_exact OR c.name LIKE :q_name OR c.phone_number LIKE :q_phone OR c.email LIKE :q_email)';
    $params['q_exact'] = ltrim($searchQ, '#');
    $params['q_name']  = '%' . $searchQ . '%';
    $params['q_phone'] = '%' . $searchQ . '%';
    $params['q_email'] = '%' . $searchQ . '%';
}

if (in_array($filterType, ['Individual', 'Corporate'], true)) {
    $whereClauses[]  = 'c.client_type = :ctype';
    $params['ctype'] = $filterType;
}

if ($dateFrom !== '') {
    $whereClauses[]      = 'DATE(c.registration_date) >= :date_from';
    $params['date_from'] = $dateFrom;
}

if ($dateTo !== '') {
    $whereClauses[]    = 'DATE(c.registration_date) <= :date_to';
    $params['date_to'] = $dateTo;
}

$whereSql  = count($whereClauses) > 0 ? 'WHERE ' . implode(' AND ', $whereClauses) : '';
$havingSql = $minOrders > 0 ? 'HAVING COUNT(o.order_id) >= :min_orders' : '';

// Підрахунок загальної кількості записів для пагінації
$perPage = 5;
$page    = max(1, (int)($_GET['page'] ?? 1));

$countStmt = $pdo->prepare("
    SELECT COUNT(*) FROM (
        SELECT c.client_id
        FROM Clients c
        LEFT JOIN Orders o ON c.client_id = o.client_id
        {$whereSql}
        GROUP BY c.client_id
        {$havingSql}
    ) AS sub
");
foreach ($params as $key => $val) {
    $countStmt->bindValue(':' . $key, $val);
}
if ($minOrders > 0) {
    $countStmt->bindValue(':min_orders', $minOrders, PDO::PARAM_INT);
}
$countStmt->execute();

$totalRows  = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

// Вибірка клієнтів поточної сторінки з кількістю замовлень
$clientsStmt = $pdo->prepare("
    SELECT c.*, COUNT(o.order_id) AS orders_count
    FROM Clients c
    LEFT JOIN Orders o ON c.client_id = o.client_id
    {$whereSql}
    GROUP BY c.client_id
    {$havingSql}
    ORDER BY c.client_id DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $key => $val) {
    $clientsStmt->bindValue(':' . $key, $val);
}
if ($minOrders > 0) {
    $clientsStmt->bindValue(':min_orders', $minOrders, PDO::PARAM_INT);
}
$clientsStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$clientsStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$clientsStmt->execute();
$clients = $clientsStmt->fetchAll();

// Отримання даних клієнта для модального вікна редагування
$editClient = null;
if (isset($_GET['edit_id'])) {
    $editId = (int)$_GET['edit_id'];
    $stmt   = $pdo->prepare('SELECT * FROM Clients WHERE client_id = :id');
    $stmt->execute(['id' => $editId]);
    $editClient = $stmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CyberFix Admin - Clients</title>
    <link rel="stylesheet" href="../assets/css/style_admin.css?v=7">
    <link rel="icon" type="image/png" href="../assets/img/logo.png">
</head>
<body>
    <div class="container min-page-height">
        <?php include '../includes/admin_header.php'; ?>

        <h1 class="page-title">Clients Directory</h1>
        <p class="page-subtitle">Manage registered individual and corporate customers</p>

        <?php renderFlash(); ?>

        <div class="admin-section-box">
            <h3>Filter Clients</h3>
            <form action="clients.php" method="GET" id="filterForm">
                <input type="hidden" name="q" id="filterHiddenQ" value="<?= htmlspecialchars($searchQ, ENT_QUOTES) ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="filterClientType">Client Type</label>
                        <select name="client_type" id="filterClientType">
                            <option value="">-- All Types --</option>
                            <option value="Individual" <?= $filterType === 'Individual' ? 'selected' : '' ?>>Individual</option>
                            <option value="Corporate" <?= $filterType === 'Corporate' ? 'selected' : '' ?>>Corporate</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="filterMinOrders">Min Orders Count</label>
                        <input type="number" min="0" name="min_orders" id="filterMinOrders" value="<?= $minOrders > 0 ? $minOrders : '' ?>" placeholder="e.g. 1">
                    </div>
                    <div class="form-group">
                        <label for="filterDateFrom">Registered From</label>
                        <input type="date" name="date_from" id="filterDateFrom" value="<?= htmlspecialchars($dateFrom, ENT_QUOTES) ?>">
                    </div>
                    <div class="form-group">
                        <label for="filterDateTo">Registered To</label>
                        <input type="date" name="date_to" id="filterDateTo" value="<?= htmlspecialchars($dateTo, ENT_QUOTES) ?>">
                    </div>
                </div>
                <div class="filter-actions-row">
                    <button type="submit" class="btn-primary">Apply Filters</button>
                    <a href="clients.php" class="btn-secondary">Reset All</a>
                </div>
            </form>

            <div class="search-bar-row">
                <div class="form-group search-input-wrap">
                    <label for="liveSearchInput">Search by ID, Name, Phone or Email</label>
                    <input type="text"
                           id="liveSearchInput"
                           name="q"
                           value="<?= htmlspecialchars($searchQ, ENT_QUOTES) ?>"
                           data-search-url="clients.php"
                           data-results-container="clientsResultsContainer"
                           data-filters="filterClientType,filterMinOrders,filterDateFrom,filterDateTo"
                           placeholder="Start typing #ID, name, +380... or email..."
                           autocomplete="off">
                </div>
                <button type="button" id="clearSearchBtn" class="btn-secondary <?= $searchQ === '' ? 'd-none' : '' ?>">Clear Search</button>
            </div>

            <div id="clientsResultsContainer">
                <h3 class="mt-20">Registered Clients (Found: <?= $totalRows ?>)</h3>
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Type</th>
                                <th>Full Name / Company</th>
                                <th>Phone</th>
                                <th>Email</th>
                                <th>Orders</th>
                                <th>Registration Date</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($clients) > 0): ?>
                                <?php foreach ($clients as $cl): ?>
                                    <tr>
                                        <td><strong>#<?= (int)$cl['client_id'] ?></strong></td>
                                        <td><?= htmlspecialchars((string)$cl['client_type']) ?></td>
                                        <td><?= htmlspecialchars((string)$cl['name']) ?></td>
                                        <td><?= htmlspecialchars((string)$cl['phone_number']) ?></td>
                                        <td><?= htmlspecialchars((string)($cl['email'] ?: '-')) ?></td>
                                        <td><span class="status-badge status-Ready"><?= (int)$cl['orders_count'] ?></span></td>
                                        <td><?= htmlspecialchars(date('Y-m-d', strtotime((string)$cl['registration_date']))) ?></td>
                                        <td>
                                            <div class="table-actions">
                                                <a href="clients.php?edit_id=<?= (int)$cl['client_id'] ?>" class="btn-primary btn-sm">Edit</a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="table-empty">No clients match your filter criteria.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php renderPagination($page, $totalPages, $_GET); ?>
            </div>
        </div>

        <div class="admin-section-box">
            <h3>Register New Client</h3>
            <form action="clients.php" method="POST">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="newClientType">Client Type</label>
                        <select name="client_type" id="newClientType">
                            <option value="Individual">Individual</option>
                            <option value="Corporate">Corporate</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="newClientName">Full Name or Company Name</label>
                        <input type="text" name="name" id="newClientName" required placeholder="e.g. Olena Kovalenko">
                    </div>
                    <div class="form-group">
                        <label for="newClientPhone">Phone Number</label>
                        <input type="text" name="phone_number" id="newClientPhone" required placeholder="e.g. +380971112233">
                    </div>
                    <div class="form-group">
                        <label for="newClientEmail">Email</label>
                        <input type="email" name="email" id="newClientEmail" placeholder="e.g. olena@gmail.com">
                    </div>
                </div>
                <button type="submit" name="add_client" class="btn-primary mt-20">Add Client</button>
            </form>
        </div>
    </div>

    <?php if ($editClient): ?>
        <div class="modal-overlay active">
            <div class="modal-content">
                <div class="modal-header">
                    <h3>Edit Client #<?= (int)$editClient['client_id'] ?></h3>
                    <a href="clients.php" class="close-btn">&times;</a>
                </div>
                <form action="clients.php" method="POST">
                    <input type="hidden" name="client_id" value="<?= (int)$editClient['client_id'] ?>">
                    <div class="form-grid">
                        <div class="form-group col-span-full">
                            <label for="editClientType">Client Type</label>
                            <select name="client_type" id="editClientType">
                                <option value="Individual" <?= $editClient['client_type'] === 'Individual' ? 'selected' : '' ?>>Individual</option>
                                <option value="Corporate" <?= $editClient['client_type'] === 'Corporate' ? 'selected' : '' ?>>Corporate</option>
                            </select>
                        </div>
                        <div class="form-group col-span-full">
                            <label for="editClientName">Name</label>
                            <input type="text" name="name" id="editClientName" value="<?= htmlspecialchars((string)$editClient['name'], ENT_QUOTES) ?>" required>
                        </div>
                        <div class="form-group col-span-full">
                            <label for="editClientPhone">Phone Number</label>
                            <input type="text" name="phone_number" id="editClientPhone" value="<?= htmlspecialchars((string)$editClient['phone_number'], ENT_QUOTES) ?>" required>
                        </div>
                        <div class="form-group col-span-full">
                            <label for="editClientEmail">Email</label>
                            <input type="email" name="email" id="editClientEmail" value="<?= htmlspecialchars((string)$editClient['email'], ENT_QUOTES) ?>">
                        </div>
                    </div>
                    <div class="btn-group mt-20 modal-footer-actions">
                        <?php if ($isSuperadmin): ?>
                            <button type="submit"
                                    name="delete_client"
                                    class="btn-danger"
                                    data-confirm="Are you sure you want to delete client #<?= (int)$editClient['client_id'] ?>?">
                                Delete Client
                            </button>
                        <?php else: ?>
                            <span></span>
                        <?php endif; ?>

                        <div class="flex-row">
                            <a href="clients.php" class="btn-secondary">Cancel</a>
                            <button type="submit" name="update_client" class="btn-primary">Save Changes</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <footer class="admin-footer">
        <div class="container">
            <p>&copy; 2026 CyberFix Technical Service Management. All rights reserved.</p>
        </div>
    </footer>

    <script src="../assets/js/admin.js?v=2"></script>
</body>
</html>
