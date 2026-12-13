<?php

declare(strict_types=1);

/**
 * Сторінка керування реєстром апаратних пристроїв сервісного центру CyberFix.
 * Забезпечує реєстрацію, редагування, видалення, фільтрацію за типом і брендом,
 * миттєвий AJAX-пошук, перехід до історії обслуговування та посторінкову навігацію.
 */

require_once '../includes/auth.php';
require_once '../includes/helpers.php';
require_once '../config/db.php';

checkAccess(['Superadmin', 'Operator']);

$currentRole      = strtolower(trim((string)($_SESSION['admin_role'] ?? '')));
$isSuperadmin     = ($currentRole === 'superadmin');
$canManageDevices = in_array($currentRole, ['superadmin', 'operator'], true);

// Обробка видалення пристрою (дозволено виключно Superadmin)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_device'])) {
    if (!$isSuperadmin) {
        setFlash('error', 'Access denied: only Superadmin can delete devices.');
        header('Location: devices.php');
        exit;
    }

    $deviceId = (int)($_POST['device_id'] ?? 0);

    if ($deviceId > 0) {
        try {
            $stmt = $pdo->prepare('DELETE FROM Devices WHERE device_id = :id');
            $stmt->execute(['id' => $deviceId]);
            setFlash('success', 'Device deleted successfully!');
        } catch (PDOException $e) {
            // Захист цілісності: пристрій прив'язаний до замовлень або зафіксованих несправностей
            setFlash('error', 'Cannot delete device: it is linked to service orders or recorded issues!');
        }
    }

    header('Location: devices.php');
    exit;
}

// Обробка додавання нового пристрою
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_device'])) {
    if (!$canManageDevices) {
        setFlash('error', 'Access denied: you do not have permission to add devices.');
        header('Location: devices.php');
        exit;
    }

    $clientId = (int)($_POST['client_id'] ?? 0);
    $typeId   = (int)($_POST['type_id'] ?? 0);
    $brand    = trim((string)($_POST['brand'] ?? ''));
    $model    = trim((string)($_POST['model'] ?? ''));
    $serial   = trim((string)($_POST['serial_number'] ?? ''));

    try {
        $stmt = $pdo->prepare('
            INSERT INTO Devices (client_id, type_id, brand, model, serial_number, first_service_date)
            VALUES (:client_id, :type_id, :brand, :model, :serial, NOW())
        ');

        if ($stmt->execute([
            'client_id' => $clientId,
            'type_id'   => $typeId,
            'brand'     => $brand,
            'model'     => $model,
            'serial'    => $serial,
        ])) {
            setFlash('success', "Device '{$brand} {$model}' added successfully!");
        }
    } catch (PDOException $e) {
        setFlash('error', 'Cannot add device: serial number already exists or invalid data provided.');
    }

    header('Location: devices.php');
    exit;
}

// Обробка оновлення параметрів пристрою з модального вікна
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_device'])) {
    if (!$canManageDevices) {
        setFlash('error', 'Access denied: you do not have permission to edit devices.');
        header('Location: devices.php');
        exit;
    }

    $deviceId = (int)($_POST['device_id'] ?? 0);
    $brand    = trim((string)($_POST['brand'] ?? ''));
    $model    = trim((string)($_POST['model'] ?? ''));
    $serial   = trim((string)($_POST['serial_number'] ?? ''));
    $typeId   = (int)($_POST['type_id'] ?? 0);

    try {
        $stmt = $pdo->prepare('
            UPDATE Devices
            SET brand = :brand, model = :model, serial_number = :serial, type_id = :type_id
            WHERE device_id = :id
        ');

        if ($stmt->execute([
            'brand'   => $brand,
            'model'   => $model,
            'serial'  => $serial,
            'type_id' => $typeId,
            'id'      => $deviceId,
        ])) {
            setFlash('success', "Device #{$deviceId} updated successfully!");
        }
    } catch (PDOException $e) {
        setFlash('error', 'Cannot update device: serial number must be unique.');
    }

    header('Location: devices.php');
    exit;
}

// Формування параметрів фільтрації та живого пошуку
$searchQ     = trim((string)($_GET['q'] ?? ''));
$filterKind  = trim((string)($_GET['device_kind'] ?? ''));
$filterBrand = trim((string)($_GET['brand'] ?? ''));

$whereClauses = [];
$params       = [];

if ($searchQ !== '') {
    $whereClauses[]    = '(CAST(d.device_id AS CHAR) = :q_exact OR d.serial_number LIKE :q_sn OR d.model LIKE :q_model OR d.brand LIKE :q_brand OR c.name LIKE :q_owner)';
    $params['q_exact'] = ltrim($searchQ, '#');
    $params['q_sn']    = '%' . $searchQ . '%';
    $params['q_model'] = '%' . $searchQ . '%';
    $params['q_brand'] = '%' . $searchQ . '%';
    $params['q_owner'] = '%' . $searchQ . '%';
}

if (in_array($filterKind, ['Laptop', 'Desktop PC', 'Workstation', 'Server'], true)) {
    $whereClauses[]  = 'dt.device_kind = :dkind';
    $params['dkind'] = $filterKind;
}

if ($filterBrand !== '') {
    $whereClauses[]  = 'd.brand = :brand';
    $params['brand'] = $filterBrand;
}

$whereSql = count($whereClauses) > 0 ? 'WHERE ' . implode(' AND ', $whereClauses) : '';

// Підрахунок загальної кількості записів для пагінації
$perPage = 5;
$page    = max(1, (int)($_GET['page'] ?? 1));

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM Devices d
    JOIN Clients c ON d.client_id = c.client_id
    JOIN Device_Types dt ON d.type_id = dt.type_id
    {$whereSql}
");
$countStmt->execute($params);

$totalRows  = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

// Вибірка пристроїв поточної сторінки з даними власника та категорії
$devicesStmt = $pdo->prepare("
    SELECT d.*, c.name AS owner_name, dt.device_kind, dt.service_category
    FROM Devices d
    JOIN Clients c ON d.client_id = c.client_id
    JOIN Device_Types dt ON d.type_id = dt.type_id
    {$whereSql}
    ORDER BY d.device_id DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $key => $val) {
    $devicesStmt->bindValue(':' . $key, $val);
}
$devicesStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$devicesStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$devicesStmt->execute();
$devices = $devicesStmt->fetchAll();

// Довідкові списки для фільтрів та форм створення/редагування
$brandsList  = $pdo->query('SELECT DISTINCT brand FROM Devices ORDER BY brand ASC')->fetchAll(PDO::FETCH_COLUMN);
$clients     = $pdo->query('SELECT client_id, name FROM Clients ORDER BY name ASC')->fetchAll();
$deviceTypes = $pdo->query("SELECT type_id, CONCAT(device_kind, ' (', service_category, ')') AS category_info FROM Device_Types ORDER BY type_id ASC")->fetchAll();

// Отримання даних пристрою для модального вікна редагування
$editDevice = null;
if ($canManageDevices && isset($_GET['edit_id'])) {
    $editId = (int)$_GET['edit_id'];
    $stmt   = $pdo->prepare('SELECT * FROM Devices WHERE device_id = :id');
    $stmt->execute(['id' => $editId]);
    $editDevice = $stmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CyberFix Admin - Devices</title>
    <link rel="stylesheet" href="../assets/css/style_admin.css?v=7">
    <link rel="icon" type="image/png" href="../assets/img/logo.png">
</head>
<body>
    <div class="container min-page-height">
        <?php include '../includes/admin_header.php'; ?>

        <h1 class="page-title">Hardware Devices</h1>
        <p class="page-subtitle">Track registered laptops, PCs, workstations, and servers</p>

        <?php renderFlash(); ?>

        <div class="admin-section-box">
            <h3>Filter Devices</h3>
            <form action="devices.php" method="GET" id="filterForm">
                <input type="hidden" name="q" id="filterHiddenQ" value="<?= htmlspecialchars($searchQ, ENT_QUOTES) ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="filterDeviceKind">Device Type</label>
                        <select name="device_kind" id="filterDeviceKind">
                            <option value="">-- All Types --</option>
                            <option value="Laptop" <?= $filterKind === 'Laptop' ? 'selected' : '' ?>>Laptop</option>
                            <option value="Desktop PC" <?= $filterKind === 'Desktop PC' ? 'selected' : '' ?>>Desktop PC</option>
                            <option value="Workstation" <?= $filterKind === 'Workstation' ? 'selected' : '' ?>>Workstation</option>
                            <option value="Server" <?= $filterKind === 'Server' ? 'selected' : '' ?>>Server</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="filterBrand">Brand</label>
                        <select name="brand" id="filterBrand">
                            <option value="">-- All Brands --</option>
                            <?php foreach ($brandsList as $br): ?>
                                <option value="<?= htmlspecialchars((string)$br, ENT_QUOTES) ?>" <?= $filterBrand === $br ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string)$br) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="filter-actions-row">
                    <button type="submit" class="btn-primary">Apply Filters</button>
                    <a href="devices.php" class="btn-secondary">Reset All</a>
                </div>
            </form>

            <div class="search-bar-row">
                <div class="form-group search-input-wrap">
                    <label for="liveSearchInput">Instant Device Search (ID, Serial Number, Model, Brand or Owner)</label>
                    <input type="text"
                           id="liveSearchInput"
                           name="q"
                           value="<?= htmlspecialchars($searchQ, ENT_QUOTES) ?>"
                           data-search-url="devices.php"
                           data-results-container="devicesResultsContainer"
                           data-filters="filterDeviceKind,filterBrand"
                           placeholder="Start typing #ID, SN-..., ROG, Olena..."
                           autocomplete="off">
                </div>
                <button type="button" id="clearSearchBtn" class="btn-secondary <?= $searchQ === '' ? 'd-none' : '' ?>">Clear Search</button>
            </div>

            <div id="devicesResultsContainer">
                <h3 class="mt-20">Registered Devices (Found: <?= $totalRows ?>)</h3>
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Brand &amp; Model</th>
                                <th>Serial Number</th>
                                <th>Owner</th>
                                <th>Category</th>
                                <th>First Service</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($devices) > 0): ?>
                                <?php foreach ($devices as $dv): ?>
                                    <tr>
                                        <td><strong>#<?= (int)$dv['device_id'] ?></strong></td>
                                        <td><?= htmlspecialchars((string)$dv['brand'] . ' ' . (string)$dv['model']) ?></td>
                                        <td><code><?= htmlspecialchars((string)$dv['serial_number']) ?></code></td>
                                        <td><?= htmlspecialchars((string)$dv['owner_name']) ?></td>
                                        <td><?= htmlspecialchars((string)$dv['device_kind']) ?> (<?= htmlspecialchars((string)$dv['service_category']) ?>)</td>
                                        <td><?= htmlspecialchars(date('Y-m-d', strtotime((string)$dv['first_service_date']))) ?></td>
                                        <td>
                                            <div class="table-actions">
                                                <a href="device_history.php?device_id=<?= (int)$dv['device_id'] ?>" class="btn-secondary btn-sm">History</a>
                                                <?php if ($canManageDevices): ?>
                                                    <a href="devices.php?edit_id=<?= (int)$dv['device_id'] ?>" class="btn-primary btn-sm">Edit</a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="table-empty">No devices match your filter criteria.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php renderPagination($page, $totalPages, $_GET); ?>
            </div>
        </div>

        <?php if ($canManageDevices): ?>
            <div class="admin-section-box">
                <h3>Add New Device</h3>
                <form action="devices.php" method="POST">
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="newDeviceClient">Owner Client</label>
                            <select name="client_id" id="newDeviceClient" required>
                                <?php foreach ($clients as $cl): ?>
                                    <option value="<?= (int)$cl['client_id'] ?>"><?= htmlspecialchars((string)$cl['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="newDeviceType">Device Type</label>
                            <select name="type_id" id="newDeviceType" required>
                                <?php foreach ($deviceTypes as $dt): ?>
                                    <option value="<?= (int)$dt['type_id'] ?>"><?= htmlspecialchars((string)$dt['category_info']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="newDeviceBrand">Brand</label>
                            <input type="text" name="brand" id="newDeviceBrand" required placeholder="e.g. ASUS">
                        </div>
                        <div class="form-group">
                            <label for="newDeviceModel">Model</label>
                            <input type="text" name="model" id="newDeviceModel" required placeholder="e.g. Zephyrus G14">
                        </div>
                        <div class="form-group">
                            <label for="newDeviceSerial">Serial Number</label>
                            <input type="text" name="serial_number" id="newDeviceSerial" required placeholder="e.g. SN-4412901">
                        </div>
                    </div>
                    <button type="submit" name="add_device" class="btn-primary mt-20">Add Device</button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($editDevice): ?>
        <div class="modal-overlay active">
            <div class="modal-content">
                <div class="modal-header">
                    <h3>Edit Device #<?= (int)$editDevice['device_id'] ?></h3>
                    <a href="devices.php" class="close-btn">&times;</a>
                </div>
                <form action="devices.php" method="POST">
                    <input type="hidden" name="device_id" value="<?= (int)$editDevice['device_id'] ?>">
                    <div class="form-grid">
                        <div class="form-group col-span-full">
                            <label for="editDeviceBrand">Brand</label>
                            <input type="text" name="brand" id="editDeviceBrand" value="<?= htmlspecialchars((string)$editDevice['brand'], ENT_QUOTES) ?>" required>
                        </div>
                        <div class="form-group col-span-full">
                            <label for="editDeviceModel">Model</label>
                            <input type="text" name="model" id="editDeviceModel" value="<?= htmlspecialchars((string)$editDevice['model'], ENT_QUOTES) ?>" required>
                        </div>
                        <div class="form-group col-span-full">
                            <label for="editDeviceSerial">Serial Number</label>
                            <input type="text" name="serial_number" id="editDeviceSerial" value="<?= htmlspecialchars((string)$editDevice['serial_number'], ENT_QUOTES) ?>" required>
                        </div>
                        <div class="form-group col-span-full">
                            <label for="editDeviceType">Category</label>
                            <select name="type_id" id="editDeviceType">
                                <?php foreach ($deviceTypes as $dt): ?>
                                    <option value="<?= (int)$dt['type_id'] ?>" <?= (int)$editDevice['type_id'] === (int)$dt['type_id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars((string)$dt['category_info']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="btn-group mt-20 modal-footer-actions">
                        <?php if ($isSuperadmin): ?>
                            <button type="submit"
                                    name="delete_device"
                                    class="btn-danger"
                                    data-confirm="Are you sure you want to delete device #<?= (int)$editDevice['device_id'] ?>?">
                                Delete Device
                            </button>
                        <?php else: ?>
                            <span></span>
                        <?php endif; ?>

                        <div class="flex-row">
                            <a href="devices.php" class="btn-secondary">Cancel</a>
                            <button type="submit" name="update_device" class="btn-primary">Save Changes</button>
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