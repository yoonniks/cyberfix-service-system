<?php

declare(strict_types=1);

/**
 * Сторінка керування каталогом послуг сервісного центру CyberFix.
 * Забезпечує додавання, редагування, видалення послуг (для Superadmin),
 * фільтрацію за категорією, типом пристрою та ціною, живий пошук і пагінацію.
 */

require_once '../includes/auth.php';
require_once '../includes/helpers.php';
require_once '../config/db.php';

checkAccess(['Superadmin', 'Operator']);

$isSuperadmin = (strtolower(trim((string)($_SESSION['admin_role'] ?? ''))) === 'superadmin');

// Обробка видалення послуги (дозволено виключно Superadmin)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_service'])) {
    if (!$isSuperadmin) {
        setFlash('error', 'Access denied: only Superadmin can modify the service catalog.');
        header('Location: services.php');
        exit;
    }

    $serviceId = (int)($_POST['service_id'] ?? 0);

    if ($serviceId > 0) {
        try {
            $stmt = $pdo->prepare('DELETE FROM Services WHERE service_id = :id');
            $stmt->execute(['id' => $serviceId]);
            setFlash('success', 'Service deleted successfully!');
        } catch (PDOException $e) {
            // Захист цілісності: послуга використовується в замовленнях або журналі робіт
            setFlash('error', 'Cannot delete service: it is linked to existing orders!');
        }
    }

    header('Location: services.php');
    exit;
}

// Обробка додавання нової послуги в каталог
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_service'])) {
    if (!$isSuperadmin) {
        setFlash('error', 'Access denied: only Superadmin can modify the service catalog.');
        header('Location: services.php');
        exit;
    }

    $name    = trim((string)($_POST['service_name'] ?? ''));
    $desc    = trim((string)($_POST['description'] ?? ''));
    $price   = (float)($_POST['base_price'] ?? 0);
    $hours   = (float)($_POST['estimated_hours'] ?? 0);
    $typeId  = (int)($_POST['type_id'] ?? 0);
    $visible = isset($_POST['is_visible_on_website']) ? 1 : 0;

    $stmt = $pdo->prepare('
        INSERT INTO Services (type_id, service_name, description, base_price, estimated_hours, is_visible_on_website)
        VALUES (:type_id, :name, :desc, :price, :hours, :visible)
    ');

    if ($stmt->execute([
        'type_id' => $typeId,
        'name'    => $name,
        'desc'    => $desc,
        'price'   => $price,
        'hours'   => $hours,
        'visible' => $visible,
    ])) {
        setFlash('success', "Service '{$name}' added successfully!");
    }

    header('Location: services.php');
    exit;
}

// Обробка оновлення параметрів послуги з модального вікна
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_service'])) {
    if (!$isSuperadmin) {
        setFlash('error', 'Access denied: only Superadmin can modify the service catalog.');
        header('Location: services.php');
        exit;
    }

    $serviceId = (int)($_POST['service_id'] ?? 0);
    $name      = trim((string)($_POST['service_name'] ?? ''));
    $desc      = trim((string)($_POST['description'] ?? ''));
    $price     = (float)($_POST['base_price'] ?? 0);
    $hours     = (float)($_POST['estimated_hours'] ?? 0);
    $visible   = isset($_POST['is_visible_on_website']) ? 1 : 0;

    $stmt = $pdo->prepare('
        UPDATE Services
        SET service_name = :name, description = :desc, base_price = :price, estimated_hours = :hours, is_visible_on_website = :visible
        WHERE service_id = :id
    ');

    if ($stmt->execute([
        'name'    => $name,
        'desc'    => $desc,
        'price'   => $price,
        'hours'   => $hours,
        'visible' => $visible,
        'id'      => $serviceId,
    ])) {
        setFlash('success', "Service #{$serviceId} updated successfully!");
    }

    header('Location: services.php');
    exit;
}

// Формування параметрів фільтрації та живого пошуку
$searchQ        = trim((string)($_GET['q'] ?? ''));
$filterCategory = trim((string)($_GET['service_category'] ?? ''));
$filterKind     = trim((string)($_GET['device_kind'] ?? ''));
$minPrice       = (isset($_GET['min_price']) && $_GET['min_price'] !== '') ? (float)$_GET['min_price'] : null;
$maxPrice       = (isset($_GET['max_price']) && $_GET['max_price'] !== '') ? (float)$_GET['max_price'] : null;

$whereClauses = [];
$params       = [];

if ($searchQ !== '') {
    $whereClauses[]    = '(CAST(s.service_id AS CHAR) = :q_exact OR s.service_name LIKE :q_name OR s.description LIKE :q_desc)';
    $params['q_exact'] = ltrim($searchQ, '#');
    $params['q_name']  = '%' . $searchQ . '%';
    $params['q_desc']  = '%' . $searchQ . '%';
}

if (in_array($filterCategory, ['Hardware Repair', 'Preventive Care', 'Software Tuning', 'Data Recovery'], true)) {
    $whereClauses[] = 'dt.service_category = :scat';
    $params['scat'] = $filterCategory;
}

if (in_array($filterKind, ['Laptop', 'Desktop PC', 'Workstation', 'Server'], true)) {
    $whereClauses[]  = 'dt.device_kind = :dkind';
    $params['dkind'] = $filterKind;
}

if ($minPrice !== null) {
    $whereClauses[]      = 's.base_price >= :min_price';
    $params['min_price'] = $minPrice;
}

if ($maxPrice !== null) {
    $whereClauses[]      = 's.base_price <= :max_price';
    $params['max_price'] = $maxPrice;
}

$whereSql = count($whereClauses) > 0 ? 'WHERE ' . implode(' AND ', $whereClauses) : '';

// Підрахунок загальної кількості записів для пагінації
$perPage = 5;
$page    = max(1, (int)($_GET['page'] ?? 1));

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM Services s
    JOIN Device_Types dt ON s.type_id = dt.type_id
    {$whereSql}
");
$countStmt->execute($params);

$totalRows  = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

// Вибірка послуг поточної сторінки
$servicesStmt = $pdo->prepare("
    SELECT s.*, dt.device_kind, dt.service_category
    FROM Services s
    JOIN Device_Types dt ON s.type_id = dt.type_id
    {$whereSql}
    ORDER BY s.service_id DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $key => $val) {
    $servicesStmt->bindValue(':' . $key, $val);
}
$servicesStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$servicesStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$servicesStmt->execute();
$services = $servicesStmt->fetchAll();

// Довідник категорій пристроїв для форми додавання послуги
$deviceTypes = $pdo->query("SELECT type_id, CONCAT(device_kind, ' (', service_category, ')') AS category_info FROM Device_Types ORDER BY type_id ASC")->fetchAll();

// Отримання даних послуги для модального вікна редагування
$editService = null;
if ($isSuperadmin && isset($_GET['edit_id'])) {
    $editId = (int)$_GET['edit_id'];
    $stmt   = $pdo->prepare('SELECT * FROM Services WHERE service_id = :id');
    $stmt->execute(['id' => $editId]);
    $editService = $stmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CyberFix Admin - Services</title>
    <link rel="stylesheet" href="../assets/css/style_admin.css?v=7">
    <link rel="icon" type="image/png" href="../assets/img/logo.png">
</head>
<body>
    <div class="container min-page-height">
        <?php include '../includes/admin_header.php'; ?>

        <h1 class="page-title">Service Catalog</h1>
        <p class="page-subtitle"><?= $isSuperadmin ? 'Configure public website services and internal procedures' : 'Search and view active service prices and procedures' ?></p>

        <?php renderFlash(); ?>

        <div class="admin-section-box">
            <h3>Filter Services</h3>
            <form action="services.php" method="GET" id="filterForm">
                <input type="hidden" name="q" id="filterHiddenQ" value="<?= htmlspecialchars($searchQ, ENT_QUOTES) ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="filterCategory">Service Category</label>
                        <select name="service_category" id="filterCategory">
                            <option value="">-- All Categories --</option>
                            <option value="Hardware Repair" <?= $filterCategory === 'Hardware Repair' ? 'selected' : '' ?>>Hardware Repair</option>
                            <option value="Preventive Care" <?= $filterCategory === 'Preventive Care' ? 'selected' : '' ?>>Preventive Care</option>
                            <option value="Software Tuning" <?= $filterCategory === 'Software Tuning' ? 'selected' : '' ?>>Software Tuning</option>
                            <option value="Data Recovery" <?= $filterCategory === 'Data Recovery' ? 'selected' : '' ?>>Data Recovery</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="filterDeviceKind">Device Type</label>
                        <select name="device_kind" id="filterDeviceKind">
                            <option value="">-- All Devices --</option>
                            <option value="Laptop" <?= $filterKind === 'Laptop' ? 'selected' : '' ?>>Laptop</option>
                            <option value="Desktop PC" <?= $filterKind === 'Desktop PC' ? 'selected' : '' ?>>Desktop PC</option>
                            <option value="Workstation" <?= $filterKind === 'Workstation' ? 'selected' : '' ?>>Workstation</option>
                            <option value="Server" <?= $filterKind === 'Server' ? 'selected' : '' ?>>Server</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="filterMinPrice">Min Price ($)</label>
                        <input type="number" step="0.01" min="0" name="min_price" id="filterMinPrice" value="<?= $minPrice !== null ? htmlspecialchars((string)$minPrice, ENT_QUOTES) : '' ?>" placeholder="0.00">
                    </div>
                    <div class="form-group">
                        <label for="filterMaxPrice">Max Price ($)</label>
                        <input type="number" step="0.01" min="0" name="max_price" id="filterMaxPrice" value="<?= $maxPrice !== null ? htmlspecialchars((string)$maxPrice, ENT_QUOTES) : '' ?>" placeholder="500.00">
                    </div>
                </div>
                <div class="filter-actions-row">
                    <button type="submit" class="btn-primary">Apply Filters</button>
                    <a href="services.php" class="btn-secondary">Reset All</a>
                </div>
            </form>

            <div class="search-bar-row">
                <div class="form-group search-input-wrap">
                    <label for="liveSearchInput">Instant Service Search (ID, Service Name or Description)</label>
                    <input type="text"
                           id="liveSearchInput"
                           name="q"
                           value="<?= htmlspecialchars($searchQ, ENT_QUOTES) ?>"
                           data-search-url="services.php"
                           data-results-container="servicesResultsContainer"
                           data-filters="filterCategory,filterDeviceKind,filterMinPrice,filterMaxPrice"
                           placeholder="Start typing #ID, Thermal Paste, Cleaning, SSD..."
                           autocomplete="off">
                </div>
                <button type="button" id="clearSearchBtn" class="btn-secondary <?= $searchQ === '' ? 'd-none' : '' ?>">Clear Search</button>
            </div>

            <div id="servicesResultsContainer">
                <h3 class="mt-20">Standard &amp; Custom Services (Found: <?= $totalRows ?>)</h3>
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Service Name &amp; Description</th>
                                <th>Category</th>
                                <th>Price ($)</th>
                                <th>Est. Hours</th>
                                <th>Website Status</th>
                                <?php if ($isSuperadmin): ?>
                                    <th>Action</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($services) > 0): ?>
                                <?php foreach ($services as $srv): ?>
                                    <tr>
                                        <td><strong>#<?= (int)$srv['service_id'] ?></strong></td>
                                        <td><?= htmlspecialchars((string)$srv['service_name']) ?><br><small class="sub-text"><?= htmlspecialchars((string)$srv['description']) ?></small></td>
                                        <td><?= htmlspecialchars((string)$srv['device_kind']) ?> (<?= htmlspecialchars((string)$srv['service_category']) ?>)</td>
                                        <td><strong>$<?= number_format((float)$srv['base_price'], 2) ?></strong></td>
                                        <td><?= htmlspecialchars((string)$srv['estimated_hours']) ?> hrs</td>
                                        <td>
                                            <span class="status-badge <?= (int)$srv['is_visible_on_website'] ? 'status-Ready' : 'status-Diagnostics' ?>">
                                                <?= (int)$srv['is_visible_on_website'] ? 'Public' : 'Internal Only' ?>
                                            </span>
                                        </td>
                                        <?php if ($isSuperadmin): ?>
                                            <td>
                                                <div class="table-actions">
                                                    <a href="services.php?edit_id=<?= (int)$srv['service_id'] ?>" class="btn-primary btn-sm">Edit</a>
                                                </div>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="<?= $isSuperadmin ? 7 : 6 ?>" class="table-empty">No services match your filter criteria.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php renderPagination($page, $totalPages, $_GET); ?>
            </div>
        </div>

        <?php if ($isSuperadmin): ?>
            <div class="admin-section-box">
                <h3>Add New Service</h3>
                <form action="services.php" method="POST">
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="newServiceName">Service Name</label>
                            <input type="text" name="service_name" id="newServiceName" required placeholder="e.g. Liquid Metal Replacement">
                        </div>
                        <div class="form-group">
                            <label for="newServiceType">Category</label>
                            <select name="type_id" id="newServiceType" required>
                                <?php foreach ($deviceTypes as $dt): ?>
                                    <option value="<?= (int)$dt['type_id'] ?>"><?= htmlspecialchars((string)$dt['category_info']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="newServicePrice">Price ($)</label>
                            <input type="number" step="0.01" name="base_price" id="newServicePrice" required placeholder="e.g. 45.00">
                        </div>
                        <div class="form-group">
                            <label for="newServiceHours">Estimated Hours</label>
                            <input type="number" step="0.5" name="estimated_hours" id="newServiceHours" required placeholder="e.g. 1.5">
                        </div>
                        <div class="form-group col-span-full">
                            <label for="newServiceDesc">Description</label>
                            <textarea name="description" id="newServiceDesc" rows="2" required placeholder="Service procedure details..."></textarea>
                        </div>
                    </div>
                    <div class="checkbox-group mt-15">
                        <input type="checkbox" name="is_visible_on_website" value="1" id="vis_check" checked>
                        <label for="vis_check">Show on public website (is_visible_on_website)</label>
                    </div>
                    <button type="submit" name="add_service" class="btn-primary mt-20">Add Service</button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($editService): ?>
        <div class="modal-overlay active">
            <div class="modal-content">
                <div class="modal-header">
                    <h3>Edit Service #<?= (int)$editService['service_id'] ?></h3>
                    <a href="services.php" class="close-btn">&times;</a>
                </div>
                <form action="services.php" method="POST">
                    <input type="hidden" name="service_id" value="<?= (int)$editService['service_id'] ?>">
                    <div class="form-grid">
                        <div class="form-group col-span-full">
                            <label for="editServiceName">Service Name</label>
                            <input type="text" name="service_name" id="editServiceName" value="<?= htmlspecialchars((string)$editService['service_name'], ENT_QUOTES) ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="editServicePrice">Price ($)</label>
                            <input type="number" step="0.01" name="base_price" id="editServicePrice" value="<?= htmlspecialchars((string)$editService['base_price'], ENT_QUOTES) ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="editServiceHours">Estimated Hours</label>
                            <input type="number" step="0.5" name="estimated_hours" id="editServiceHours" value="<?= htmlspecialchars((string)$editService['estimated_hours'], ENT_QUOTES) ?>" required>
                        </div>
                        <div class="form-group col-span-full">
                            <label for="editServiceDesc">Description</label>
                            <textarea name="description" id="editServiceDesc" rows="2" required><?= htmlspecialchars((string)$editService['description']) ?></textarea>
                        </div>
                    </div>
                    <div class="checkbox-group mt-15">
                        <input type="checkbox" name="is_visible_on_website" value="1" id="edit_vis" <?= (int)$editService['is_visible_on_website'] ? 'checked' : '' ?>>
                        <label for="edit_vis">Show on public website</label>
                    </div>
                    <div class="btn-group mt-20 modal-footer-actions">
                        <button type="submit"
                                name="delete_service"
                                class="btn-danger"
                                data-confirm="Are you sure you want to delete service #<?= (int)$editService['service_id'] ?>?">
                            Delete Service
                        </button>

                        <div class="flex-row">
                            <a href="services.php" class="btn-secondary">Cancel</a>
                            <button type="submit" name="update_service" class="btn-primary">Save Changes</button>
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
