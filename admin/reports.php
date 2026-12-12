<?php

declare(strict_types=1);

/**
 * Сторінка фінансової та сервісної аналітики сервісного центру CyberFix.
 * Доступна виключно ролям Superadmin та Accountant.
 *
 * Формує звіти за обраний календарний місяць або за весь період (All Time):
 * - ключові фінансові показники (виручка, відкриті/закриті замовлення, фонд оплати праці, чистий баланс);
 * - зарплатний реєстр персоналу (ставка + 20% інженерам + 3% пул відділу активним операторам, 50% окладу у відпустці);
 * - рейтинг ефективності інженерів (своєчасність, якість ремонту з першого разу, обсяг закритих замовлень);
 * - дані для інтерактивних діаграм Chart.js (через data-* атрибути для assets/js/reports.js);
 * - статистику за категоріями техніки, виявленими несправностями, ТОП-послугами та посторінковий список закритих замовлень.
 */

require_once '../includes/auth.php';
require_once '../includes/helpers.php';
require_once '../config/db.php';

checkAccess(['Superadmin', 'Accountant']);

// Константи фінансової моделі та формули рейтингу інженерів
const ENGINEER_COMMISSION_RATE = 0.20;
const OPERATOR_POOL_RATE       = 0.03;
const LEAVE_SALARY_FACTOR      = 0.50;
const RATING_WEIGHT_ONTIME     = 50.0;
const RATING_WEIGHT_QUALITY    = 35.0;
const RATING_WEIGHT_VOLUME     = 15.0;

// Визначаємо мінімальний доступний місяць із бази даних та поточний місяць
$dbMinMonth   = (string)$pdo->query("SELECT DATE_FORMAT(MIN(order_date), '%Y-%m') FROM Orders")->fetchColumn();
$minMonth     = $dbMinMonth !== '' ? $dbMinMonth : '2026-09';
$currentMonth = date('Y-m');

$monthParam = trim((string)($_GET['month'] ?? $currentMonth));
$isAllTime  = ($monthParam === 'all');

if (!$isAllTime) {
    if (!preg_match('/^\d{4}-\d{2}$/', $monthParam)) {
        $monthParam = $currentMonth;
    }
    if ($monthParam < $minMonth) {
        $monthParam = $minMonth;
    }
    if ($monthParam > $currentMonth) {
        $monthParam = $currentMonth;
    }
}

$closedWhere  = ["o.order_status = 'Completed'"];
$openedWhere  = [];
$periodParams = [];
$dateFrom     = '';
$dateTo       = '';

if (!$isAllTime) {
    $dateFrom = $monthParam . '-01';
    $dateTo   = date('Y-m-t', strtotime($dateFrom));

    $closedWhere[] = 'DATE(COALESCE(o.completion_date, o.order_date)) >= :date_from';
    $closedWhere[] = 'DATE(COALESCE(o.completion_date, o.order_date)) <= :date_to';

    $openedWhere[] = 'DATE(o.order_date) >= :date_from';
    $openedWhere[] = 'DATE(o.order_date) <= :date_to';

    $periodParams['date_from'] = $dateFrom;
    $periodParams['date_to']   = $dateTo;

    $prevMonth  = date('Y-m', strtotime($dateFrom . ' -1 month'));
    $nextMonth  = date('Y-m', strtotime($dateFrom . ' +1 month'));
    $monthLabel = date('F Y', strtotime($dateFrom));
} else {
    $prevMonth  = $currentMonth;
    $nextMonth  = $currentMonth;
    $monthLabel = 'All Time';
}

$closedWhereSql = 'WHERE ' . implode(' AND ', $closedWhere);
$openedWhereSql = count($openedWhere) > 0 ? ('WHERE ' . implode(' AND ', $openedWhere)) : '';

// 1. Виручка за закритими у періоді замовленнями (за фактичною датою завершення completion_date)
$revStmt = $pdo->prepare("
    SELECT
        COALESCE(SUM(o.total_cost), 0) AS completed_rev,
        COUNT(o.order_id) AS completed_cnt
    FROM Orders o
    {$closedWhereSql}
");
$revStmt->execute($periodParams);
$revRow = $revStmt->fetch();

$totalRevenue   = (float)($revRow['completed_rev'] ?? 0);
$completedCount = (int)($revRow['completed_cnt'] ?? 0);

// Кількість замовлень, прийнятих (відкритих) у цьому періоді (за order_date)
$opStmt = $pdo->prepare("
    SELECT
        COUNT(o.order_id) AS opened_cnt,
        COALESCE(SUM(CASE WHEN o.order_status != 'Completed' THEN o.total_cost ELSE 0 END), 0) AS active_rev,
        SUM(CASE WHEN o.order_status != 'Completed' THEN 1 ELSE 0 END) AS still_active_cnt
    FROM Orders o
    {$openedWhereSql}
");
$opStmt->execute($periodParams);
$opRow = $opStmt->fetch();

$openedCount      = (int)($opRow['opened_cnt'] ?? 0);
$pendingRevenue   = (float)($opRow['active_rev'] ?? 0);
$stillActiveCount = (int)($opRow['still_active_cnt'] ?? 0);

// 2. Зарплатний реєстр персоналу (унікальні імена параметрів PDO для роботи без емуляції)
$engJoinCond = 'e.employee_id = o.lead_employee_id';
$engParams   = [];
if (!$isAllTime) {
    $engJoinCond .= " AND (
        (o.order_status = 'Completed' AND DATE(COALESCE(o.completion_date, o.order_date)) BETWEEN :df1 AND :dt1)
        OR
        (o.order_status != 'Completed' AND DATE(o.order_date) BETWEEN :df2 AND :dt2)
    )";
    $engParams = [
        'df1' => $dateFrom,
        'dt1' => $dateTo,
        'df2' => $dateFrom,
        'dt2' => $dateTo,
    ];
}

$payrollLedgerStmt = $pdo->prepare("
    SELECT
        e.employee_id,
        CONCAT(e.first_name, ' ', e.last_name) AS full_name,
        e.staff_type,
        e.position,
        e.work_status,
        COALESCE(e.salary, 0) AS base_salary,
        COUNT(o.order_id) AS total_orders,
        SUM(CASE WHEN o.order_status != 'Completed' AND o.order_id IS NOT NULL THEN 1 ELSE 0 END) AS active_orders,
        SUM(CASE WHEN o.order_status = 'Completed' THEN 1 ELSE 0 END) AS completed_orders,
        COALESCE(SUM(CASE WHEN o.order_status = 'Completed' THEN o.total_cost ELSE 0 END), 0) AS earned_total
    FROM Employees e
    LEFT JOIN Orders o ON {$engJoinCond}
    GROUP BY e.employee_id
    ORDER BY FIELD(e.staff_type, 'Admin', 'Accountant', 'Operator', 'Engineer', 'Support'), e.employee_id ASC
");
$payrollLedgerStmt->execute($engParams);
$staffLedger = $payrollLedgerStmt->fetchAll();

// Для режиму All Time множимо місячний оклад на кількість унікальних місяців роботи сервісу
$monthsCount = 1;
if ($isAllTime) {
    $mCnt        = (int)$pdo->query("SELECT COUNT(DISTINCT DATE_FORMAT(COALESCE(completion_date, order_date), '%Y-%m')) FROM Orders")->fetchColumn();
    $monthsCount = max(1, $mCnt);
}

$activeOperatorsCount = 0;
foreach ($staffLedger as $st) {
    if ($st['staff_type'] === 'Operator' && $st['work_status'] === 'Active') {
        $activeOperatorsCount++;
    }
}
$operatorRateEach = $activeOperatorsCount > 0 ? (OPERATOR_POOL_RATE / $activeOperatorsCount) : 0.0;

$activePayroll = 0.0;
$engineersOnly = [];
$payrollRows   = [];
$totalBaseSum  = 0.0;
$totalCommSum  = 0.0;

foreach ($staffLedger as $st) {
    $isActive = ($st['work_status'] === 'Active');
    $rawBase  = (float)$st['base_salary'] * $monthsCount;
    $baseSal  = $isActive ? $rawBase : round($rawBase * LEAVE_SALARY_FACTOR, 2);
    $isEng    = ($st['staff_type'] === 'Engineer');
    $isOp     = ($st['staff_type'] === 'Operator');

    $comm = 0.0;
    if ($isActive && $isEng) {
        $comm = round((float)$st['earned_total'] * ENGINEER_COMMISSION_RATE, 2);
    } elseif ($isActive && $isOp) {
        $comm = round($totalRevenue * $operatorRateEach, 2);
    }

    $payout        = $baseSal + $comm;
    $activePayroll += $payout;
    $totalBaseSum  += $baseSal;
    $totalCommSum  += $comm;

    $payrollRows[] = [
        'employee_id'      => (int)$st['employee_id'],
        'full_name'        => (string)$st['full_name'],
        'staff_type'       => (string)$st['staff_type'],
        'position'         => (string)$st['position'],
        'work_status'      => (string)$st['work_status'],
        'is_active'        => $isActive,
        'is_eng'           => $isEng,
        'is_op'            => $isOp,
        'base_sal'         => $baseSal,
        'completed_orders' => (int)$st['completed_orders'],
        'earned_total'     => (float)$st['earned_total'],
        'comm'             => $comm,
        'payout'           => $payout,
    ];

    if ($isEng) {
        $engineersOnly[] = $st;
    }
}

$netBalance = $totalRevenue - $activePayroll;

// 2.1. Розрахунок рейтингу ефективності інженерів за обраний період (макс. 100 балів)
$ratingWhereSql = !$isAllTime
    ? 'AND DATE(COALESCE(o.completion_date, o.order_date)) BETWEEN :rdf AND :rdt'
    : '';
$ratingParams = !$isAllTime ? ['rdf' => $dateFrom, 'rdt' => $dateTo] : [];

$ratingStmt = $pdo->prepare("
    SELECT
        e.employee_id,
        CONCAT(e.first_name, ' ', e.last_name) AS full_name,
        e.position,
        e.work_status,
        COUNT(DISTINCT CASE WHEN o.order_status = 'Completed' THEN o.order_id END) AS closed_cnt,
        COUNT(DISTINCT CASE WHEN o.order_status = 'Completed' AND (o.deadline IS NULL OR COALESCE(o.completion_date, o.order_date) <= o.deadline) THEN o.order_id END) AS on_time_cnt,
        COALESCE(SUM(CASE WHEN o.order_status = 'Completed' THEN o.total_cost ELSE 0 END), 0) AS revenue_sum,
        COUNT(a.applied_service_id) AS total_services,
        SUM(CASE WHEN a.result_status = 'Failed_Needs_Another_Service' THEN 1 ELSE 0 END) AS failed_services
    FROM Employees e
    LEFT JOIN Orders o ON e.employee_id = o.lead_employee_id AND o.order_status = 'Completed' {$ratingWhereSql}
    LEFT JOIN Applied_Services a ON o.order_id = a.order_id
    WHERE e.staff_type = 'Engineer'
    GROUP BY e.employee_id
");
$ratingStmt->execute($ratingParams);
$rawRatings = $ratingStmt->fetchAll();

$engineerRatings = [];
foreach ($rawRatings as $rr) {
    $closedCnt = (int)$rr['closed_cnt'];
    $onTimeCnt = (int)$rr['on_time_cnt'];
    $totSrv    = (int)$rr['total_services'];
    $failSrv   = (int)$rr['failed_services'];

    if ($closedCnt > 0) {
        $onTimeRate  = round(($onTimeCnt / $closedCnt) * 100, 1);
        $qualityRate = $totSrv > 0 ? round((($totSrv - $failSrv) / $totSrv) * 100, 1) : 100.0;

        $onTimeScore  = ($onTimeRate / 100) * RATING_WEIGHT_ONTIME;
        $qualityScore = ($qualityRate / 100) * RATING_WEIGHT_QUALITY;
        $volumeScore  = min(RATING_WEIGHT_VOLUME, $closedCnt * 1.5);
        $finalScore   = round($onTimeScore + $qualityScore + $volumeScore, 1);
    } else {
        $onTimeRate  = 0.0;
        $qualityRate = 0.0;
        $finalScore  = 0.0;
    }

    if ($closedCnt === 0) {
        $tierLabel = 'No Closed Orders';
        $tierClass = 'status-Accepted';
    } elseif ($finalScore >= 90) {
        $tierLabel = 'Top Master';
        $tierClass = 'status-Ready';
    } elseif ($finalScore >= 75) {
        $tierLabel = 'Reliable';
        $tierClass = 'status-Diagnostics';
    } else {
        $tierLabel = 'Needs Review';
        $tierClass = 'status-In_Progress';
    }

    $engineerRatings[] = [
        'employee_id'  => (int)$rr['employee_id'],
        'full_name'    => (string)$rr['full_name'],
        'position'     => (string)$rr['position'],
        'closed_cnt'   => $closedCnt,
        'on_time_cnt'  => $onTimeCnt,
        'on_time_rate' => $onTimeRate,
        'quality_rate' => $qualityRate,
        'failed_srv'   => $failSrv,
        'revenue_sum'  => (float)$rr['revenue_sum'],
        'score'        => $finalScore,
        'tier_label'   => $tierLabel,
        'tier_class'   => $tierClass,
    ];
}

usort($engineerRatings, static function (array $a, array $b): int {
    if ($b['score'] !== $a['score']) {
        return $b['score'] <=> $a['score'];
    }
    return $b['revenue_sum'] <=> $a['revenue_sum'];
});

// 3. Графік №1: Динаміка потоку замовлень (Opened vs Closed)
$flowLabels = [];
$flowOpened = [];
$flowClosed = [];

if ($isAllTime) {
    $flowRows = $pdo->query("
        SELECT m.ym,
               COALESCE(op.opened_cnt, 0) AS opened_cnt,
               COALESCE(cl.closed_cnt, 0) AS closed_cnt
        FROM (
            SELECT DISTINCT DATE_FORMAT(order_date, '%Y-%m') AS ym FROM Orders
            UNION
            SELECT DISTINCT DATE_FORMAT(completion_date, '%Y-%m') AS ym FROM Orders WHERE completion_date IS NOT NULL
        ) m
        LEFT JOIN (
            SELECT DATE_FORMAT(order_date, '%Y-%m') AS ym, COUNT(*) AS opened_cnt
            FROM Orders GROUP BY ym
        ) op ON m.ym = op.ym
        LEFT JOIN (
            SELECT DATE_FORMAT(completion_date, '%Y-%m') AS ym, COUNT(*) AS closed_cnt
            FROM Orders WHERE order_status = 'Completed' AND completion_date IS NOT NULL GROUP BY ym
        ) cl ON m.ym = cl.ym
        ORDER BY m.ym ASC
    ")->fetchAll();

    foreach ($flowRows as $fr) {
        $flowLabels[] = date('M Y', strtotime($fr['ym'] . '-01'));
        $flowOpened[] = (int)$fr['opened_cnt'];
        $flowClosed[] = (int)$fr['closed_cnt'];
    }
} else {
    $flowStmt = $pdo->prepare("
        SELECT d.dt,
               COALESCE(op.opened_cnt, 0) AS opened_cnt,
               COALESCE(cl.closed_cnt, 0) AS closed_cnt
        FROM (
            SELECT DISTINCT DATE(order_date) AS dt FROM Orders WHERE DATE(order_date) BETWEEN :df1 AND :dt1
            UNION
            SELECT DISTINCT DATE(completion_date) AS dt FROM Orders WHERE order_status = 'Completed' AND DATE(completion_date) BETWEEN :df2 AND :dt2
        ) d
        LEFT JOIN (
            SELECT DATE(order_date) AS dt, COUNT(*) AS opened_cnt
            FROM Orders WHERE DATE(order_date) BETWEEN :df3 AND :dt3 GROUP BY dt
        ) op ON d.dt = op.dt
        LEFT JOIN (
            SELECT DATE(completion_date) AS dt, COUNT(*) AS closed_cnt
            FROM Orders WHERE order_status = 'Completed' AND DATE(completion_date) BETWEEN :df4 AND :dt4 GROUP BY dt
        ) cl ON d.dt = cl.dt
        ORDER BY d.dt ASC
    ");
    $flowStmt->execute([
        'df1' => $dateFrom,
        'dt1' => $dateTo,
        'df2' => $dateFrom,
        'dt2' => $dateTo,
        'df3' => $dateFrom,
        'dt3' => $dateTo,
        'df4' => $dateFrom,
        'dt4' => $dateTo,
    ]);
    $flowRows = $flowStmt->fetchAll();

    foreach ($flowRows as $fr) {
        $flowLabels[] = date('d M', strtotime($fr['dt']));
        $flowOpened[] = (int)$fr['opened_cnt'];
        $flowClosed[] = (int)$fr['closed_cnt'];
    }
}

// 4. Графік №2: Дохід за категоріями техніки (закриті замовлення за період)
$catStmt = $pdo->prepare("
    SELECT
        COALESCE(dt.device_kind, 'Other') AS device_kind,
        COUNT(o.order_id) AS orders_count,
        COALESCE(SUM(o.total_cost), 0) AS category_sum
    FROM Orders o
    JOIN Devices d ON o.device_id = d.device_id
    LEFT JOIN Device_Types dt ON d.type_id = dt.type_id
    {$closedWhereSql}
    GROUP BY dt.device_kind
    ORDER BY category_sum DESC
");
$catStmt->execute($periodParams);
$byCategory = $catStmt->fetchAll();

$catLabels = [];
$catSums   = [];
foreach ($byCategory as $cat) {
    $catLabels[] = (string)$cat['device_kind'];
    $catSums[]   = (float)$cat['category_sum'];
}

// 5. Графік №3: Завантаженість інженерів (закриті за період + поточні активні)
$engLabels    = [];
$engCompleted = [];
$engActive    = [];
foreach ($engineersOnly as $eng) {
    $engLabels[]    = (string)$eng['full_name'];
    $engCompleted[] = (int)$eng['completed_orders'];
    $engActive[]    = (int)$eng['active_orders'];
}

// 6. ТОП-10 виконаних послуг (загальна історична статистика)
$topServices = $pdo->query("
    SELECT
        s.service_name,
        COUNT(a.applied_service_id) AS times_applied,
        SUM(CASE WHEN a.result_status = 'Successful' THEN 1 ELSE 0 END) AS success_count,
        COALESCE(SUM(CASE WHEN a.result_status = 'Successful' THEN s.base_price ELSE 0 END), 0) AS total_generated
    FROM Services s
    LEFT JOIN Applied_Services a ON s.service_id = a.service_id
    GROUP BY s.service_id
    HAVING times_applied > 0
    ORDER BY times_applied DESC, total_generated DESC
    LIMIT 10
")->fetchAll();

// 7. Статистика виявлених та усунених несправностей
$byIssueType = $pdo->query("
    SELECT
        it.type_name,
        COUNT(di.issue_id) AS issues_count,
        SUM(CASE WHEN di.status = 'Resolved' THEN 1 ELSE 0 END) AS resolved_count
    FROM Issue_Types it
    LEFT JOIN Device_Issues di ON it.issue_type_id = di.issue_type_id
    GROUP BY it.issue_type_id
    ORDER BY issues_count DESC
")->fetchAll();

// 8. Закриті замовлення за обраний період із пагінацією (по 6 записів на сторінку)
$perPage = 6;
$page    = max(1, (int)($_GET['page'] ?? 1));

$compCountStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM Orders o
    JOIN Clients c ON o.client_id = c.client_id
    JOIN Devices d ON o.device_id = d.device_id
    {$closedWhereSql}
");
$compCountStmt->execute($periodParams);
$totalCompletedRows  = (int)$compCountStmt->fetchColumn();
$totalCompletedPages = max(1, (int)ceil($totalCompletedRows / $perPage));
if ($page > $totalCompletedPages) {
    $page = $totalCompletedPages;
}
$offset = ($page - 1) * $perPage;

$compStmt = $pdo->prepare("
    SELECT
        o.order_id,
        c.client_type,
        d.brand,
        d.model,
        s.service_name,
        CONCAT(e.first_name, ' ', e.last_name) AS engineer_name,
        o.total_cost,
        o.order_date,
        o.completion_date
    FROM Orders o
    JOIN Clients c ON o.client_id = c.client_id
    JOIN Devices d ON o.device_id = d.device_id
    LEFT JOIN Services s ON o.initial_service_id = s.service_id
    LEFT JOIN Employees e ON o.lead_employee_id = e.employee_id
    {$closedWhereSql}
    ORDER BY o.completion_date DESC, o.order_id DESC
    LIMIT :limit OFFSET :offset
");
foreach ($periodParams as $key => $val) {
    $compStmt->bindValue(':' . $key, $val);
}
$compStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$compStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$compStmt->execute();
$completedOrders = $compStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CyberFix Admin - Financial &amp; Service Reports</title>
    <link rel="stylesheet" href="../assets/css/style_admin.css?v=10">
    <link rel="icon" type="image/png" href="../assets/img/logo.png">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>

<div class="container min-page-height">
    <?php include '../includes/admin_header.php'; ?>

    <h1 class="page-title">Financial &amp; Service Reports</h1>
    <p class="page-subtitle">Monthly revenue summary, order flow dynamics, staff payroll ledger, and repair analytics</p>

    <!-- Панель навігації між місяцями та режимом All Time -->
    <div class="admin-section-box report-period-bar">
        <div class="period-nav-group">
            <?php if (!$isAllTime && $monthParam > $minMonth): ?>
                <a href="reports.php?month=<?= urlencode($prevMonth) ?>" class="btn-secondary" title="Previous Month">&larr; Prev Month</a>
            <?php else: ?>
                <span class="btn-secondary btn-disabled">&larr; Prev Month</span>
            <?php endif; ?>

            <div class="period-current-label">
                <?= htmlspecialchars($monthLabel) ?>
            </div>

            <?php if (!$isAllTime && $monthParam < $currentMonth): ?>
                <a href="reports.php?month=<?= urlencode($nextMonth) ?>" class="btn-secondary" title="Next Month">Next Month &rarr;</a>
            <?php else: ?>
                <span class="btn-secondary btn-disabled">Next Month &rarr;</span>
            <?php endif; ?>
        </div>

        <div class="period-actions-group">
            <?php if ($isAllTime || $monthParam !== $currentMonth): ?>
                <a href="reports.php?month=<?= urlencode($currentMonth) ?>" class="btn-primary">Current Month (<?= date('M Y') ?>)</a>
            <?php endif; ?>
            <?php if (!$isAllTime): ?>
                <a href="reports.php?month=all" class="btn-secondary">All Time Summary</a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Зведені фінансові KPI-картки -->
    <div class="admin-stats stats-grid-kpi">
        <div class="stat-card">
            <h3>$<?= number_format($totalRevenue, 2) ?></h3>
            <p>Completed Revenue</p>
        </div>
        <div class="stat-card">
            <h3><?= $openedCount ?> / <?= $completedCount ?></h3>
            <p>Opened / Closed Orders</p>
        </div>
        <div class="stat-card">
            <h3>$<?= number_format($pendingRevenue, 2) ?></h3>
            <p>Active Orders (<?= $stillActiveCount ?> open)</p>
        </div>
        <div class="stat-card">
            <h3>$<?= number_format($activePayroll, 2) ?></h3>
            <p>Staff Payroll Expenses</p>
        </div>
        <div class="stat-card">
            <h3 class="<?= $netBalance >= 0 ? 'text-success' : 'text-danger' ?>">
                $<?= number_format($netBalance, 2) ?>
            </h3>
            <p>Net Operating Balance</p>
        </div>
    </div>

    <!-- Три аналітичні діаграми Chart.js (дані передаються в assets/js/reports.js через data-* атрибути) -->
    <div class="charts-grid-3">
        <div class="admin-section-box mb-0">
            <h3>Orders Flow: Opened vs Closed</h3>
            <div class="chart-canvas-wrap">
                <canvas id="ordersFlowChart"
                        data-labels="<?= htmlspecialchars(json_encode($flowLabels), ENT_QUOTES) ?>"
                        data-opened="<?= htmlspecialchars(json_encode($flowOpened), ENT_QUOTES) ?>"
                        data-closed="<?= htmlspecialchars(json_encode($flowClosed), ENT_QUOTES) ?>"></canvas>
            </div>
        </div>

        <div class="admin-section-box mb-0">
            <h3>Revenue by Device Category ($)</h3>
            <div class="chart-canvas-wrap">
                <canvas id="categoryRevenueChart"
                        data-labels="<?= htmlspecialchars(json_encode($catLabels), ENT_QUOTES) ?>"
                        data-values="<?= htmlspecialchars(json_encode($catSums), ENT_QUOTES) ?>"></canvas>
            </div>
        </div>

        <div class="admin-section-box mb-0">
            <h3>Engineer Workload (Orders)</h3>
            <div class="chart-canvas-wrap">
                <canvas id="engineerWorkloadChart"
                        data-labels="<?= htmlspecialchars(json_encode($engLabels), ENT_QUOTES) ?>"
                        data-completed="<?= htmlspecialchars(json_encode($engCompleted), ENT_QUOTES) ?>"
                        data-active="<?= htmlspecialchars(json_encode($engActive), ENT_QUOTES) ?>"></canvas>
            </div>
        </div>
    </div>

    <!-- Зарплатний реєстр персоналу -->
    <div class="admin-section-box">
        <h3>Staff Payroll &amp; Performance Ledger (<?= htmlspecialchars($monthLabel) ?>)</h3>
        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Employee</th>
                        <th>Category / Position</th>
                        <th>Work Status</th>
                        <th>Base Salary ($)</th>
                        <th>Commission Rate</th>
                        <th>Calculation Base</th>
                        <th>Commission ($)</th>
                        <th>Total Payout ($)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payrollRows as $pr): ?>
                        <tr>
                            <td><strong>#<?= $pr['employee_id'] ?></strong></td>
                            <td><strong><?= htmlspecialchars($pr['full_name']) ?></strong></td>
                            <td>
                                <?= htmlspecialchars($pr['staff_type']) ?><br>
                                <small class="sub-text"><?= htmlspecialchars($pr['position']) ?></small>
                            </td>
                            <td>
                                <span class="status-badge <?= $pr['is_active'] ? 'status-Ready' : 'status-Accepted' ?>">
                                    <?= htmlspecialchars(str_replace('_', ' ', $pr['work_status'])) ?>
                                </span>
                            </td>
                            <td>
                                $<?= number_format($pr['base_sal'], 2) ?>
                                <?php if (!$pr['is_active']): ?>
                                    <br><small class="sub-text">(50% leave pay)</small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($pr['is_eng']): ?>
                                    20.0%
                                <?php elseif ($pr['is_op']): ?>
                                    <?= number_format($operatorRateEach * 100, 1) ?>% (3% dept)
                                <?php else: ?>
                                    Fixed Salary
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!$pr['is_active']): ?>
                                    <span class="sub-text">On Leave (No orders)</span>
                                <?php elseif ($pr['is_eng']): ?>
                                    <?= $pr['completed_orders'] ?> closed ($<?= number_format($pr['earned_total'], 2) ?>)
                                <?php elseif ($pr['is_op']): ?>
                                    Revenue ($<?= number_format($totalRevenue, 2) ?>)
                                <?php else: ?>
                                    <span class="sub-text">Monthly Fixed Rate</span>
                                <?php endif; ?>
                            </td>
                            <td class="<?= $pr['comm'] > 0 ? 'text-success' : 'sub-text' ?>">
                                <strong>+$<?= number_format($pr['comm'], 2) ?></strong>
                            </td>
                            <td><strong>$<?= number_format($pr['payout'], 2) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="table-summary-row">
                        <td colspan="4" class="text-right">Total Payroll Summary (<?= htmlspecialchars($monthLabel) ?>):</td>
                        <td>$<?= number_format($totalBaseSum, 2) ?></td>
                        <td>-</td>
                        <td>-</td>
                        <td class="text-success">+$<?= number_format($totalCommSum, 2) ?></td>
                        <td class="text-primary font-lg">$<?= number_format($activePayroll, 2) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <!-- Рейтинг ефективності інженерів -->
    <div class="admin-section-box">
        <h3>Engineer Efficiency &amp; Performance Rating (<?= htmlspecialchars($monthLabel) ?>)</h3>
        <p class="sub-text mb-15">
            Score formula (max 100 pts): <strong>50%</strong> On-Time Deadlines + <strong>35%</strong> First-Time Repair Quality + <strong>15%</strong> Closed Orders Volume.
        </p>
        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Rank</th>
                        <th>Engineer</th>
                        <th>Closed Orders</th>
                        <th>On-Time Rate</th>
                        <th>Repair Quality</th>
                        <th>Generated Revenue</th>
                        <th>Efficiency Score</th>
                        <th>Tier</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $rank = 1; ?>
                    <?php foreach ($engineerRatings as $er): ?>
                        <tr>
                            <td><strong>#<?= $rank++ ?></strong></td>
                            <td>
                                <strong><?= htmlspecialchars($er['full_name']) ?></strong><br>
                                <small class="sub-text"><?= htmlspecialchars($er['position']) ?></small>
                            </td>
                            <td><strong><?= $er['closed_cnt'] ?></strong></td>
                            <td>
                                <?php if ($er['closed_cnt'] > 0): ?>
                                    <span class="fw-600 <?= $er['on_time_rate'] >= 80 ? 'text-success' : 'text-danger' ?>">
                                        <?= number_format($er['on_time_rate'], 1) ?>%
                                    </span>
                                    <small class="sub-text">(<?= $er['on_time_cnt'] ?>/<?= $er['closed_cnt'] ?>)</small>
                                <?php else: ?>
                                    <span class="sub-text">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($er['closed_cnt'] > 0): ?>
                                    <span class="fw-600 <?= $er['quality_rate'] >= 90 ? 'text-success' : 'text-warning' ?>">
                                        <?= number_format($er['quality_rate'], 1) ?>%
                                    </span>
                                    <?php if ($er['failed_srv'] > 0): ?>
                                        <br><small class="text-danger"><?= $er['failed_srv'] ?> failed attempt(s)</small>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="sub-text">—</span>
                                <?php endif; ?>
                            </td>
                            <td><strong>$<?= number_format($er['revenue_sum'], 2) ?></strong></td>
                            <td>
                                <strong class="text-primary font-lg"><?= number_format($er['score'], 1) ?></strong>
                                <small class="sub-text">/ 100</small>
                            </td>
                            <td>
                                <span class="status-badge <?= htmlspecialchars($er['tier_class']) ?>">
                                    <?= htmlspecialchars($er['tier_label']) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Розріз доходів за категоріями техніки та статистика несправностей -->
    <div class="charts-grid-2">
        <div class="admin-section-box mb-0">
            <h3>Revenue by Device Category</h3>
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Device Category</th>
                            <th>Closed Orders</th>
                            <th>Completed Revenue ($)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($byCategory as $cat): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars((string)$cat['device_kind']) ?></strong></td>
                                <td><?= (int)$cat['orders_count'] ?></td>
                                <td><strong>$<?= number_format((float)$cat['category_sum'], 2) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="admin-section-box mb-0">
            <h3>Detected Issues Statistics</h3>
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Issue Category</th>
                            <th>Total Recorded</th>
                            <th>Resolved</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($byIssueType as $it): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars((string)$it['type_name']) ?></strong></td>
                                <td><?= (int)$it['issues_count'] ?></td>
                                <td><?= (int)$it['resolved_count'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ТОП-10 виконаних послуг -->
    <?php if (count($topServices) > 0): ?>
        <div class="admin-section-box">
            <h3>Top Applied Repair Services</h3>
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Service Name</th>
                            <th>Times Applied</th>
                            <th>Completed Successfully</th>
                            <th>Generated Revenue ($)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($topServices as $ts): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars((string)$ts['service_name']) ?></strong></td>
                                <td><?= (int)$ts['times_applied'] ?></td>
                                <td><?= (int)$ts['success_count'] ?></td>
                                <td><strong>$<?= number_format((float)$ts['total_generated'], 2) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Закриті замовлення за обраний період із пагінацією -->
    <div class="admin-section-box" id="completedOrdersResultsContainer">
        <h3>Completed Orders (<?= htmlspecialchars($monthLabel) ?> — Total: <?= $totalCompletedRows ?>)</h3>
        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Segment</th>
                        <th>Device</th>
                        <th>Initial Service</th>
                        <th>Engineer</th>
                        <th>Opened / Closed</th>
                        <th>Total ($)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($completedOrders) > 0): ?>
                        <?php foreach ($completedOrders as $co): ?>
                            <tr>
                                <td><strong>#<?= (int)$co['order_id'] ?></strong></td>
                                <td><?= htmlspecialchars((string)$co['client_type']) ?></td>
                                <td><?= htmlspecialchars($co['brand'] . ' ' . $co['model']) ?></td>
                                <td><?= htmlspecialchars((string)($co['service_name'] ?? 'Diagnostics')) ?></td>
                                <td><?= htmlspecialchars((string)($co['engineer_name'] ?? '-')) ?></td>
                                <td>
                                    <small class="sub-text">In: <?= date('Y-m-d', strtotime((string)$co['order_date'])) ?></small><br>
                                    <strong>Out: <?= !empty($co['completion_date']) ? date('Y-m-d', strtotime((string)$co['completion_date'])) : '-' ?></strong>
                                </td>
                                <td><strong>$<?= number_format((float)$co['total_cost'], 2) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="table-empty">No completed orders found for this period.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php renderPagination($page, $totalCompletedPages, $_GET); ?>
    </div>
</div>

<footer class="admin-footer">
    <div class="container">
        <p>&copy; 2026 CyberFix Technical Service Management. All rights reserved.</p>
    </div>
</footer>

<script src="../assets/js/admin.js?v=10"></script>
<script src="../assets/js/reports.js?v=10"></script>

</body>
</html>
