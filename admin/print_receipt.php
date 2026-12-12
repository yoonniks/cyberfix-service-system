<?php

declare(strict_types=1);

/**
 * Друкована квитанція сервісного центру «CyberFix».
 *
 * Формує квитанцію для окремого замовлення або зведений пакетний чек
 * для всіх пристроїв клієнта, прийнятих за вказану дату.
 */

require_once '../includes/auth.php';
require_once '../config/db.php';

checkAccess(['Superadmin', 'Operator']);

// Отримання параметрів запиту (одиночне замовлення або пакет за датою)
$orderId   = isset($_GET['order_id']) ? (int)$_GET['order_id'] : (int)($_GET['id'] ?? 0);
$clientId  = isset($_GET['client_id']) ? (int)$_GET['client_id'] : 0;
$batchDate = trim($_GET['date'] ?? '');

// Базовий SQL-запит для вибірки замовлення разом із клієнтом, пристроєм та інженером
$baseSelectSql = "
    SELECT 
        o.order_id,
        o.client_id,
        o.device_id,
        o.order_date,
        o.completion_date,
        o.deadline,
        o.order_status,
        o.payment_status,
        o.payment_method,
        o.estimated_hours,
        o.total_cost,
        c.name AS client_name,
        c.phone_number,
        c.email,
        c.client_type,
        d.brand,
        d.model,
        d.serial_number,
        dt.device_kind,
        dt.service_category,
        s.service_name,
        s.description AS service_desc,
        s.base_price AS initial_price,
        s.estimated_hours AS initial_hours,
        CONCAT(e.first_name, ' ', e.last_name) AS engineer_name
    FROM Orders o
    JOIN Clients c ON o.client_id = c.client_id
    JOIN Devices d ON o.device_id = d.device_id
    LEFT JOIN Device_Types dt ON d.type_id = dt.type_id
    LEFT JOIN Services s ON o.initial_service_id = s.service_id
    LEFT JOIN Employees e ON o.lead_employee_id = e.employee_id
";

$orders = [];

if ($clientId > 0 && $batchDate !== '') {
    $stmt = $pdo->prepare($baseSelectSql . "
        WHERE o.client_id = :cid AND DATE(o.order_date) = :dt
        ORDER BY o.order_id ASC
    ");
    $stmt->execute(['cid' => $clientId, 'dt' => $batchDate]);
    $orders = $stmt->fetchAll();
} elseif ($orderId > 0) {
    $stmt = $pdo->prepare($baseSelectSql . " WHERE o.order_id = :id");
    $stmt->execute(['id' => $orderId]);
    $orders = $stmt->fetchAll();
}

if (empty($orders)) {
    http_response_code(404);
    exit('Order not found.');
}

// Визначення режиму чека та підрахунок кількості замовлень клієнта за цей день
$first    = $orders[0];
$isBatch  = count($orders) > 1;
$orderDay = date('Y-m-d', strtotime($first['order_date']));

$sameDayCount = count($orders);
if (!$isBatch) {
    $stmtCount = $pdo->prepare("
        SELECT COUNT(*) 
        FROM Orders 
        WHERE client_id = :cid AND DATE(order_date) = :dt
    ");
    $stmtCount->execute([
        'cid' => (int)$first['client_id'],
        'dt'  => $orderDay,
    ]);
    $sameDayCount = (int)$stmtCount->fetchColumn();
}

// Підготовлений запит для деталізації виконаних процедур (без невдалих спроб)
$appStmt = $pdo->prepare("
    SELECT 
        s.service_name,
        s.description,
        s.base_price,
        s.estimated_hours,
        a.result_status,
        it.type_name AS issue_type
    FROM Applied_Services a
    JOIN Services s ON a.service_id = s.service_id
    JOIN Device_Issues di ON a.issue_id = di.issue_id
    JOIN Issue_Types it ON di.issue_type_id = it.issue_type_id
    WHERE a.order_id = :oid
      AND a.result_status != 'Failed_Needs_Another_Service'
    ORDER BY a.start_date ASC
");

// Розрахунок загальної вартості та параметрів оплати
$grandTotal = array_reduce(
    $orders,
    static fn(float $sum, array $o): float => $sum + (float)$o['total_cost'],
    0.0
);

$paymentStatus = $first['payment_status'] ?? 'Unpaid';
$paymentClass  = ($paymentStatus === 'Paid') ? 'receipt-payment-paid' : 'receipt-payment-unpaid';

$pageTitle = $isBatch
    ? 'Batch Receipt - ' . htmlspecialchars($first['client_name'])
    : 'Receipt #' . (int)$first['order_id'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?> - CyberFix</title>
    <link rel="stylesheet" href="../assets/css/style_admin.css?v=4">
    <link rel="icon" type="image/png" href="../assets/img/logo.png">
</head>
<body class="receipt-page">

<!-- Панель дій (приховується під час друку) -->
<div class="receipt-actions">
    <a href="index.php" class="btn-secondary">Back to Orders</a>
    <div class="flex-row">
        <?php if ($sameDayCount > 1 && !$isBatch): ?>
            <a href="print_receipt.php?client_id=<?= (int)$first['client_id'] ?>&date=<?= urlencode($orderDay) ?>" class="btn-secondary">
                Combine All <?= $sameDayCount ?> Client Devices
            </a>
        <?php endif; ?>
        <button type="button" onclick="window.print()" class="btn-primary">Print Receipt</button>
    </div>
</div>

<!-- Бланк квитанції -->
<div class="receipt-box">
    <div class="receipt-header">
        <div class="receipt-brand">
            <img src="../assets/img/logo.png" alt="CyberFix Logo">
            <div>
                <h1>CyberFix Service</h1>
                <small class="receipt-brand-sub">Technical Repair &amp; Maintenance</small>
            </div>
        </div>
        <div class="receipt-meta">
            <strong><?= $isBatch ? 'Batch Receipt (' . count($orders) . ' devices)' : 'Receipt #' . (int)$first['order_id'] ?></strong><br>
            Created: <?= date('Y-m-d H:i', strtotime($first['order_date'])) ?><br>
            <?php if (!$isBatch && !empty($first['deadline'])): ?>
                Deadline: <?= date('Y-m-d H:i', strtotime($first['deadline'])) ?><br>
            <?php endif; ?>
            Status: <?= $isBatch ? 'Multiple Orders' : htmlspecialchars(str_replace('_', ' ', $first['order_status'])) ?>
        </div>
    </div>

    <!-- Дані клієнта -->
    <div class="receipt-section-title">Client Information</div>
    <div class="receipt-grid">
        <div>
            <span>Full Name / Company</span>
            <strong><?= htmlspecialchars($first['client_name']) ?></strong>
        </div>
        <div>
            <span>Client Type</span>
            <?= htmlspecialchars($first['client_type']) ?>
        </div>
        <div>
            <span>Phone Number</span>
            <?= htmlspecialchars($first['phone_number']) ?>
        </div>
        <div>
            <span>Email</span>
            <?= htmlspecialchars($first['email'] ?: '-') ?>
        </div>
    </div>

    <!-- Інформація про пристрій (лише для одиночного чека) -->
    <?php if (!$isBatch): ?>
        <div class="receipt-section-title">Device Information</div>
        <div class="receipt-grid">
            <div>
                <span>Device</span>
                <strong><?= htmlspecialchars($first['brand'] . ' ' . $first['model']) ?></strong>
            </div>
            <div>
                <span>Category</span>
                <?= htmlspecialchars($first['device_kind'] ?? '-') ?> (<?= htmlspecialchars($first['service_category'] ?? '-') ?>)
            </div>
            <div>
                <span>Serial Number</span>
                <code><?= htmlspecialchars($first['serial_number'] ?: 'N/A') ?></code>
            </div>
            <div>
                <span>Assigned Engineer</span>
                <?= htmlspecialchars($first['engineer_name'] ?? 'Unassigned') ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Перелік наданих послуг -->
    <div class="receipt-section-title">Services Performed</div>
    <table class="receipt-table">
        <thead>
            <tr>
                <?php if ($isBatch): ?>
                    <th>Order &amp; Device</th>
                <?php endif; ?>
                <th>Service &amp; Issue</th>
                <th>Est. Time</th>
                <th class="text-right">Amount</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($orders as $ord): ?>
                <?php
                $appStmt->execute(['oid' => (int)$ord['order_id']]);
                $appliedList = $appStmt->fetchAll();

                $deviceCell = '<strong>#' . (int)$ord['order_id'] . '</strong> — '
                    . htmlspecialchars($ord['brand'] . ' ' . $ord['model'])
                    . '<br><small class="receipt-desc-text">S/N: '
                    . htmlspecialchars($ord['serial_number'] ?: 'N/A') . '</small>';
                ?>

                <?php if (!empty($appliedList)): ?>
                    <?php foreach ($appliedList as $item): ?>
                        <tr>
                            <?php if ($isBatch): ?>
                                <td><?= $deviceCell ?></td>
                            <?php endif; ?>
                            <td>
                                <strong><?= htmlspecialchars($item['service_name']) ?></strong>
                                <small class="receipt-issue-tag">(Issue: <?= htmlspecialchars($item['issue_type']) ?>)</small><br>
                                <small class="receipt-desc-text"><?= htmlspecialchars($item['description']) ?></small>
                            </td>
                            <td><?= htmlspecialchars((string)$item['estimated_hours']) ?> hrs</td>
                            <td class="text-right"><strong>$<?= number_format((float)$item['base_price'], 2) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                <?php elseif (!empty($ord['service_name'])): ?>
                    <tr>
                        <?php if ($isBatch): ?>
                            <td><?= $deviceCell ?></td>
                        <?php endif; ?>
                        <td>
                            <strong><?= htmlspecialchars($ord['service_name']) ?></strong><br>
                            <small class="receipt-desc-text"><?= htmlspecialchars($ord['service_desc'] ?? 'Initial service') ?></small>
                        </td>
                        <td><?= htmlspecialchars((string)$ord['initial_hours']) ?> hrs</td>
                        <td class="text-right"><strong>$<?= number_format((float)$ord['initial_price'], 2) ?></strong></td>
                    </tr>
                <?php else: ?>
                    <tr>
                        <?php if ($isBatch): ?>
                            <td><?= $deviceCell ?></td>
                        <?php endif; ?>
                        <td>
                            <strong>Technical Diagnostics</strong><br>
                            <small class="receipt-desc-text">Full hardware inspection and testing</small>
                        </td>
                        <td><?= htmlspecialchars((string)$ord['estimated_hours']) ?> hrs</td>
                        <td class="text-right"><strong>$<?= number_format((float)$ord['total_cost'], 2) ?></strong></td>
                    </tr>
                <?php endif; ?>
            <?php endforeach; ?>
        </tbody>
    </table>

    <!-- Підсумкова сума та статус оплати -->
    <div class="receipt-total-row">
        Total: $<?= number_format($grandTotal, 2) ?>
        <div class="receipt-payment-info <?= $paymentClass ?>">
            Payment Status: <?= htmlspecialchars($paymentStatus) ?>
            <?= !empty($first['payment_method']) ? ' (' . htmlspecialchars(str_replace('_', ' ', $first['payment_method'])) . ')' : '' ?>
        </div>
    </div>

    <!-- Підписи сторін -->
    <div class="receipt-signatures">
        <div class="receipt-sig-line">Service Representative</div>
        <div class="receipt-sig-line">Client Signature</div>
    </div>
</div>

</body>
</html>