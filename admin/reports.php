<?php
require_once '../includes/auth.php';
require_once '../config/db.php';

checkAccess(['Superadmin', 'Accountant']);

// Визначаємо мінімальний місяць з даними (вересень 2026) та поточний місяць
$dbMinMonth   = $pdo->query("SELECT DATE_FORMAT(MIN(order_date), '%Y-%m') FROM Orders")->fetchColumn();
$minMonth     = $dbMinMonth ?: '2026-09';
$currentMonth = date('Y-m');

$monthParam = trim($_GET['month'] ?? $currentMonth);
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

if (!$isAllTime) {
    $dateFrom = $monthParam . '-01';
    $dateTo   = date('Y-m-t', strtotime($dateFrom));

    $closedWhere[] = "DATE(COALESCE(o.completion_date, o.order_date)) >= :date_from";
    $closedWhere[] = "DATE(COALESCE(o.completion_date, o.order_date)) <= :date_to";

    $openedWhere[] = "DATE(o.order_date) >= :date_from";
    $openedWhere[] = "DATE(o.order_date) <= :date_to";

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

// 1. Виручка по закритих у цьому періоді замовленнях (за completion_date)
$revStmt = $pdo->prepare("
    SELECT 
        COALESCE(SUM(o.total_cost), 0) AS completed_rev,
        COUNT(o.order_id) AS completed_cnt
    FROM Orders o
    $closedWhereSql
");
$revStmt->execute($periodParams);
$revRow = $revStmt->fetch();

$totalRevenue   = (float)$revRow['completed_rev'];
$completedCount = (int)$revRow['completed_cnt'];
$avgOrder       = $completedCount > 0 ? ($totalRevenue / $completedCount) : 0;

// Скільки замовлень було ВІДКРИТО (прийнято) в цьому періоді (за order_date)
$opStmt = $pdo->prepare("
    SELECT 
        COUNT(o.order_id) AS opened_cnt,
        COALESCE(SUM(CASE WHEN o.order_status != 'Completed' THEN o.total_cost ELSE 0 END), 0) AS active_rev,
        SUM(CASE WHEN o.order_status != 'Completed' THEN 1 ELSE 0 END) AS still_active_cnt
    FROM Orders o
    $openedWhereSql
");
$opStmt->execute($periodParams);
$opRow = $opStmt->fetch();

$openedCount      = (int)$opRow['opened_cnt'];
$pendingRevenue   = (float)$opRow['active_rev'];
$stillActiveCount = (int)$opRow['still_active_cnt'];

// 2. Зарплатний реєстр персоналу (унікальні імена параметрів для PDO без емуляції)
$engJoinCond = "e.employee_id = o.lead_employee_id";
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
    LEFT JOIN Orders o ON $engJoinCond
    GROUP BY e.employee_id
    ORDER BY FIELD(e.staff_type, 'Admin', 'Accountant', 'Operator', 'Engineer', 'Support'), e.employee_id ASC
");
$payrollLedgerStmt->execute($engParams);
$staffLedger = $payrollLedgerStmt->fetchAll();

$monthsCount = 1;
if ($isAllTime) {
    $mCnt = (int)$pdo->query("SELECT COUNT(DISTINCT DATE_FORMAT(COALESCE(completion_date, order_date), '%Y-%m')) FROM Orders")->fetchColumn();
    $monthsCount = max(1, $mCnt);
}

$activeOperatorsCount = 0;
foreach ($staffLedger as $st) {
    if ($st['staff_type'] === 'Operator' && $st['work_status'] === 'Active') {
        $activeOperatorsCount++;
    }
}
$operatorPoolRate = 0.03; // 3% від виручки на відділ операторів
$operatorRateEach = $activeOperatorsCount > 0 ? ($operatorPoolRate / $activeOperatorsCount) : 0.0;
$engineerCommRate = 0.20; 

$activePayroll = 0.0;
$engineersOnly = [];
foreach ($staffLedger as $st) {
    $isActive = ($st['work_status'] === 'Active');
    $bSal     = (float)$st['base_salary'] * $monthsCount;
    $comm     = 0.0;

    if ($isActive) {
        if ($st['staff_type'] === 'Engineer') {
            $comm = round((float)$st['earned_total'] * $engineerCommRate, 2);
        } elseif ($st['staff_type'] === 'Operator') {
            $comm = round($totalRevenue * $operatorRateEach, 2);
        }
        $activePayroll += ($bSal + $comm);
    } else {
        $activePayroll += round($bSal * 0.50, 2);
    }

    if ($st['staff_type'] === 'Engineer') {
        $engineersOnly[] = $st;
    }
}

$netBalance = $totalRevenue - $activePayroll;

// 2.1. Розрахунок рейтингу ефективності інженерів (за обраний період)
$ratingWhereSql = !$isAllTime
    ? "AND DATE(COALESCE(o.completion_date, o.order_date)) BETWEEN :rdf AND :rdt"
    : "";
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
        SUM(CASE WHEN a.result_status = 'Successful' THEN 1 ELSE 0 END) AS success_services,
        SUM(CASE WHEN a.result_status = 'Failed_Needs_Another_Service' THEN 1 ELSE 0 END) AS failed_services
    FROM Employees e
    LEFT JOIN Orders o ON e.employee_id = o.lead_employee_id AND o.order_status = 'Completed' $ratingWhereSql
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

        $onTimeScore  = ($onTimeRate / 100) * 50.0;
        $qualityScore = ($qualityRate / 100) * 35.0;
        $volumeScore  = min(15.0, $closedCnt * 1.5);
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
        'employee_id'   => (int)$rr['employee_id'],
        'full_name'     => $rr['full_name'],
        'position'      => $rr['position'],
        'work_status'   => $rr['work_status'],
        'closed_cnt'    => $closedCnt,
        'on_time_cnt'   => $onTimeCnt,
        'on_time_rate'  => $onTimeRate,
        'quality_rate'  => $qualityRate,
        'failed_srv'    => $failSrv,
        'revenue_sum'   => (float)$rr['revenue_sum'],
        'score'         => $finalScore,
        'tier_label'    => $tierLabel,
        'tier_class'    => $tierClass,
    ];
}

// Сортуємо за рейтингом від найвищого до найнижчого
usort($engineerRatings, function (array $a, array $b): int {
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
        'df1' => $dateFrom, 'dt1' => $dateTo,
        'df2' => $dateFrom, 'dt2' => $dateTo,
        'df3' => $dateFrom, 'dt3' => $dateTo,
        'df4' => $dateFrom, 'dt4' => $dateTo,
    ]);
    $flowRows = $flowStmt->fetchAll();

    foreach ($flowRows as $fr) {
        $flowLabels[] = date('d M', strtotime($fr['dt']));
        $flowOpened[] = (int)$fr['opened_cnt'];
        $flowClosed[] = (int)$fr['closed_cnt'];
    }
}

// 4. Графік №2: Дохід по категоріях техніки (по закритих замовленнях за період)
$catStmt = $pdo->prepare("
    SELECT 
        COALESCE(dt.device_kind, 'Other') AS device_kind,
        COUNT(o.order_id) AS orders_count,
        COALESCE(SUM(o.total_cost), 0) AS category_sum
    FROM Orders o
    JOIN Devices d ON o.device_id = d.device_id
    LEFT JOIN Device_Types dt ON d.type_id = dt.type_id
    $closedWhereSql
    GROUP BY dt.device_kind
    ORDER BY category_sum DESC
");
$catStmt->execute($periodParams);
$byCategory = $catStmt->fetchAll();

$catLabels = [];
$catSums   = [];
foreach ($byCategory as $cat) {
    $catLabels[] = $cat['device_kind'];
    $catSums[]   = (float)$cat['category_sum'];
}

// 5. Графік №3: Завантаженість інженерів (закриті за період + активні)
$engLabels    = [];
$engCompleted = [];
$engActive    = [];
foreach ($engineersOnly as $eng) {
    $engLabels[]    = $eng['full_name'];
    $engCompleted[] = (int)$eng['completed_orders'];
    $engActive[]    = (int)$eng['active_orders'];
}

// 6. ТОП виконаних послуг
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

// 7. Статистика виявлених несправностей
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

// 8. Закриті замовлення за обраний період (по completion_date)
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
    $closedWhereSql
    ORDER BY o.completion_date DESC, o.order_id DESC
    LIMIT 25
");

$compStmt->execute($periodParams);
$completedOrders = $compStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CyberFix Admin - Financial & Service Reports</title>
    <link rel="stylesheet" href="../assets/css/style_admin.css">
    <link rel="icon" type="image/png" href="../assets/img/logo.png">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <div class="container min-page-height">
        <?php include '../includes/admin_header.php'; ?>

        <h1 class="page-title">Financial & Service Reports</h1>
        <p class="page-subtitle">Monthly revenue summary, order flow dynamics, staff payroll ledger, and repair analytics</p>

        <!-- Перемикач місяців зі стрілочками -->
        <div class="admin-section-box" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
            <div style="display: flex; align-items: center; gap: 12px;">
                <?php if (!$isAllTime && $monthParam > $minMonth): ?>
                    <a href="reports.php?month=<?= urlencode($prevMonth) ?>" class="btn-secondary" title="Previous Month">&larr; Prev Month</a>
                <?php else: ?>
                    <span class="btn-secondary" style="opacity: 0.45; pointer-events: none;">&larr; Prev Month</span>
                <?php endif; ?>

                <div style="min-width: 170px; text-align: center; font-size: 18px; font-weight: 700; color: #705DFB;">
                    <?= htmlspecialchars($monthLabel) ?>
                </div>

                <?php if (!$isAllTime && $monthParam < $currentMonth): ?>
                    <a href="reports.php?month=<?= urlencode($nextMonth) ?>" class="btn-secondary" title="Next Month">Next Month &rarr;</a>
                <?php else: ?>
                    <span class="btn-secondary" style="opacity: 0.45; pointer-events: none;">Next Month &rarr;</span>
                <?php endif; ?>
            </div>

            <div style="display: flex; gap: 10px; align-items: center;">
                <?php if ($isAllTime || $monthParam !== $currentMonth): ?>
                    <a href="reports.php?month=<?= $currentMonth ?>" class="btn-primary">Current Month (<?= date('M Y') ?>)</a>
                <?php endif; ?>
                <?php if (!$isAllTime): ?>
                    <a href="reports.php?month=all" class="btn-secondary">All Time Summary</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- KPI Картки -->
        <div class="admin-stats" style="grid-template-columns: repeat(auto-fit, minmax(185px, 1fr));">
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
                <h3 style="color: <?= $netBalance >= 0 ? '#16a34a' : '#dc2626' ?>;">
                    $<?= number_format($netBalance, 2) ?>
                </h3>
                <p>Net Operating Balance</p>
            </div>
        </div>

        <!-- 3 Інтерактивні діаграми Chart.js -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; margin-bottom: 24px;">
            <div class="admin-section-box" style="margin-bottom: 0;">
                <h3>Orders Flow: Opened vs Closed</h3>
                <div style="height: 250px;">
                    <canvas id="ordersFlowChart"></canvas>
                </div>
            </div>

            <div class="admin-section-box" style="margin-bottom: 0;">
                <h3>Revenue by Device Category ($)</h3>
                <div style="height: 250px;">
                    <canvas id="categoryRevenueChart"></canvas>
                </div>
            </div>

            <div class="admin-section-box" style="margin-bottom: 0;">
                <h3>Engineer Workload (Orders)</h3>
                <div style="height: 250px;">
                    <canvas id="engineerWorkloadChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Зарплатний реєстр персоналу -->
        <div class="admin-section-box">
            <h3>Staff Payroll & Performance Ledger (<?= htmlspecialchars($monthLabel) ?>)</h3>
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
                            <th>Commission Earned ($)</th>
                            <th>Total Payout ($)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $totalBaseSum   = 0;
                        $totalCommSum   = 0;
                        $totalPayoutSum = 0;
                        ?>
                        <?php foreach ($staffLedger as $st): ?>
                            <?php
                            $isActive = ($st['work_status'] === 'Active');
                            $rawBase  = (float)$st['base_salary'] * $monthsCount;
                            $baseSal  = $isActive ? $rawBase : round($rawBase * 0.50, 2);
                            $isEng    = ($st['staff_type'] === 'Engineer');
                            $isOp     = ($st['staff_type'] === 'Operator');

                            $comm = 0.0;
                            if ($isActive && $isEng) {
                                $comm = round((float)$st['earned_total'] * $engineerCommRate, 2);
                            } elseif ($isActive && $isOp) {
                                $comm = round($totalRevenue * $operatorRateEach, 2);
                            }
                            $payout = $baseSal + $comm;

                            $totalBaseSum   += $baseSal;
                            $totalCommSum   += $comm;
                            $totalPayoutSum += $payout;
                            ?>
                            <tr>
                                <td><strong>#<?= $st['employee_id'] ?></strong></td>
                                <td><strong><?= htmlspecialchars($st['full_name']) ?></strong></td>
                                <td>
                                    <?= htmlspecialchars($st['staff_type']) ?><br>
                                    <small class="sub-text"><?= htmlspecialchars($st['position']) ?></small>
                                </td>
                                <td>
                                    <span class="status-badge <?= $isActive ? 'status-Ready' : 'status-Accepted' ?>">
                                        <?= htmlspecialchars(str_replace('_', ' ', $st['work_status'])) ?>
                                    </span>
                                </td>
                                <td>
                                    $<?= number_format($baseSal, 2) ?>
                                    <?php if (!$isActive): ?>
                                        <br><small class="sub-text">(50% leave pay)</small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($isEng): ?>
                                        20.0%
                                    <?php elseif ($isOp): ?>
                                        <?= number_format($operatorRateEach * 100, 1) ?>% (3% dept)
                                    <?php else: ?>
                                        Fixed Salary
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!$isActive): ?>
                                        <span class="sub-text">On Leave (No orders)</span>
                                    <?php elseif ($isEng): ?>
                                        <?= $st['completed_orders'] ?> closed orders ($<?= number_format($st['earned_total'], 2) ?>)
                                    <?php elseif ($isOp): ?>
                                        Monthly revenue ($<?= number_format($totalRevenue, 2) ?>)
                                    <?php else: ?>
                                        <span class="sub-text">Monthly Fixed Rate</span>
                                    <?php endif; ?>
                                </td>
                                <td style="color: <?= $comm > 0 ? '#16a34a' : '#837a9c' ?>;">
                                    <strong>+$<?= number_format($comm, 2) ?></strong>
                                </td>
                                <td><strong>$<?= number_format($payout, 2) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr style="background-color: #f4f2ff; font-weight: 700;">
                            <td colspan="4" style="text-align: right;">Total Payroll Summary (<?= htmlspecialchars($monthLabel) ?>):</td>
                            <td>$<?= number_format($totalBaseSum, 2) ?></td>
                            <td>-</td>
                            <td>-</td>
                            <td style="color: #16a34a;">+$<?= number_format($totalCommSum, 2) ?></td>
                            <td style="color: #705DFB; font-size: 15px;">$<?= number_format($totalPayoutSum, 2) ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- Рейтинг ефективності інженерів -->
        <div class="admin-section-box">
            <h3>Engineer Efficiency &amp; Performance Rating (<?= htmlspecialchars($monthLabel) ?>)</h3>
            <p class="sub-text" style="margin-bottom: 14px;">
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
                                        <span style="color: <?= $er['on_time_rate'] >= 80 ? '#16a34a' : '#dc2626' ?>; font-weight: 600;">
                                            <?= number_format($er['on_time_rate'], 1) ?>%
                                        </span>
                                        <small class="sub-text">(<?= $er['on_time_cnt'] ?>/<?= $er['closed_cnt'] ?>)</small>
                                    <?php else: ?>
                                        <span class="sub-text">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($er['closed_cnt'] > 0): ?>
                                        <span style="color: <?= $er['quality_rate'] >= 90 ? '#16a34a' : '#d97706' ?>; font-weight: 600;">
                                            <?= number_format($er['quality_rate'], 1) ?>%
                                        </span>
                                        <?php if ($er['failed_srv'] > 0): ?>
                                            <br><small style="color: #dc2626;"><?= $er['failed_srv'] ?> failed attempt(s)</small>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="sub-text">—</span>
                                    <?php endif; ?>
                                </td>
                                <td><strong>$<?= number_format($er['revenue_sum'], 2) ?></strong></td>
                                <td>
                                    <strong style="font-size: 15px; color: #705DFB;"><?= number_format($er['score'], 1) ?></strong>
                                    <small class="sub-text">/ 100</small>
                                </td>
                                <td>
                                    <span class="status-badge <?= $er['tier_class'] ?>">
                                        <?= htmlspecialchars($er['tier_label']) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Категорії техніки та часті несправності -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 20px; margin-bottom: 24px;">
            <div class="admin-section-box" style="margin-bottom: 0;">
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
                                    <td><strong><?= htmlspecialchars($cat['device_kind']) ?></strong></td>
                                    <td><?= $cat['orders_count'] ?></td>
                                    <td><strong>$<?= number_format($cat['category_sum'], 2) ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="admin-section-box" style="margin-bottom: 0;">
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
                                    <td><strong><?= htmlspecialchars($it['type_name']) ?></strong></td>
                                    <td><?= $it['issues_count'] ?></td>
                                    <td><?= $it['resolved_count'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ТОП послуг -->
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
                                <td><strong><?= htmlspecialchars($ts['service_name']) ?></strong></td>
                                <td><?= $ts['times_applied'] ?></td>
                                <td><?= $ts['success_count'] ?></td>
                                <td><strong>$<?= number_format($ts['total_generated'], 2) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- Закриті замовлення -->
        <div class="admin-section-box">
            <h3>Completed Orders (<?= htmlspecialchars($monthLabel) ?>)</h3>
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <th>ID</th>
                        <th>Segment</th>
                        <th>Device</th>
                        <th>Initial Service</th>
                        <th>Engineer</th>
                        <th>Opened / Closed</th>
                        <th>Total ($)</th>
                    </thead>
                    <tbody>
                        <?php if (count($completedOrders) > 0): ?>
                            <?php foreach ($completedOrders as $co): ?>
                                <tr>
                                    <td><strong>#<?= $co['order_id'] ?></strong></td>
                                    <td><?= htmlspecialchars($co['client_type']) ?></td>
                                    <td><?= htmlspecialchars($co['brand'] . ' ' . $co['model']) ?></td>
                                    <td><?= htmlspecialchars($co['service_name'] ?? 'Diagnostics') ?></td>
                                    <td><?= htmlspecialchars($co['engineer_name'] ?? '-') ?></td>
                                    <td>
                                        <small class="sub-text">In: <?= date('Y-m-d', strtotime($co['order_date'])) ?></small><br>
                                        <strong>Out: <?= $co['completion_date'] ? date('Y-m-d', strtotime($co['completion_date'])) : '-' ?></strong>
                                    </td>
                                    <td><strong>$<?= number_format($co['total_cost'], 2) ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" style="text-align: center; color: #837a9c;">No completed orders found for this period.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <footer class="admin-footer">
        <div class="container">
            <p>&copy; 2026 CyberFix Technical Service Management. All rights reserved.</p>
        </div>
    </footer>

    <script>
    new Chart(document.getElementById('ordersFlowChart'), {
        type: 'bar',
        data: {
            labels: <?= json_encode($flowLabels) ?>,
            datasets: [
                {
                    label: 'Opened (Accepted)',
                    data: <?= json_encode($flowOpened) ?>,
                    backgroundColor: '#9E90FF',
                    borderRadius: 4
                },
                {
                    label: 'Closed (Completed)',
                    data: <?= json_encode($flowClosed) ?>,
                    backgroundColor: '#4BC0C0',
                    borderRadius: 4
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom' } },
            scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
        }
    });

    new Chart(document.getElementById('categoryRevenueChart'), {
        type: 'bar',
        data: {
            labels: <?= json_encode($catLabels) ?>,
            datasets: [{
                label: 'Revenue ($)',
                data: <?= json_encode($catSums) ?>,
                backgroundColor: '#705DFB',
                borderRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true } }
        }
    });

    new Chart(document.getElementById('engineerWorkloadChart'), {
        type: 'bar',
        data: {
            labels: <?= json_encode($engLabels) ?>,
            datasets: [
                {
                    label: 'Completed',
                    data: <?= json_encode($engCompleted) ?>,
                    backgroundColor: '#4BC0C0',
                    borderRadius: 4
                },
                {
                    label: 'Active',
                    data: <?= json_encode($engActive) ?>,
                    backgroundColor: '#9E90FF',
                    borderRadius: 4
                }
            ]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            scales: { x: { beginAtZero: true, ticks: { stepSize: 1 } } }
        }
    });
    </script>
</body>
</html>
