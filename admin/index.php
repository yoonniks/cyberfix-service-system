<?php
require_once '../includes/auth.php';
require_once '../includes/helpers.php';
require_once '../config/db.php';

if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    $_SESSION = [];
    session_destroy();
    header('Location: ../login.php');
    exit;
}

checkAccess(['Superadmin', 'Operator', 'Engineer']);

$currentRole = strtolower(trim($_SESSION['admin_role'] ?? ''));
$currentEmployeeId = (int)($_SESSION['employee_id'] ?? 0);
$isSuperadmin = ($currentRole === 'superadmin');
$canManageOrders = in_array($currentRole, ['superadmin', 'operator'], true);

const MAX_ACTIVE_ORDERS_PER_ENGINEER = 5;

function getEngineerQueueStats(PDO $pdo, int $employeeId, ?int $excludeOrderId = null): array {
    $sql = "
        SELECT 
            COUNT(*) AS active_cnt,
            COALESCE(SUM(estimated_hours), 0) AS active_hours
        FROM Orders
        WHERE lead_employee_id = :eid
          AND order_status != 'Completed'
    ";
    $params = ['eid' => $employeeId];
    if ($excludeOrderId !== null) {
        $sql .= " AND order_id != :ex_oid";
        $params['ex_oid'] = $excludeOrderId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return [
        'active_cnt'   => (int)($row['active_cnt'] ?? 0),
        'active_hours' => (float)($row['active_hours'] ?? 0.0),
    ];
}

function calculateDeadlineFromQueue(float $queuedHours, float $orderHours): string {
    $totalHours = max(1.0, $queuedHours + $orderHours);
    $daysNeeded = max(1, (int)ceil($totalHours / 6.0));
    return date('Y-m-d 18:00:00', strtotime("+{$daysNeeded} days"));
}

// 1. СТВОРЕННЯ ЗАМОВЛЕННЯ
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_order'])) {
    if (!$canManageOrders) {
        setFlash('error', 'Access denied: you do not have permission to create orders.');
        header('Location: index.php');
        exit;
    }

    $employeeId = (int)$_POST['lead_employee_id'];
    $queueStats = getEngineerQueueStats($pdo, $employeeId);

    if ($queueStats['active_cnt'] >= MAX_ACTIVE_ORDERS_PER_ENGINEER) {
        setFlash('error', 'Selected engineer already has ' . $queueStats['active_cnt'] . '/' . MAX_ACTIVE_ORDERS_PER_ENGINEER . ' active orders! Please choose another available engineer.');
        header('Location: index.php');
        exit;
    }

    $clientId = !empty($_POST['existing_client_id']) ? (int)$_POST['existing_client_id'] : null;

    if (!$clientId) {
        $cName  = trim($_POST['client_name']);
        $cPhone = trim($_POST['client_phone']);
        $cEmail = trim($_POST['client_email']);

        $stmtClient = $pdo->prepare("INSERT INTO Clients (client_type, name, phone_number, email, registration_date) VALUES ('Individual', :name, :phone, :email, NOW())");
        $stmtClient->execute(['name' => $cName, 'phone' => $cPhone, 'email' => $cEmail]);
        $clientId = (int)$pdo->lastInsertId();
    }

    $deviceId = !empty($_POST['existing_device_id']) ? (int)$_POST['existing_device_id'] : null;

    if ($deviceId) {
        $devCheck = $pdo->prepare("SELECT device_id FROM Devices WHERE device_id = :did AND client_id = :cid");
        $devCheck->execute(['did' => $deviceId, 'cid' => $clientId]);
        if (!$devCheck->fetch()) {
            setFlash('error', 'Selected device does not belong to this client.');
            header('Location: index.php');
            exit;
        }
    } else {
        $typeId = (int)$_POST['type_id'];
        $brand  = trim($_POST['brand']);
        $model  = trim($_POST['model']);
        $serial = trim($_POST['serial_number']);

        if ($serial === '') {
            setFlash('error', 'Serial Number is required for a new device.');
            header('Location: index.php');
            exit;
        }

        $snCheck = $pdo->prepare("SELECT device_id, client_id FROM Devices WHERE serial_number = :serial LIMIT 1");
        $snCheck->execute(['serial' => $serial]);
        $existingDev = $snCheck->fetch();

        if ($existingDev) {
            if ((int)$existingDev['client_id'] === $clientId) {
                $deviceId = (int)$existingDev['device_id'];
            } else {
                setFlash('error', "Device with Serial Number '{$serial}' is already registered to another client!");
                header('Location: index.php');
                exit;
            }
        } else {
            $stmtDevice = $pdo->prepare("INSERT INTO Devices (client_id, type_id, brand, model, serial_number, first_service_date) VALUES (:client_id, :type_id, :brand, :model, :serial, NOW())");
            $stmtDevice->execute([
                'client_id' => $clientId,
                'type_id'   => $typeId,
                'brand'     => $brand,
                'model'     => $model,
                'serial'    => $serial
            ]);
            $deviceId = (int)$pdo->lastInsertId();
        }
    }

    $serviceId = !empty($_POST['initial_service_id']) ? (int)$_POST['initial_service_id'] : null;
    $totalCost = isset($_POST['total_cost']) && $_POST['total_cost'] !== '' ? (float)$_POST['total_cost'] : 10.00;

    $estHours = 1.0;
    if ($serviceId) {
        $sStmt = $pdo->prepare("SELECT estimated_hours FROM Services WHERE service_id = :id");
        $sStmt->execute(['id' => $serviceId]);
        $srv = $sStmt->fetch();
        if ($srv) {
            $estHours = (float)$srv['estimated_hours'];
        }
    }

    $deadline = calculateDeadlineFromQueue($queueStats['active_hours'], $estHours);

    $stmtOrder = $pdo->prepare("
        INSERT INTO Orders (client_id, device_id, initial_service_id, lead_employee_id, order_date, order_status, estimated_hours, deadline, total_cost, payment_status, payment_method)
        VALUES (:client_id, :device_id, :service_id, :employee_id, NOW(), 'Accepted', :hours, :deadline, :cost, 'Unpaid', NULL)
    ");
    $stmtOrder->execute([
        'client_id'   => $clientId,
        'device_id'   => $deviceId,
        'service_id'  => $serviceId,
        'employee_id' => $employeeId,
        'hours'       => $estHours,
        'deadline'    => $deadline,
        'cost'        => $totalCost
    ]);

    setFlash('success', 'New order created! Estimated deadline: ' . date('Y-m-d H:i', strtotime($deadline)) . '.');
    header('Location: index.php');
    exit;
}

// 2. ОНОВЛЕННЯ ЗАМОВЛЕННЯ
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_order'])) {
    $orderId = (int)$_POST['order_id'];
    $status  = trim($_POST['order_status']);

    $completionSql = in_array($status, ['Ready', 'Completed'], true)
        ? ", completion_date = COALESCE(completion_date, NOW())"
        : ", completion_date = NULL";

    if ($currentRole === 'engineer') {
        $stmtUpdate = $pdo->prepare("
            UPDATE Orders 
            SET order_status = :status
                $completionSql
            WHERE order_id = :order_id
              AND lead_employee_id = :eng_id
        ");
        $stmtUpdate->execute([
            'status'   => $status,
            'order_id' => $orderId,
            'eng_id'   => $currentEmployeeId
        ]);
    } else {
        $employeeId = (int)$_POST['lead_employee_id'];

        if ($status !== 'Completed') {
            $queueStats = getEngineerQueueStats($pdo, $employeeId, $orderId);
            if ($queueStats['active_cnt'] >= MAX_ACTIVE_ORDERS_PER_ENGINEER) {
                setFlash('error', 'Cannot assign order: selected engineer already has ' . MAX_ACTIVE_ORDERS_PER_ENGINEER . '/' . MAX_ACTIVE_ORDERS_PER_ENGINEER . ' active orders.');
                header('Location: index.php');
                exit;
            }
        }

        $totalCost     = (float)$_POST['total_cost'];
        $paymentStatus = in_array($_POST['payment_status'] ?? '', ['Unpaid', 'Paid'], true) ? $_POST['payment_status'] : 'Unpaid';
        $rawMethod     = trim($_POST['payment_method'] ?? '');
        $paymentMethod = ($paymentStatus === 'Paid' && in_array($rawMethod, ['Cash', 'Card', 'Bank_Transfer'], true)) ? $rawMethod : null;

        $deadlineInput = trim($_POST['deadline'] ?? '');
        $deadlineSql   = '';
        $execParams    = [
            'status'      => $status,
            'employee_id' => $employeeId,
            'cost'        => $totalCost,
            'pay_status'  => $paymentStatus,
            'pay_method'  => $paymentMethod,
            'order_id'    => $orderId
        ];

        if ($deadlineInput !== '') {
            $deadlineSql = ", deadline = :deadline";
            $execParams['deadline'] = date('Y-m-d H:i:s', strtotime($deadlineInput));
        }

        $stmtUpdate = $pdo->prepare("
            UPDATE Orders 
            SET order_status = :status,
                lead_employee_id = :employee_id,
                total_cost = :cost,
                payment_status = :pay_status,
                payment_method = :pay_method
                $deadlineSql
                $completionSql
            WHERE order_id = :order_id
        ");
        $stmtUpdate->execute($execParams);
    }

    setFlash('success', "Order #{$orderId} updated successfully!");
    header('Location: index.php');
    exit;
}

// 3. ВИДАЛЕННЯ ЗАМОВЛЕННЯ
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_order'])) {
    if (!$isSuperadmin) {
        setFlash('error', 'Access denied: only Superadmin can delete orders.');
        header('Location: index.php');
        exit;
    }

    $orderId = (int)$_POST['order_id'];

    if ($orderId > 0) {
        try {
            $deleteStmt = $pdo->prepare("DELETE FROM Orders WHERE order_id = :id");
            $deleteStmt->execute(['id' => $orderId]);
            setFlash('success', "Order #{$orderId} deleted successfully!");
        } catch (PDOException $e) {
            setFlash('error', 'Cannot delete order: it has linked records in the system!');
        }
    }
    header('Location: index.php');
    exit;
}

// 4. GET-ФІЛЬТРИ ТА ПОШУК
$searchQ        = trim($_GET['q'] ?? '');
$filterStatus   = trim($_GET['status'] ?? 'active_only');
$filterEngineer = (int)($_GET['engineer_id'] ?? 0);
$dateFrom       = trim($_GET['date_from'] ?? '');
$dateTo         = trim($_GET['date_to'] ?? '');

$whereClauses = [];
$params = [];

if ($currentRole === 'engineer') {
    $whereClauses[] = "o.lead_employee_id = :eng_scope_id";
    $params['eng_scope_id'] = $currentEmployeeId;
}

if ($filterStatus === 'active_only') {
    $whereClauses[] = "o.order_status != 'Completed'";
} elseif ($filterStatus === 'overdue_only') {
    $whereClauses[] = "o.order_status NOT IN ('Ready', 'Completed') AND o.deadline IS NOT NULL AND o.deadline < NOW()";
} elseif ($filterStatus !== '' && $filterStatus !== 'all') {
    $whereClauses[] = "o.order_status = :status";
    $params['status'] = $filterStatus;
}

if ($filterEngineer > 0) {
    $whereClauses[] = "o.lead_employee_id = :engineer_id";
    $params['engineer_id'] = $filterEngineer;
}

if ($dateFrom !== '') {
    $whereClauses[] = "DATE(o.order_date) >= :date_from";
    $params['date_from'] = $dateFrom;
}

if ($dateTo !== '') {
    $whereClauses[] = "DATE(o.order_date) <= :date_to";
    $params['date_to'] = $dateTo;
}

if ($searchQ !== '') {
    $whereClauses[] = "(CAST(o.order_id AS CHAR) = :q_exact OR c.name LIKE :q_name OR c.phone_number LIKE :q_phone OR CONCAT(d.brand, ' ', d.model) LIKE :q_dev)";
    $params['q_exact'] = ltrim($searchQ, '#');
    $params['q_name']  = '%' . $searchQ . '%';
    $params['q_phone'] = '%' . $searchQ . '%';
    $params['q_dev']   = '%' . $searchQ . '%';
}

$whereSql = count($whereClauses) > 0 ? 'WHERE ' . implode(' AND ', $whereClauses) : '';

$perPage = 6;
$page = max(1, (int)($_GET['page'] ?? 1));

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM Orders o
    JOIN Clients c ON o.client_id = c.client_id
    JOIN Devices d ON o.device_id = d.device_id
    $whereSql
");
$countStmt->execute($params);
$totalRows = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$orderBySql = ($currentRole === 'engineer')
    ? "ORDER BY 
        CASE 
            WHEN o.order_status = 'Completed' THEN 3
            WHEN o.order_status = 'Ready' THEN 2
            WHEN o.deadline IS NOT NULL AND o.deadline < NOW() THEN 0
            ELSE 1
        END ASC,
        (o.deadline IS NULL) ASC,
        o.deadline ASC,
        o.order_date ASC"
    : "ORDER BY CASE WHEN o.order_status NOT IN ('Ready', 'Completed') AND o.deadline IS NOT NULL AND o.deadline < NOW() THEN 0 ELSE 1 END ASC, o.order_date DESC";

$ordersStmt = $pdo->prepare("
    SELECT 
        o.order_id,
        c.name AS client_name,
        c.phone_number,
        dt.device_kind,
        d.brand,
        d.model,
        o.order_status,
        o.payment_status,
        o.payment_method,
        o.lead_employee_id,
        CONCAT(e.first_name, ' ', e.last_name) AS engineer_name,
        o.total_cost,
        o.estimated_hours,
        o.order_date,
        o.deadline,
        o.completion_date,
        s.service_name AS initial_service
    FROM Orders o
    JOIN Clients c ON o.client_id = c.client_id
    JOIN Devices d ON o.device_id = d.device_id
    LEFT JOIN Device_Types dt ON d.type_id = dt.type_id
    LEFT JOIN Employees e ON o.lead_employee_id = e.employee_id
    LEFT JOIN Services s ON o.initial_service_id = s.service_id
    $whereSql
    $orderBySql
    LIMIT :limit OFFSET :offset
");
foreach ($params as $key => $val) {
    $ordersStmt->bindValue(':' . $key, $val);
}
$ordersStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$ordersStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$ordersStmt->execute();
$active_orders = $ordersStmt->fetchAll();

$clients    = $pdo->query("SELECT client_id, name, phone_number, email FROM Clients ORDER BY name ASC")->fetchAll();
$allDevices = $pdo->query("SELECT device_id, client_id, type_id, brand, model, serial_number FROM Devices ORDER BY device_id DESC")->fetchAll();

$engineers = $pdo->query("
    SELECT 
        e.employee_id,
        CONCAT(e.first_name, ' ', e.last_name) AS full_name,
        COUNT(o.order_id) AS active_cnt,
        COALESCE(SUM(o.estimated_hours), 0) AS queued_hours
    FROM Employees e
    LEFT JOIN Orders o ON e.employee_id = o.lead_employee_id AND o.order_status != 'Completed'
    WHERE e.staff_type = 'Engineer' AND e.work_status = 'Active'
    GROUP BY e.employee_id
    ORDER BY active_cnt ASC, queued_hours ASC, e.first_name ASC
")->fetchAll();

$allEngineers = $pdo->query("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS full_name FROM Employees WHERE staff_type = 'Engineer' ORDER BY first_name ASC")->fetchAll();
$services     = $pdo->query("SELECT service_id, service_name, base_price, estimated_hours FROM Services ORDER BY service_name ASC")->fetchAll();
$devTypes     = $pdo->query("SELECT type_id, CONCAT(device_kind, ' (', service_category, ')') AS category_info FROM Device_Types")->fetchAll();

$statsWhere = ($currentRole === 'engineer')
    ? " AND lead_employee_id = " . $currentEmployeeId
    : "";

$total_active  = $pdo->query("SELECT COUNT(*) FROM Orders WHERE order_status != 'Completed'" . $statsWhere)->fetchColumn();
$in_progress   = $pdo->query("SELECT COUNT(*) FROM Orders WHERE order_status = 'In_Progress'" . $statsWhere)->fetchColumn();
$ready_count   = $pdo->query("SELECT COUNT(*) FROM Orders WHERE order_status = 'Ready'" . $statsWhere)->fetchColumn();
$overdue_count = $pdo->query("SELECT COUNT(*) FROM Orders WHERE order_status NOT IN ('Ready', 'Completed') AND deadline IS NOT NULL AND deadline < NOW()" . $statsWhere)->fetchColumn();

function renderDeadlineBadge(array $row): string {
    if (empty($row['deadline'])) {
        return '<span class="sub-text">No deadline</span>';
    }
    $dlTs = strtotime($row['deadline']);
    $dlFormatted = date('Y-m-d H:i', $dlTs);
    $status = $row['order_status'];

    if ($status === 'Completed') {
        $compTs = !empty($row['completion_date']) ? strtotime($row['completion_date']) : time();
        if ($compTs <= $dlTs) {
            return '<span>' . $dlFormatted . '</span><br><span class="status-badge status-Ready" style="font-size:11px;padding:2px 7px;">Closed On Time</span>';
        }
        return '<span>' . $dlFormatted . '</span><br><span class="status-badge" style="background:#fee2e2;color:#b91c1c;font-size:11px;padding:2px 7px;">Closed Late</span>';
    }

    if ($status === 'Ready') {
        return '<span>' . $dlFormatted . '</span><br><span class="status-badge status-Ready" style="font-size:11px;padding:2px 7px;">Ready for Pickup</span>';
    }

    $now = time();
    if ($dlTs < $now) {
        return '<strong style="color:#dc2626;">' . $dlFormatted . '</strong><br><span class="status-badge" style="background:#fee2e2;color:#b91c1c;font-size:11px;padding:2px 7px;">Overdue</span>';
    }
    if (date('Y-m-d', $dlTs) === date('Y-m-d', $now)) {
        return '<strong style="color:#d97706;">' . $dlFormatted . '</strong><br><span class="status-badge" style="background:#fef3c7;color:#92400e;font-size:11px;padding:2px 7px;">Due Today</span>';
    }
    return '<span>' . $dlFormatted . '</span><br><span class="status-badge status-Diagnostics" style="font-size:11px;padding:2px 7px;">On Time</span>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CyberFix Admin - Orders</title>
    <link rel="stylesheet" href="../assets/css/style_admin.css?v=3">
    <link rel="icon" type="image/png" href="../assets/img/logo.png">
</head>
<body>

<div class="container min-page-height">
    <?php include '../includes/admin_header.php'; ?>

    <?php renderFlash(); ?>

    <h1 class="page-title">Service Management Dashboard</h1>
    <?php if ($currentRole === 'engineer'): ?>
        <p class="page-subtitle">
            Personal repair queue: <strong><?= (int)$total_active ?> / <?= MAX_ACTIVE_ORDERS_PER_ENGINEER ?></strong> active slots used (sorted by nearest deadline).
        </p>
    <?php else: ?>
        <p class="page-subtitle">Overview of technical repairs, engineer queues, deadlines, and registrations</p>
    <?php endif; ?>

    <div class="admin-stats" style="grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));">
        <div class="stat-card">
            <h3><?= $total_active ?></h3>
            <p>Active Orders</p>
        </div>
        <div class="stat-card">
            <h3><?= $in_progress ?></h3>
            <p>In Progress</p>
        </div>
        <div class="stat-card">
            <h3><?= $ready_count ?></h3>
            <p>Ready for Pickup</p>
        </div>
        <div class="stat-card">
            <h3 style="color: <?= $overdue_count > 0 ? '#dc2626' : '#16a34a' ?>;"><?= $overdue_count ?></h3>
            <p>Overdue Orders</p>
        </div>
    </div>

    <div class="admin-section-box">
        <h3>Filter Orders</h3>
        <form action="index.php" method="GET" id="filterForm">
            <input type="hidden" name="q" id="filterHiddenQ" value="<?= htmlspecialchars($searchQ) ?>">
            <div class="form-grid">
                <div class="form-group">
                    <label>Order Status</label>
                    <select name="status" id="filterStatus">
                        <option value="active_only" <?= $filterStatus === 'active_only' ? 'selected' : '' ?>>All Active (Not Completed)</option>
                        <option value="overdue_only" <?= $filterStatus === 'overdue_only' ? 'selected' : '' ?>>Overdue Only</option>
                        <option value="all" <?= $filterStatus === 'all' ? 'selected' : '' ?>>All Orders (Including Closed)</option>
                        <option value="Accepted" <?= $filterStatus === 'Accepted' ? 'selected' : '' ?>>Accepted</option>
                        <option value="Diagnostics" <?= $filterStatus === 'Diagnostics' ? 'selected' : '' ?>>Diagnostics</option>
                        <option value="In_Progress" <?= $filterStatus === 'In_Progress' ? 'selected' : '' ?>>In Progress</option>
                        <option value="Ready" <?= $filterStatus === 'Ready' ? 'selected' : '' ?>>Ready</option>
                        <option value="Completed" <?= $filterStatus === 'Completed' ? 'selected' : '' ?>>Completed</option>
                    </select>
                </div>
                <?php if ($currentRole !== 'engineer'): ?>
                <div class="form-group">
                    <label>Lead Engineer</label>
                    <select name="engineer_id" id="filterEngineer">
                        <option value="0">-- All Engineers --</option>
                        <?php foreach ($allEngineers as $eng): ?>
                            <option value="<?= $eng['employee_id'] ?>" <?= $filterEngineer === (int)$eng['employee_id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($eng['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="form-group">
                    <label>Date From</label>
                    <input type="date" name="date_from" id="filterDateFrom" value="<?= htmlspecialchars($dateFrom) ?>">
                </div>
                <div class="form-group">
                    <label>Date To</label>
                    <input type="date" name="date_to" id="filterDateTo" value="<?= htmlspecialchars($dateTo) ?>">
                </div>
            </div>
            <div style="display: flex; gap: 10px; margin-top: 15px;">
                <button type="submit" class="btn-primary">Apply Filters</button>
                <a href="index.php" class="btn-secondary">Reset All</a>
            </div>
        </form>

        <div style="display: flex; gap: 12px; align-items: flex-end; flex-wrap: wrap; margin-top: 15px;">
            <div class="form-group" style="flex: 1; min-width: 260px; margin-bottom: 0;">
                <label>Search by Order ID, Client Name, Phone or Device</label>
                <input type="text" id="liveSearchInput" name="q" value="<?= htmlspecialchars($searchQ) ?>" placeholder="Start typing #ID, client name, phone or model..." autocomplete="off">
            </div>
            <button type="button" id="clearSearchBtn" class="btn-secondary" style="<?= $searchQ === '' ? 'display: none;' : '' ?>">Clear Search</button>
        </div>

        <div id="ordersResultsContainer">
            <h3 style="margin-top: 20px;">Service Orders (Found: <?= $totalRows ?>)</h3>
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Client</th>
                            <th>Device</th>
                            <th>Created / Deadline</th>
                            <th>Status</th>
                            <th>Engineer</th>
                            <th>Total & Payment</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($active_orders) > 0): ?>
                            <?php foreach ($active_orders as $idx => $row): ?>
                                <?php $dlInputVal = !empty($row['deadline']) ? date('Y-m-d\TH:i', strtotime($row['deadline'])) : ''; ?>
                                <tr>
                                    <td>
                                        <strong>#<?= $row['order_id'] ?></strong>
                                        <?php if ($currentRole === 'engineer' && !in_array($row['order_status'], ['Ready', 'Completed'], true) && $filterStatus === 'active_only' && $searchQ === ''): ?>
                                            <?php $queuePos = $offset + $idx + 1; ?>
                                            <br><span class="status-badge" style="background:#f0edff;color:#705DFB;font-size:11px;padding:2px 8px;margin-top:4px;display:inline-block;white-space:nowrap;">Queue #<?= $queuePos ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($row['client_name']) ?>
                                        <?php if ($currentRole !== 'engineer'): ?>
                                            <br><small class="sub-text"><?= htmlspecialchars($row['phone_number']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($row['brand'] . ' ' . $row['model']) ?><br>
                                        <small class="sub-text"><?= number_format((float)$row['estimated_hours'], 1) ?> hrs est.</small>
                                    </td>
                                    <td>
                                        <small class="sub-text">In: <?= date('Y-m-d', strtotime($row['order_date'])) ?></small><br>
                                        <?= renderDeadlineBadge($row) ?>
                                    </td>
                                    <td>
                                        <span class="status-badge status-<?= $row['order_status'] ?>">
                                            <?= str_replace('_', ' ', $row['order_status']) ?>
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars($row['engineer_name'] ?? 'Unassigned') ?></td>
                                    <td>
                                        <strong>$<?= number_format($row['total_cost'], 2) ?></strong><br>
                                        <span class="status-badge <?= ($row['payment_status'] ?? 'Unpaid') === 'Paid' ? 'status-Completed' : 'status-Accepted' ?>" style="font-size: 11px; padding: 2px 7px; margin-top: 3px; display: inline-block;">
                                            <?= htmlspecialchars($row['payment_status'] ?? 'Unpaid') ?>
                                            <?= !empty($row['payment_method']) ? ' (' . str_replace('_', ' ', $row['payment_method']) . ')' : '' ?>
                                        </span>
                                    </td>
                                    <td style="white-space: nowrap;">
                                        <a href="order_details.php?order_id=<?= $row['order_id'] ?>" class="btn-primary btn-sm">Details</a>
                                        <button class="btn-secondary btn-sm" onclick="openEditOrderModal(
                                            '<?= $row['order_id'] ?>',
                                            '<?= $row['order_status'] ?>',
                                            '<?= $row['lead_employee_id'] ?>',
                                            '<?= $row['total_cost'] ?>',
                                            '<?= htmlspecialchars($row['payment_status'] ?? 'Unpaid', ENT_QUOTES) ?>',
                                            '<?= htmlspecialchars($row['payment_method'] ?? '', ENT_QUOTES) ?>',
                                            '<?= $dlInputVal ?>'
                                        )">Edit</button>
                                        <?php if ($currentRole !== 'engineer'): ?>
                                            <a href="print_receipt.php?order_id=<?= $row['order_id'] ?>" target="_blank" class="btn-secondary btn-sm">Receipt</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" style="text-align: center; color: #837a9c;">No orders match your filter criteria.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php renderPagination($page, $totalPages, $_GET); ?>
        </div>
    </div>

    <?php if ($canManageOrders): ?>
    <div class="admin-section-box">
        <h3>Register New Order (Fast Checkout)</h3>
        <form action="index.php" method="POST">
            <div class="form-grid">
                <div class="form-group">
                    <label>Existing Client</label>
                    <select id="existing_client_select" name="existing_client_id" onchange="autoFillClientData()">
                        <option value="">-- New Client (fill fields below) --</option>
                        <?php foreach ($clients as $c): ?>
                            <option value="<?= $c['client_id'] ?>" 
                                    data-name="<?= htmlspecialchars($c['name']) ?>" 
                                    data-phone="<?= htmlspecialchars($c['phone_number']) ?>" 
                                    data-email="<?= htmlspecialchars($c['email']) ?>">
                                <?= htmlspecialchars($c['name']) ?> (<?= htmlspecialchars($c['phone_number']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Client Name / Company</label>
                    <input type="text" id="client_name" name="client_name" placeholder="e.g. John Doe" required>
                </div>

                <div class="form-group">
                    <label>Phone Number</label>
                    <input type="text" id="client_phone" name="client_phone" placeholder="e.g. +380971234567" required>
                </div>

                <div class="form-group">
                    <label>Email Address</label>
                    <input type="email" id="client_email" name="client_email" placeholder="e.g. client@example.com">
                </div>

                <div class="form-group">
                    <label>Client's Registered Device</label>
                    <select id="existing_device_select" name="existing_device_id" onchange="autoFillDeviceData()" disabled>
                        <option value="">-- New Device (fill fields below) --</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Device Category</label>
                    <select id="device_type_id" name="type_id" required>
                        <?php foreach ($devTypes as $dt): ?>
                            <option value="<?= $dt['type_id'] ?>"><?= htmlspecialchars($dt['category_info']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Brand</label>
                    <input type="text" id="device_brand" name="brand" placeholder="e.g. ASUS / Apple" required>
                </div>

                <div class="form-group">
                    <label>Model</label>
                    <input type="text" id="device_model" name="model" placeholder="e.g. ROG Strix G15" required>
                </div>

                <div class="form-group">
                    <label>Serial Number</label>
                    <input type="text" id="device_serial" name="serial_number" placeholder="e.g. SN-9812471" required>
                </div>

                <div class="form-group">
                    <label>Initial Service</label>
                    <select id="initial_service_select" name="initial_service_id" onchange="updateOrderEstimate()">
                        <option value="" data-price="10.00" data-hours="1.0">-- Diagnostics Only ($10.00, 1.0h) --</option>
                        <?php foreach ($services as $s): ?>
                            <option value="<?= $s['service_id'] ?>" data-price="<?= $s['base_price'] ?>" data-hours="<?= $s['estimated_hours'] ?>">
                                <?= htmlspecialchars($s['service_name']) ?> ($<?= number_format($s['base_price'], 2) ?>, <?= $s['estimated_hours'] ?>h)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Assigned Engineer (Queue & Limit 5)</label>
                    <select id="lead_employee_select" name="lead_employee_id" onchange="updateOrderEstimate()" required>
                        <?php foreach ($engineers as $eng): ?>
                            <?php $isFull = ((int)$eng['active_cnt'] >= MAX_ACTIVE_ORDERS_PER_ENGINEER); ?>
                            <option value="<?= $eng['employee_id'] ?>"
                                    data-queued-hours="<?= (float)$eng['queued_hours'] ?>"
                                    data-active-cnt="<?= (int)$eng['active_cnt'] ?>"
                                    <?= $isFull ? 'disabled' : '' ?>>
                                <?= htmlspecialchars($eng['full_name']) ?> — <?= (int)$eng['active_cnt'] ?>/<?= MAX_ACTIVE_ORDERS_PER_ENGINEER ?> active (~<?= number_format((float)$eng['queued_hours'], 1) ?>h queue)<?= $isFull ? ' [FULL]' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small id="deadline_preview_hint" style="display:block; margin-top:4px; color:#705DFB; font-weight:600;"></small>
                </div>

                <div class="form-group">
                    <label>Total Cost ($)</label>
                    <input type="number" step="0.01" id="total_cost_input" name="total_cost" value="10.00" placeholder="10.00" required>
                </div>
            </div>

            <button type="submit" name="add_order" class="btn-primary mt-20">Create Order</button>
        </form>
    </div>
    <?php endif; ?>
</div>

<div id="editOrderModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3 id="modal_order_title">Edit Order</h3>
            <button class="close-btn" onclick="closeEditOrderModal()">&times;</button>
        </div>

        <form action="index.php" method="POST" id="editOrderForm">
            <input type="hidden" id="edit_order_id" name="order_id">

            <div class="form-grid">
                <div class="form-group" style="grid-column: 1 / -1;">
                    <label>Order Status</label>
                    <select id="edit_order_status" name="order_status">
                        <option value="Accepted">Accepted</option>
                        <option value="Diagnostics">Diagnostics</option>
                        <option value="In_Progress">In Progress</option>
                        <option value="Ready">Ready</option>
                        <option value="Completed">Completed (Close Order)</option>
                    </select>
                </div>

                <?php if ($canManageOrders): ?>
                <div class="form-group" style="grid-column: 1 / -1;">
                    <label>Assigned Engineer</label>
                    <select id="edit_lead_employee_id" name="lead_employee_id">
                        <?php foreach ($engineers as $eng): ?>
                            <option value="<?= $eng['employee_id'] ?>">
                                <?= htmlspecialchars($eng['full_name']) ?> (<?= (int)$eng['active_cnt'] ?>/<?= MAX_ACTIVE_ORDERS_PER_ENGINEER ?> active)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Deadline</label>
                    <input type="datetime-local" id="edit_deadline" name="deadline">
                </div>

                <div class="form-group">
                    <label>Total Price ($)</label>
                    <input type="number" step="0.01" id="edit_total_cost" name="total_cost" required>
                </div>

                <div class="form-group">
                    <label>Payment Status</label>
                    <select id="edit_payment_status" name="payment_status" onchange="togglePaymentMethodField()">
                        <option value="Unpaid">Unpaid</option>
                        <option value="Paid">Paid</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Payment Method</label>
                    <select id="edit_payment_method" name="payment_method">
                        <option value="">-- Not Paid Yet --</option>
                        <option value="Cash">Cash</option>
                        <option value="Card">Card</option>
                        <option value="Bank_Transfer">Bank Transfer</option>
                    </select>
                </div>
                <?php endif; ?>
            </div>

            <div class="btn-group mt-20" style="justify-content: space-between; align-items: center;">
                <?php if ($isSuperadmin): ?>
                <button type="submit" name="delete_order" class="btn-danger" onclick="return confirmDeleteOrder();">Delete Order</button>
                <?php else: ?>
                <span></span>
                <?php endif; ?>

                <div style="display: flex; gap: 10px;">
                    <button type="button" class="btn-secondary" onclick="closeEditOrderModal()">Cancel</button>
                    <button type="submit" name="update_order" class="btn-primary">Save Changes</button>
                </div>
            </div>
        </form>
    </div>
</div>

<footer class="admin-footer">
    <div class="container">
        <p>&copy; 2026 CyberFix Technical Service Management. All rights reserved.</p>
    </div>
</footer>

<script>
const allClientDevices = <?= json_encode($allDevices, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

const searchInput = document.getElementById('liveSearchInput');
const clearBtn = document.getElementById('clearSearchBtn');
const resultsContainer = document.getElementById('ordersResultsContainer');
const filterHiddenQ = document.getElementById('filterHiddenQ');

let activeController = null;
let debounceTimer = null;

function fetchOrdersResults(queryVal) {
    if (activeController) activeController.abort();
    activeController = new AbortController();

    const statusVal   = document.getElementById('filterStatus')?.value || '';
    const engineerVal = document.getElementById('filterEngineer')?.value || '';
    const dateFromVal = document.getElementById('filterDateFrom')?.value || '';
    const dateToVal   = document.getElementById('filterDateTo')?.value || '';

    if (filterHiddenQ) filterHiddenQ.value = queryVal;
    if (clearBtn) clearBtn.style.display = queryVal.length > 0 ? 'inline-block' : 'none';

    const params = new URLSearchParams();
    if (queryVal !== '') params.set('q', queryVal);
    if (statusVal !== '') params.set('status', statusVal);
    if (engineerVal !== '' && engineerVal !== '0') params.set('engineer_id', engineerVal);
    if (dateFromVal !== '') params.set('date_from', dateFromVal);
    if (dateToVal !== '') params.set('date_to', dateToVal);

    const newUrl = 'index.php' + (params.toString() ? '?' + params.toString() : '');
    window.history.replaceState({}, '', newUrl);

    fetch(newUrl, { signal: activeController.signal })
        .then(res => res.text())
        .then(html => {
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');
            const newBox = doc.getElementById('ordersResultsContainer');
            if (newBox && resultsContainer) resultsContainer.innerHTML = newBox.innerHTML;
        })
        .catch(err => { if (err.name !== 'AbortError') console.error(err); });
}

if (searchInput) {
    searchInput.addEventListener('input', function () {
        clearTimeout(debounceTimer);
        const val = searchInput.value;
        debounceTimer = setTimeout(() => fetchOrdersResults(val), 200);
    });
}

if (clearBtn && searchInput) {
    clearBtn.addEventListener('click', function () {
        searchInput.value = '';
        searchInput.focus();
        fetchOrdersResults('');
    });
}

function autoFillClientData() {
    const select = document.getElementById('existing_client_select');
    const selectedOption = select.options[select.selectedIndex];

    const nameInput = document.getElementById('client_name');
    const phoneInput = document.getElementById('client_phone');
    const emailInput = document.getElementById('client_email');
    const deviceSelect = document.getElementById('existing_device_select');

    deviceSelect.innerHTML = '<option value="">-- New Device (fill fields below) --</option>';

    if (select.value !== "") {
        const clientId = parseInt(select.value, 10);
        nameInput.value = selectedOption.getAttribute('data-name') || '';
        phoneInput.value = selectedOption.getAttribute('data-phone') || '';
        emailInput.value = selectedOption.getAttribute('data-email') || '';

        nameInput.readOnly = true;
        phoneInput.readOnly = true;
        emailInput.readOnly = true;

        const clientDevices = allClientDevices.filter(d => parseInt(d.client_id, 10) === clientId);
        if (clientDevices.length > 0) {
            deviceSelect.disabled = false;
            clientDevices.forEach(dev => {
                const opt = document.createElement('option');
                opt.value = dev.device_id;
                opt.textContent = `#${dev.device_id} — ${dev.brand} ${dev.model} (S/N: ${dev.serial_number || 'N/A'})`;
                opt.setAttribute('data-type', dev.type_id);
                opt.setAttribute('data-brand', dev.brand);
                opt.setAttribute('data-model', dev.model);
                opt.setAttribute('data-serial', dev.serial_number || '');
                deviceSelect.appendChild(opt);
            });
        } else {
            deviceSelect.disabled = true;
        }
    } else {
        nameInput.value = '';
        phoneInput.value = '';
        emailInput.value = '';

        nameInput.readOnly = false;
        phoneInput.readOnly = false;
        emailInput.readOnly = false;
        deviceSelect.disabled = true;
    }

    autoFillDeviceData();
}

function autoFillDeviceData() {
    const deviceSelect = document.getElementById('existing_device_select');
    const selectedOption = deviceSelect.options[deviceSelect.selectedIndex];

    const typeSelect = document.getElementById('device_type_id');
    const brandInput = document.getElementById('device_brand');
    const modelInput = document.getElementById('device_model');
    const serialInput = document.getElementById('device_serial');

    if (deviceSelect.value !== "") {
        typeSelect.value = selectedOption.getAttribute('data-type') || '';
        brandInput.value = selectedOption.getAttribute('data-brand') || '';
        modelInput.value = selectedOption.getAttribute('data-model') || '';
        serialInput.value = selectedOption.getAttribute('data-serial') || '';

        typeSelect.disabled = true;
        brandInput.readOnly = true;
        modelInput.readOnly = true;
        serialInput.readOnly = true;
    } else {
        brandInput.value = '';
        modelInput.value = '';
        serialInput.value = '';

        typeSelect.disabled = false;
        brandInput.readOnly = false;
        modelInput.readOnly = false;
        serialInput.readOnly = false;
    }
}

function updateOrderEstimate() {
    const srvSelect = document.getElementById('initial_service_select');
    const engSelect = document.getElementById('lead_employee_select');
    const priceInput = document.getElementById('total_cost_input');
    const hint = document.getElementById('deadline_preview_hint');

    let serviceHours = 1.0;
    if (srvSelect) {
        const opt = srvSelect.options[srvSelect.selectedIndex];
        const price = opt.getAttribute('data-price');
        serviceHours = parseFloat(opt.getAttribute('data-hours') || '1.0');
        if (priceInput) {
            priceInput.value = (price !== null && price !== '') ? parseFloat(price).toFixed(2) : '10.00';
        }
    }

    if (engSelect && hint) {
        const engOpt = engSelect.options[engSelect.selectedIndex];
        const queuedHours = parseFloat(engOpt?.getAttribute('data-queued-hours') || '0');
        const totalDays = Math.max(1, Math.ceil((queuedHours + serviceHours) / 6.0));
        const estDate = new Date();
        estDate.setDate(estDate.getDate() + totalDays);
        const yyyy = estDate.getFullYear();
        const mm = String(estDate.getMonth() + 1).padStart(2, '0');
        const dd = String(estDate.getDate()).padStart(2, '0');
        hint.textContent = `Auto-deadline: ${yyyy}-${mm}-${dd} 18:00 (${totalDays} work day${totalDays > 1 ? 's' : ''} incl. queue)`;
    }
}

function togglePaymentMethodField() {
    const payStatus = document.getElementById('edit_payment_status');
    const payMethod = document.getElementById('edit_payment_method');
    if (!payStatus || !payMethod) return;

    if (payStatus.value === 'Unpaid') {
        payMethod.value = '';
        payMethod.disabled = true;
    } else {
        payMethod.disabled = false;
        if (payMethod.value === '') payMethod.value = 'Card';
    }
}

function openEditOrderModal(orderId, status, employeeId, totalCost, paymentStatus, paymentMethod, deadlineVal) {
    document.getElementById('modal_order_title').innerText = 'Edit Order #' + orderId;
    document.getElementById('edit_order_id').value = orderId;
    document.getElementById('edit_order_status').value = status;

    const empField = document.getElementById('edit_lead_employee_id');
    const costField = document.getElementById('edit_total_cost');
    const payStatusField = document.getElementById('edit_payment_status');
    const payMethodField = document.getElementById('edit_payment_method');
    const deadlineField = document.getElementById('edit_deadline');

    if (empField) empField.value = employeeId;
    if (costField) costField.value = totalCost;
    if (deadlineField) deadlineField.value = deadlineVal || '';
    if (payStatusField) payStatusField.value = paymentStatus || 'Unpaid';
    if (payMethodField) payMethodField.value = paymentMethod || '';
    togglePaymentMethodField();

    document.getElementById('editOrderModal').classList.add('active');
}

function closeEditOrderModal() {
    document.getElementById('editOrderModal').classList.remove('active');
}

function confirmDeleteOrder() {
    const orderId = document.getElementById('edit_order_id').value;
    return confirm(`Are you sure you want to delete order #${orderId}? This action cannot be undone!`);
}

document.addEventListener('DOMContentLoaded', updateOrderEstimate);
</script>

</body>
</html>