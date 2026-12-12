<?php

declare(strict_types=1);

/**
 * Публічна сторінка онлайн-трекінгу статусу замовлення сервісного центру CyberFix.
 * Дозволяє клієнтам відстежувати активні замовлення за ідентифікатором або номером телефону без авторизації.
 */

require_once 'config/db.php';

$searchQuery = trim((string)($_GET['q'] ?? $_GET['order_id'] ?? ''));
$ordersList  = [];
$errorMsg    = '';

// Пошук активних замовлень за числовим ідентифікатором або номером телефону клієнта
if ($searchQuery !== '') {
    if (ctype_digit($searchQuery)) {
        $stmt = $pdo->prepare("
            SELECT
                o.order_id,
                o.order_date,
                o.deadline,
                o.order_status,
                o.payment_status,
                o.estimated_hours,
                o.total_cost,
                d.brand,
                d.model,
                s.service_name AS initial_service,
                CONCAT(e.first_name, ' ', e.last_name) AS engineer_name
            FROM Orders o
            JOIN Devices d ON o.device_id = d.device_id
            LEFT JOIN Services s ON o.initial_service_id = s.service_id
            LEFT JOIN Employees e ON o.lead_employee_id = e.employee_id
            WHERE o.order_id = :oid
              AND o.order_status != 'Completed'
        ");
        $stmt->execute(['oid' => (int)$searchQuery]);
        $ordersList = $stmt->fetchAll();
    } else {
        $cleanPhone = (string)preg_replace('/[^0-9]/', '', $searchQuery);
        if (strlen($cleanPhone) >= 7) {
            $stmtPhone = $pdo->prepare("
                SELECT
                    o.order_id,
                    o.order_date,
                    o.deadline,
                    o.order_status,
                    o.payment_status,
                    o.estimated_hours,
                    o.total_cost,
                    d.brand,
                    d.model,
                    s.service_name AS initial_service,
                    CONCAT(e.first_name, ' ', e.last_name) AS engineer_name
                FROM Orders o
                JOIN Clients c ON o.client_id = c.client_id
                JOIN Devices d ON o.device_id = d.device_id
                LEFT JOIN Services s ON o.initial_service_id = s.service_id
                LEFT JOIN Employees e ON o.lead_employee_id = e.employee_id
                WHERE REPLACE(REPLACE(REPLACE(REPLACE(c.phone_number, ' ', ''), '-', ''), '(', ''), ')', '') LIKE :phone
                  AND o.order_status != 'Completed'
                ORDER BY o.order_date DESC, o.order_id ASC
                LIMIT 10
            ");
            $stmtPhone->execute(['phone' => '%' . $cleanPhone]);
            $ordersList = $stmtPhone->fetchAll();
        }
    }

    if (empty($ordersList)) {
        $errorMsg = 'No active repair orders found for "' . htmlspecialchars($searchQuery) . '". Completed orders are archived and no longer shown here.';
    }
}

// Підготовлений запит для отримання переліку призначених робіт у межах замовлення
$appStmt = $pdo->prepare("
    SELECT
        s.service_name,
        a.result_status
    FROM Applied_Services a
    JOIN Services s ON a.service_id = s.service_id
    WHERE a.order_id = :oid
      AND a.result_status != 'Failed_Needs_Another_Service'
    ORDER BY a.start_date ASC
");

// Етапи виконання замовлення для візуальної шкали прогресу
$stages = [
    'Accepted'    => 'Accepted',
    'Diagnostics' => 'Diagnostics',
    'In_Progress' => 'In Progress',
    'Ready'       => 'Ready',
];
$stageKeys = array_keys($stages);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CyberFix - Check Order Status</title>
    <link rel="stylesheet" href="assets/css/style.css?v=5">
    <link rel="icon" type="image/png" href="assets/img/logo.png">
</head>
<body>
    <div class="site-header">
        <header>
            <a href="index.php" class="logo">
                <img src="assets/img/logo.png" alt="CyberFix Logo">
                CyberFix
            </a>
            <nav>
                <a href="index.php">Services &amp; Prices</a>
                <a href="status.php" class="active">Check Status</a>
            </nav>
            <a href="tel:+380971234567" class="header-phone">
                <svg width="18" height="18" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path d="M6.62 10.79a15.053 15.053 0 006.59 6.59l2.2-2.2c.27-.27.67-.36 1.02-.24 1.12.37 2.33.57 3.57.57.55 0 1 .45 1 1V20c0 .55-.45 1-1 1-9.39 0-17-7.61-17-17 0-.55.45-1 1-1h3.5c.55 0 1 .45 1 1 0 1.25.2 2.45.57 3.57.11.35.03.74-.25 1.02l-2.2 2.2z"/>
                </svg>
                <span>+380 97 123 4567</span>
            </a>
        </header>
    </div>

    <div class="container min-page-height">
        <div class="track-box">
            <h2 class="track-title">Track Your Repair Status</h2>
            <p class="track-subtitle">Enter your Order ID or Phone Number to check live status of your active repairs.</p>

            <form action="status.php" method="GET" class="track-form">
                <input type="text" name="q" placeholder="Enter Order ID or Phone Number..." value="<?= htmlspecialchars($searchQuery) ?>" required>
                <button type="submit" class="btn-primary">Search</button>
            </form>
        </div>

        <?php if ($errorMsg !== ''): ?>
            <div class="track-error-box">
                <?= $errorMsg ?>
            </div>
        <?php endif; ?>

        <?php foreach ($ordersList as $ord): ?>
            <?php
            $appStmt->execute(['oid' => (int)$ord['order_id']]);
            $appliedServices = $appStmt->fetchAll();
            $currentStageIdx = array_search($ord['order_status'], $stageKeys, true);
            $isOverdue = (!empty($ord['deadline']) && strtotime($ord['deadline']) < time() && $ord['order_status'] !== 'Ready');
            ?>
            <div class="track-result-box">
                <div class="track-result-header">
                    <h3>Order #<?= (int)$ord['order_id'] ?></h3>
                    <span class="status-badge status-<?= htmlspecialchars($ord['order_status']) ?>">
                        <?= htmlspecialchars(str_replace('_', ' ', $ord['order_status'])) ?>
                    </span>
                </div>

                <div class="status-timeline">
                    <?php $stepNum = 1; ?>
                    <?php foreach ($stages as $stKey => $stLabel): ?>
                        <?php
                        $idx = array_search($stKey, $stageKeys, true);
                        $stepClass = '';
                        if ($currentStageIdx !== false) {
                            if ($idx < $currentStageIdx) {
                                $stepClass = 'completed';
                            } elseif ($idx === $currentStageIdx) {
                                $stepClass = 'active';
                            }
                        }
                        ?>
                        <div class="timeline-step <?= $stepClass ?>">
                            <div class="timeline-icon"><?= $stepNum++ ?></div>
                            <span class="timeline-title"><?= htmlspecialchars($stLabel) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="info-grid">
                    <div class="info-item">
                        <span class="info-label">Device</span>
                        <span class="info-value"><?= htmlspecialchars($ord['brand'] . ' ' . $ord['model']) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Lead Engineer</span>
                        <span class="info-value"><?= htmlspecialchars($ord['engineer_name'] ?? 'Assigned Soon') ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Accepted Date</span>
                        <span class="info-value"><?= date('d M Y, H:i', strtotime($ord['order_date'])) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Estimated Deadline</span>
                        <?php if (!empty($ord['deadline'])): ?>
                            <span class="info-value <?= $isOverdue ? 'deadline-delayed' : 'deadline-ok' ?>">
                                <?= date('d M Y, H:i', strtotime($ord['deadline'])) ?>
                                <?= $ord['order_status'] === 'Ready' ? '(Ready for Pickup)' : ($isOverdue ? '(Updated schedule)' : '') ?>
                            </span>
                        <?php else: ?>
                            <span class="info-value">To be confirmed</span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="track-services-box">
                    <div class="track-services-title">Work &amp; Services Scope</div>
                    <?php if (count($appliedServices) > 0): ?>
                        <?php foreach ($appliedServices as $srv): ?>
                            <div class="track-service-row">
                                <span>• <?= htmlspecialchars($srv['service_name']) ?></span>
                                <span class="track-service-status"><?= htmlspecialchars(str_replace('_', ' ', $srv['result_status'])) ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="track-service-row">
                            <span>• <?= htmlspecialchars($ord['initial_service'] ?? 'General Hardware Diagnostics') ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <hr class="track-divider">

                <div class="track-result-footer">
                    <span class="track-meta-text">
                        Est. work time: <?= htmlspecialchars((string)$ord['estimated_hours']) ?> hrs • Payment: <strong><?= htmlspecialchars($ord['payment_status'] ?? 'Unpaid') ?></strong>
                    </span>
                    <span class="track-total-price">$<?= number_format((float)$ord['total_cost'], 2) ?></span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <footer>
        <div class="container">
            <div class="footer-top">
                <div class="footer-logo-block">
                    <a href="index.php" class="footer-logo">
                        <img src="assets/img/logo_wh.png" alt="CyberFix Logo White">
                        <span>CyberFix</span>
                    </a>
                    <div class="social-links">
                        <a href="https://t.me" target="_blank" class="social-icon" title="Telegram">
                            <svg viewBox="0 0 24 24"><path d="M9.78 18.65l.28-4.2 7.63-6.88c.34-.31-.07-.46-.52-.18L7.7 13.43l-4.07-1.28c-.88-.28-.89-.88.19-1.3L19.74 4.6c.73-.27 1.38.17 1.14 1.29l-2.7 12.72c-.19.92-.75 1.14-1.5.71l-4.55-3.35-2.2 2.12c-.25.24-.46.46-.95.46z"/></svg>
                        </a>
                        <a href="https://instagram.com" target="_blank" class="social-icon" title="Instagram">
                            <svg viewBox="0 0 24 24"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/></svg>
                        </a>
                    </div>
                </div>
                <div class="footer-desc">
                    CyberFix is a premium computer maintenance service center. We provide professional diagnostics, regular care, and high-end hardware repair.
                </div>
            </div>

            <div class="footer-grid">
                <div class="footer-col">
                    <h4>Quick Links</h4>
                    <a href="index.php">Services &amp; Prices</a>
                    <a href="status.php">Check Status</a>
                </div>
                <div class="footer-col">
                    <h4>Our Services</h4>
                    <a href="index.php#services-list">PC Cleaning &amp; Dust Protection</a>
                    <a href="index.php#services-list">Thermal Paste &amp; Liquid Metal Service</a>
                    <a href="index.php#services-list">Hardware Diagnostics &amp; Tuning</a>
                    <a href="index.php#services-list">Corporate Office Maintenance</a>
                </div>
                <div class="footer-col">
                    <h4>Contact Center</h4>
                    <p>+380 97 123 4567</p>
                    <p>support@cyberfix.com</p>
                    <p>12 Main Street, Lviv, Ukraine</p>
                    <p class="footer-hours-title">Working Hours</p>
                    <p>Mon-Fri 09:00 - 20:00</p>
                    <p>Sat 10:00 - 18:00</p>
                </div>
            </div>

            <div class="footer-bottom">
                <div>&copy; 2026 CyberFix. All rights reserved.</div>
                <div class="footer-legal-links">
                    <a href="#">Terms of Service</a>
                    <a href="#">Privacy Policy</a>
                    <a href="#">Warranty Policy</a>
                </div>
            </div>
        </div>
    </footer>
</body>
</html>
