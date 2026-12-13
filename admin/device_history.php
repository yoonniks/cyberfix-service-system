<?php

declare(strict_types=1);

/**
 * Сторінка паспорта та хронологічного переліку обслуговування пристрою CyberFix.
 * Відображає реєстраційні дані пристрою, інформацію про власника та загальний
 * хронологічний журнал наданих послуг і виявлених несправностей із прив'язкою до замовлень.
 */

require_once '../includes/auth.php';
require_once '../includes/helpers.php';
require_once '../config/db.php';

checkAccess(['Superadmin', 'Operator', 'Engineer']);

$currentRole = strtolower(trim((string)($_SESSION['admin_role'] ?? '')));
$isEngineer  = ($currentRole === 'engineer');

$deviceId = (int)($_GET['device_id'] ?? 0);
if ($deviceId <= 0) {
    setFlash('error', 'Invalid device ID specified.');
    header('Location: devices.php');
    exit;
}

// 1. Отримання структурованих реєстраційних даних пристрою та власника
$deviceStmt = $pdo->prepare('
    SELECT d.device_id, d.brand, d.model, d.serial_number, d.first_service_date,
           c.client_id, c.name AS owner_name, c.client_type, c.phone_number AS owner_phone, c.email AS owner_email,
           dt.device_kind, dt.service_category
    FROM Devices d
    JOIN Clients c ON d.client_id = c.client_id
    JOIN Device_Types dt ON d.type_id = dt.type_id
    WHERE d.device_id = :did
');
$deviceStmt->execute(['did' => $deviceId]);
$device = $deviceStmt->fetch();

if (!$device) {
    setFlash('error', "Device #{$deviceId} not found.");
    header('Location: devices.php');
    exit;
}

// 2. Вибірка всіх виявлених проблем пристрою з прив'язкою до замовлення
$issuesStmt = $pdo->prepare("
    SELECT di.issue_id, di.order_id, di.registration_date, di.issue_description, di.status, di.resolution_date,
           it.type_name AS issue_category,
           CONCAT(e.first_name, ' ', e.last_name) AS engineer_name
    FROM Device_Issues di
    JOIN Issue_Types it ON di.issue_type_id = it.issue_type_id
    LEFT JOIN Employees e ON di.employee_id = e.employee_id
    WHERE di.device_id = :did
    ORDER BY di.registration_date DESC, di.issue_id DESC
");
$issuesStmt->execute(['did' => $deviceId]);
$issues = $issuesStmt->fetchAll();

// Індексуємо проблеми за issue_id та відстежуємо, які з них вже прив'язані до послуг
$issuesMap      = [];
$linkedIssueIds = [];
foreach ($issues as $iss) {
    $issuesMap[(int)$iss['issue_id']] = $iss;
}

// 3. Вибірка всіх наданих послуг пристрою з прив'язкою до замовлення та проблеми
$servicesStmt = $pdo->prepare('
    SELECT a.applied_service_id, a.order_id, a.issue_id, a.start_date, a.result_status, a.completion_date,
           s.service_name,
           it.type_name AS issue_category,
           di.issue_description,
           di.status AS issue_status
    FROM Applied_Services a
    JOIN Services s ON a.service_id = s.service_id
    LEFT JOIN Device_Issues di ON a.issue_id = di.issue_id
    LEFT JOIN Issue_Types it ON di.issue_type_id = it.issue_type_id
    WHERE a.device_id = :did
    ORDER BY a.start_date DESC, a.applied_service_id DESC
');
$servicesStmt->execute(['did' => $deviceId]);
$appliedServices = $servicesStmt->fetchAll();

// Формуємо єдиний хронологічний перелік (послуги + окремі невирішені/неприв'язані проблеми)
$timeline = [];

foreach ($appliedServices as $srv) {
    $linkedIssueId = !empty($srv['issue_id']) ? (int)$srv['issue_id'] : null;
    if ($linkedIssueId !== null) {
        $linkedIssueIds[$linkedIssueId] = true;
    }

    $timeline[] = [
        'entry_type'        => 'service',
        'event_date'        => (string)$srv['start_date'],
        'sort_ts'           => strtotime((string)$srv['start_date']),
        'order_id'          => (int)$srv['order_id'],
        'service_id'        => (int)$srv['applied_service_id'],
        'service_name'      => (string)$srv['service_name'],
        'result_status'     => (string)$srv['result_status'],
        'completion_date'   => $srv['completion_date'],
        'issue_id'          => $linkedIssueId,
        'issue_category'    => (string)($srv['issue_category'] ?? ''),
        'issue_description' => (string)($srv['issue_description'] ?? ''),
        'issue_status'      => (string)($srv['issue_status'] ?? ''),
    ];
}

// Додаємо в перелік проблеми, до яких ще не застосовували жодної послуги
foreach ($issues as $iss) {
    $iid = (int)$iss['issue_id'];
    if (isset($linkedIssueIds[$iid])) {
        continue;
    }

    $timeline[] = [
        'entry_type'        => 'issue_only',
        'event_date'        => (string)$iss['registration_date'],
        'sort_ts'           => strtotime((string)$iss['registration_date']),
        'order_id'          => (int)$iss['order_id'],
        'issue_id'          => $iid,
        'issue_category'    => (string)$iss['issue_category'],
        'issue_description' => (string)$iss['issue_description'],
        'issue_status'      => (string)$iss['status'],
        'engineer_name'     => (string)($iss['engineer_name'] ?? 'Unassigned'),
    ];
}

// Сортуємо об'єднаний перелік за датою (від найновіших подій до найстаріших)
usort($timeline, static fn(array $a, array $b): int => $b['sort_ts'] <=> $a['sort_ts']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CyberFix Admin - Device #<?= (int)$device['device_id'] ?> History</title>
    <link rel="stylesheet" href="../assets/css/style_admin.css?v=7">
    <link rel="icon" type="image/png" href="../assets/img/logo.png">
</head>
<body>
    <div class="container min-page-height">
        <?php include '../includes/admin_header.php'; ?>

        <div class="details-header-row">
            <div class="details-header-info">
                <h1 class="page-title">Device #<?= (int)$device['device_id'] ?> — Service History</h1>
                <p class="page-subtitle mb-0">
                    Registration profile and chronological log of services and linked hardware/software issues
                </p>
            </div>
            <div class="details-header-actions">
                <a href="devices.php" class="btn-secondary">&larr; Back to Devices</a>
            </div>
        </div>

        <?php renderFlash(); ?>

        <!-- Структурована інформація про пристрій та власника -->
        <div class="admin-section-box mb-22">
            <h3>Device &amp; Owner Information</h3>
            <div class="receipt-grid">
                <div>
                    <span>Registration ID</span>
                    <strong>#<?= (int)$device['device_id'] ?></strong>
                </div>
                <div>
                    <span>First Service Registration</span>
                    <strong><?= htmlspecialchars(date('Y-m-d H:i', strtotime((string)$device['first_service_date']))) ?></strong>
                </div>
                <div>
                    <span>Brand &amp; Model</span>
                    <strong><?= htmlspecialchars((string)$device['brand'] . ' ' . (string)$device['model']) ?></strong>
                </div>
                <div>
                    <span>Serial Number</span>
                    <code><?= htmlspecialchars((string)$device['serial_number']) ?></code>
                </div>
                <div>
                    <span>Device Category</span>
                    <strong><?= htmlspecialchars((string)$device['device_kind']) ?></strong> (<?= htmlspecialchars((string)$device['service_category']) ?>)
                </div>
                <div>
                    <span>Owner</span>
                    <strong><?= htmlspecialchars((string)$device['owner_name']) ?></strong> (<?= htmlspecialchars((string)$device['client_type']) ?>)
                </div>
                <?php if (!$isEngineer): ?>
                    <div>
                        <span>Owner Phone</span>
                        <strong><?= htmlspecialchars((string)$device['owner_phone']) ?></strong>
                    </div>
                    <div>
                        <span>Owner Email</span>
                        <strong><?= htmlspecialchars((string)($device['owner_email'] ?: '—')) ?></strong>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Єдиний хронологічний перелік наданих послуг і виявлених проблем -->
        <div class="admin-section-box">
            <h3>Services &amp; Issues Log (<?= count($timeline) ?>)</h3>

            <?php if (count($timeline) === 0): ?>
                <p class="table-empty">No services or issues have been recorded for this device yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Service / Issue &amp; Order</th>
                                <th>Linked Issue</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($timeline as $item): ?>
                                <?php if ($item['entry_type'] === 'service'): ?>
                                    <?php
                                    $resBadge = 'badge-warning-soft';
                                    if ($item['result_status'] === 'Successful') {
                                        $resBadge = 'status-Completed';
                                    } elseif ($item['result_status'] === 'Failed_Needs_Another_Service') {
                                        $resBadge = 'badge-danger-soft';
                                    }
                                    ?>
                                    <tr>
                                        <td class="nowrap"><?= htmlspecialchars(date('Y-m-d H:i', strtotime($item['event_date']))) ?></td>
                                        <td>
                                            <strong><?= htmlspecialchars($item['service_name']) ?></strong>
                                            <?php if ($item['order_id'] > 0): ?>
                                                (<a href="order_details.php?order_id=<?= $item['order_id'] ?>" class="text-primary">Order #<?= $item['order_id'] ?></a>)
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($item['issue_id'] !== null): ?>
                                                <strong>Issue #<?= $item['issue_id'] ?> — <?= htmlspecialchars($item['issue_category']) ?>:</strong>
                                                <?= htmlspecialchars($item['issue_description']) ?>
                                            <?php else: ?>
                                                <span class="sub-text">Preventive / General service (no issue)</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="nowrap">
                                            <span class="status-badge <?= $resBadge ?>">
                                                <?= htmlspecialchars(str_replace('_', ' ', $item['result_status'])) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php
                                    $issBadge = 'badge-queue';
                                    if ($item['issue_status'] === 'Resolved') {
                                        $issBadge = 'status-Completed';
                                    } elseif ($item['issue_status'] === 'Unresolvable') {
                                        $issBadge = 'badge-danger-soft';
                                    } elseif ($item['issue_status'] === 'In_Progress') {
                                        $issBadge = 'status-In_Progress';
                                    }
                                    ?>
                                    <tr>
                                        <td class="nowrap"><?= htmlspecialchars(date('Y-m-d H:i', strtotime($item['event_date']))) ?></td>
                                        <td>
                                            <strong>Detected Issue #<?= $item['issue_id'] ?> — <?= htmlspecialchars($item['issue_category']) ?></strong>
                                            <?php if ($item['order_id'] > 0): ?>
                                                (<a href="order_details.php?order_id=<?= $item['order_id'] ?>" class="text-primary">Order #<?= $item['order_id'] ?></a>)
                                            <?php endif; ?>
                                            <br>
                                            <small class="sub-text"><?= htmlspecialchars($item['issue_description']) ?></small>
                                        </td>
                                        <td>
                                            <span class="sub-text">No service applied yet</span>
                                        </td>
                                        <td class="nowrap">
                                            <span class="status-badge <?= $issBadge ?>">
                                                <?= htmlspecialchars(str_replace('_', ' ', $item['issue_status'])) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <footer class="admin-footer">
        <div class="container">
            <p>&copy; 2026 CyberFix Technical Service Management. All rights reserved.</p>
        </div>
    </footer>

    <script src="../assets/js/admin.js?v=2"></script>
</body>
</html>