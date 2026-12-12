<?php

declare(strict_types=1);

/**
 * Сторінка керування персоналом та обліковими записами адміністративної панелі (CRUD).
 * Доступна виключно користувачам із роллю Superadmin.
 */

require_once '../includes/auth.php';
require_once '../includes/helpers.php';
require_once '../config/db.php';

checkAccess(['Superadmin']);

/**
 * Перевіряє пароль на відповідність політиці безпеки (мін. 8 символів, регістр, цифра, спецсимвол).
 *
 * @param string $password Пароль для перевірки.
 * @return bool
 */
function isStrongPassword(string $password): bool
{
    if (strlen($password) < 8) {
        return false;
    }
    if (!preg_match('/[A-Z]/', $password)) {
        return false;
    }
    if (!preg_match('/[a-z]/', $password)) {
        return false;
    }
    if (!preg_match('/[0-9]/', $password)) {
        return false;
    }
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        return false;
    }

    return true;
}

/**
 * Повертає опис бонусної схеми оплати праці відповідно до категорії працівника.
 *
 * @param string $staffType Категорія персоналу (Engineer, Operator тощо).
 * @return string
 */
function getBonusLabel(string $staffType): string
{
    if ($staffType === 'Engineer') {
        return '+ 20% closed orders';
    }
    if ($staffType === 'Operator') {
        return '+ 3% dept revenue';
    }

    return 'Fixed monthly salary';
}

// Видалення працівника
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_employee'])) {
    $empId = (int)($_POST['employee_id'] ?? 0);

    if ($empId > 0) {
        try {
            $stmt = $pdo->prepare('DELETE FROM Employees WHERE employee_id = :id');
            $stmt->execute(['id' => $empId]);
            setFlash('success', 'Employee deleted successfully!');
        } catch (PDOException $e) {
            setFlash('error', 'Cannot delete employee: linked to existing orders or device issues!');
        }
    }

    header('Location: employees.php');
    exit;
}

// Додавання нового працівника та (опціонально) облікового запису входу
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_employee'])) {
    $firstName  = trim((string)($_POST['first_name'] ?? ''));
    $lastName   = trim((string)($_POST['last_name'] ?? ''));
    $middleName = trim((string)($_POST['middle_name'] ?? ''));
    $staffType  = (string)($_POST['staff_type'] ?? 'Engineer');
    $position   = trim((string)($_POST['position'] ?? ''));
    $salary     = max(0, (float)($_POST['salary'] ?? 0));
    $phone      = trim((string)($_POST['phone_number'] ?? ''));
    $workStatus = (string)($_POST['work_status'] ?? 'Active');
    $birthDate  = (string)($_POST['birth_date'] ?? '');
    $hireDate   = (string)($_POST['hire_date'] ?? '');

    $username   = trim((string)($_POST['username'] ?? ''));
    $password   = trim((string)($_POST['password'] ?? ''));
    $systemRole = (string)($_POST['system_role'] ?? 'Operator');

    if ($username !== '' && $password !== '' && !isStrongPassword($password)) {
        setFlash('error', 'Password is too weak! Use at least 8 characters, uppercase & lowercase letters, a number, and a special symbol.');
        header('Location: employees.php');
        exit;
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('
            INSERT INTO Employees (
                first_name, last_name, middle_name, staff_type, position,
                salary, phone_number, work_status, birth_date, hire_date
            )
            VALUES (:fn, :ln, :mn, :st, :pos, :sal, :ph, :ws, :bd, :hd)
        ');
        $stmt->execute([
            'fn'  => $firstName,
            'ln'  => $lastName,
            'mn'  => $middleName,
            'st'  => $staffType,
            'pos' => $position,
            'sal' => $salary,
            'ph'  => $phone,
            'ws'  => $workStatus,
            'bd'  => $birthDate,
            'hd'  => $hireDate,
        ]);
        $newEmpId = (int)$pdo->lastInsertId();

        if ($username !== '' && $password !== '') {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            $admStmt = $pdo->prepare('
                INSERT INTO Admins (employee_id, username, password, role, created_at)
                VALUES (:eid, :user, :pass, :role, NOW())
            ');
            $admStmt->execute([
                'eid'  => $newEmpId,
                'user' => $username,
                'pass' => $hashedPassword,
                'role' => $systemRole,
            ]);
        }

        $pdo->commit();
        setFlash('success', "Employee '{$firstName} {$lastName}' added successfully!");
    } catch (PDOException $e) {
        $pdo->rollBack();
        setFlash('error', 'Error adding employee: login username might already exist.');
    }

    header('Location: employees.php');
    exit;
}

// Оновлення профілю працівника та налаштувань системного доступу
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_employee'])) {
    $empId      = (int)($_POST['employee_id'] ?? 0);
    $firstName  = trim((string)($_POST['first_name'] ?? ''));
    $lastName   = trim((string)($_POST['last_name'] ?? ''));
    $middleName = trim((string)($_POST['middle_name'] ?? ''));
    $staffType  = (string)($_POST['staff_type'] ?? 'Engineer');
    $position   = trim((string)($_POST['position'] ?? ''));
    $salary     = max(0, (float)($_POST['salary'] ?? 0));
    $phone      = trim((string)($_POST['phone_number'] ?? ''));
    $workStatus = (string)($_POST['work_status'] ?? 'Active');

    $username      = trim((string)($_POST['username'] ?? ''));
    $newPassword   = trim((string)($_POST['password'] ?? ''));
    $systemRole    = (string)($_POST['system_role'] ?? 'Operator');
    $removeAccount = isset($_POST['remove_account']);

    if (!$removeAccount && $username !== '' && $newPassword !== '' && !isStrongPassword($newPassword)) {
        setFlash('error', 'New password is too weak! Use at least 8 characters, uppercase & lowercase letters, a number, and a special symbol.');
        header('Location: employees.php?edit_id=' . $empId);
        exit;
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('
            UPDATE Employees
            SET first_name = :fn, last_name = :ln, middle_name = :mn,
                staff_type = :st, position = :pos, salary = :sal, phone_number = :ph, work_status = :ws
            WHERE employee_id = :id
        ');
        $stmt->execute([
            'fn'  => $firstName,
            'ln'  => $lastName,
            'mn'  => $middleName,
            'st'  => $staffType,
            'pos' => $position,
            'sal' => $salary,
            'ph'  => $phone,
            'ws'  => $workStatus,
            'id'  => $empId,
        ]);

        $checkAdm = $pdo->prepare('SELECT admin_id FROM Admins WHERE employee_id = :eid');
        $checkAdm->execute(['eid' => $empId]);
        $existingAdm = $checkAdm->fetch();

        if ($removeAccount && $existingAdm) {
            $delAdm = $pdo->prepare('DELETE FROM Admins WHERE employee_id = :eid');
            $delAdm->execute(['eid' => $empId]);
        } elseif ($username !== '') {
            if ($existingAdm) {
                if ($newPassword !== '') {
                    $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                    $updAdm = $pdo->prepare('
                        UPDATE Admins
                        SET username = :user, password = :pass, role = :role
                        WHERE employee_id = :eid
                    ');
                    $updAdm->execute([
                        'user' => $username,
                        'pass' => $hashedPassword,
                        'role' => $systemRole,
                        'eid'  => $empId,
                    ]);
                } else {
                    $updAdm = $pdo->prepare('
                        UPDATE Admins
                        SET username = :user, role = :role
                        WHERE employee_id = :eid
                    ');
                    $updAdm->execute([
                        'user' => $username,
                        'role' => $systemRole,
                        'eid'  => $empId,
                    ]);
                }
            } elseif ($newPassword !== '') {
                $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                $insAdm = $pdo->prepare('
                    INSERT INTO Admins (employee_id, username, password, role, created_at)
                    VALUES (:eid, :user, :pass, :role, NOW())
                ');
                $insAdm->execute([
                    'eid'  => $empId,
                    'user' => $username,
                    'pass' => $hashedPassword,
                    'role' => $systemRole,
                ]);
            }
        }

        $pdo->commit();
        setFlash('success', "Employee #{$empId} updated successfully!");
    } catch (PDOException $e) {
        $pdo->rollBack();
        setFlash('error', 'Error updating employee: login username might already be taken.');
    }

    header('Location: employees.php');
    exit;
}

// Параметри пошуку та фільтрації
$searchQ      = trim((string)($_GET['q'] ?? ''));
$filterStaff  = trim((string)($_GET['staff_type'] ?? ''));
$filterStatus = trim((string)($_GET['work_status'] ?? ''));

$whereClauses = [];
$params       = [];

if ($searchQ !== '') {
    $likeTerm = '%' . $searchQ . '%';
    $whereClauses[] = "(
        CAST(e.employee_id AS CHAR) = :q_exact
        OR CONCAT(e.first_name, ' ', e.last_name) LIKE :q_name_fwd
        OR CONCAT(e.last_name, ' ', e.first_name) LIKE :q_name_rev
        OR e.position LIKE :q_pos
        OR e.phone_number LIKE :q_phone
        OR a.username LIKE :q_user
    )";
    $params['q_exact']    = ltrim($searchQ, '#');
    $params['q_name_fwd'] = $likeTerm;
    $params['q_name_rev'] = $likeTerm;
    $params['q_pos']      = $likeTerm;
    $params['q_phone']    = $likeTerm;
    $params['q_user']     = $likeTerm;
}

if (in_array($filterStaff, ['Engineer', 'Operator', 'Admin', 'Support', 'Accountant'], true)) {
    $whereClauses[]  = 'e.staff_type = :stype';
    $params['stype'] = $filterStaff;
}

if (in_array($filterStatus, ['Active', 'On_Leave', 'Sick_Leave'], true)) {
    $whereClauses[]    = 'e.work_status = :wstatus';
    $params['wstatus'] = $filterStatus;
}

$whereSql = count($whereClauses) > 0 ? 'WHERE ' . implode(' AND ', $whereClauses) : '';

// Посторінкова навігація (по 5 записів)
$perPage = 5;
$page    = max(1, (int)($_GET['page'] ?? 1));

$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM Employees e
    LEFT JOIN Admins a ON e.employee_id = a.employee_id
    {$whereSql}
");
$countStmt->execute($params);
$totalRows  = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$empStmt = $pdo->prepare("
    SELECT e.*, a.username, a.role AS system_role
    FROM Employees e
    LEFT JOIN Admins a ON e.employee_id = a.employee_id
    {$whereSql}
    ORDER BY e.employee_id ASC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $key => $val) {
    $empStmt->bindValue(':' . $key, $val);
}
$empStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$empStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$empStmt->execute();
$employees = $empStmt->fetchAll();

// Дані для модального вікна перегляду деталей
$viewEmp = null;
if (isset($_GET['view_id'])) {
    $viewId = (int)$_GET['view_id'];
    $stmt   = $pdo->prepare('
        SELECT e.*, a.username, a.role AS system_role, a.created_at AS account_created
        FROM Employees e
        LEFT JOIN Admins a ON e.employee_id = a.employee_id
        WHERE e.employee_id = :id
    ');
    $stmt->execute(['id' => $viewId]);
    $viewEmp = $stmt->fetch();
}

// Дані для модального вікна редагування
$editEmp = null;
if (isset($_GET['edit_id'])) {
    $editId = (int)$_GET['edit_id'];
    $stmt   = $pdo->prepare('
        SELECT e.*, a.username, a.role AS system_role
        FROM Employees e
        LEFT JOIN Admins a ON e.employee_id = a.employee_id
        WHERE e.employee_id = :id
    ');
    $stmt->execute(['id' => $editId]);
    $editEmp = $stmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CyberFix Admin - Staff</title>
    <link rel="stylesheet" href="../assets/css/style_admin.css?v=8">
    <link rel="icon" type="image/png" href="../assets/img/logo.png">
</head>
<body>
    <div class="container min-page-height">
        <?php include '../includes/admin_header.php'; ?>

        <h1 class="page-title">Staff Directory</h1>
        <p class="page-subtitle">Manage employees, base salaries, bonus structures, work statuses, and system login accounts</p>

        <?php renderFlash(); ?>

        <div class="admin-section-box">
            <h3>Filter Staff</h3>
            <form action="employees.php" method="GET" id="filterForm">
                <input type="hidden" name="q" id="filterHiddenQ" value="<?= htmlspecialchars($searchQ, ENT_QUOTES) ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="filterStaffType">Staff Category</label>
                        <select name="staff_type" id="filterStaffType">
                            <option value="">-- All Categories --</option>
                            <option value="Engineer" <?= $filterStaff === 'Engineer' ? 'selected' : '' ?>>Engineer</option>
                            <option value="Operator" <?= $filterStaff === 'Operator' ? 'selected' : '' ?>>Operator</option>
                            <option value="Accountant" <?= $filterStaff === 'Accountant' ? 'selected' : '' ?>>Accountant</option>
                            <option value="Admin" <?= $filterStaff === 'Admin' ? 'selected' : '' ?>>Admin</option>
                            <option value="Support" <?= $filterStaff === 'Support' ? 'selected' : '' ?>>Support</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="filterWorkStatus">Work Status</label>
                        <select name="work_status" id="filterWorkStatus">
                            <option value="">-- All Statuses --</option>
                            <option value="Active" <?= $filterStatus === 'Active' ? 'selected' : '' ?>>Active</option>
                            <option value="On_Leave" <?= $filterStatus === 'On_Leave' ? 'selected' : '' ?>>On Leave</option>
                            <option value="Sick_Leave" <?= $filterStatus === 'Sick_Leave' ? 'selected' : '' ?>>Sick Leave</option>
                        </select>
                    </div>
                </div>
                <div class="filter-actions-row">
                    <button type="submit" class="btn-primary">Apply Filters</button>
                    <a href="employees.php" class="btn-secondary">Reset All</a>
                </div>
            </form>

            <h3 class="mt-15">Instant Staff Search</h3>
            <div class="search-bar-row">
                <div class="form-group search-input-group">
                    <label for="liveSearchInput">Search by ID, Name, Position, Phone or Login</label>
                    <input
                        type="text"
                        id="liveSearchInput"
                        name="q"
                        data-endpoint="employees.php"
                        data-search-url="employees.php"
                        data-container="staffResultsContainer"
                        data-results-container="staffResultsContainer"
                        data-filters="staff_type:filterStaffType,work_status:filterWorkStatus"
                        value="<?= htmlspecialchars($searchQ, ENT_QUOTES) ?>"
                        placeholder="Start typing #ID, name, position or login..."
                        autocomplete="off"
                    >
                </div>
                <button type="button" id="clearSearchBtn" class="btn-secondary <?= $searchQ === '' ? 'hidden' : '' ?>">Clear Search</button>
            </div>

            <div id="staffResultsContainer">
                <h3 class="mt-20">All Employees (Found: <?= $totalRows ?>)</h3>
                <div class="table-responsive">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Full Name</th>
                                <th>Category</th>
                                <th>Position</th>
                                <th>Compensation Plan</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($employees) > 0): ?>
                                <?php foreach ($employees as $emp): ?>
                                    <tr>
                                        <td><strong>#<?= (int)$emp['employee_id'] ?></strong></td>
                                        <td><?= htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']) ?></td>
                                        <td><?= htmlspecialchars((string)$emp['staff_type']) ?></td>
                                        <td><?= htmlspecialchars((string)$emp['position']) ?></td>
                                        <td>
                                            <strong>$<?= number_format((float)($emp['salary'] ?? 0), 2) ?></strong><br>
                                            <small class="sub-text"><?= htmlspecialchars(getBonusLabel((string)$emp['staff_type'])) ?></small>
                                        </td>
                                        <td>
                                            <span class="status-badge <?= $emp['work_status'] === 'Active' ? 'status-Ready' : 'status-Accepted' ?>">
                                                <?= htmlspecialchars(str_replace('_', ' ', (string)$emp['work_status'])) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="table-actions">
                                                <a href="employees.php?view_id=<?= (int)$emp['employee_id'] ?>&page=<?= $page ?>&q=<?= urlencode($searchQ) ?>&staff_type=<?= urlencode($filterStaff) ?>&work_status=<?= urlencode($filterStatus) ?>" class="btn-secondary btn-sm">Details</a>
                                                <a href="employees.php?edit_id=<?= (int)$emp['employee_id'] ?>" class="btn-primary btn-sm">Edit</a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="table-empty-cell">No employees match your criteria.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php renderPagination($page, $totalPages, $_GET); ?>
            </div>
        </div>

        <div class="admin-section-box">
            <h3>Add New Employee</h3>
            <form action="employees.php" method="POST" id="addEmployeeForm">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="add_first_name">First Name</label>
                        <input type="text" id="add_first_name" name="first_name" required placeholder="e.g. Ivan">
                    </div>
                    <div class="form-group">
                        <label for="add_last_name">Last Name</label>
                        <input type="text" id="add_last_name" name="last_name" required placeholder="e.g. Bondar">
                    </div>
                    <div class="form-group">
                        <label for="add_middle_name">Middle Name</label>
                        <input type="text" id="add_middle_name" name="middle_name" placeholder="e.g. Petrovych">
                    </div>
                    <div class="form-group">
                        <label for="add_staff_type">Staff Category</label>
                        <select id="add_staff_type" name="staff_type" required>
                            <option value="Engineer">Engineer ($500 + 20%)</option>
                            <option value="Operator">Operator ($650 + 3% dept)</option>
                            <option value="Accountant">Accountant ($1000)</option>
                            <option value="Admin">Admin ($950)</option>
                            <option value="Support">Support ($450)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="add_position">Position</label>
                        <input type="text" id="add_position" name="position" required placeholder="e.g. Universal Service Engineer">
                    </div>
                    <div class="form-group">
                        <label for="add_salary">Base Salary ($)</label>
                        <input type="number" id="add_salary" step="0.01" min="0" name="salary" required placeholder="e.g. 500.00">
                    </div>
                    <div class="form-group">
                        <label for="add_phone">Phone Number</label>
                        <input type="text" id="add_phone" name="phone_number" required placeholder="e.g. +380971234567">
                    </div>
                    <div class="form-group">
                        <label for="add_work_status">Work Status</label>
                        <select id="add_work_status" name="work_status">
                            <option value="Active">Active</option>
                            <option value="On_Leave">On Leave</option>
                            <option value="Sick_Leave">Sick Leave</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="add_birth_date">Birth Date</label>
                        <input type="date" id="add_birth_date" name="birth_date" required>
                    </div>
                    <div class="form-group">
                        <label for="add_hire_date">Hire Date</label>
                        <input type="date" id="add_hire_date" name="hire_date" required>
                    </div>
                </div>

                <h4 class="mt-20 mb-10 text-primary">System Login Access (Optional — leave empty for Support staff)</h4>
                <div class="form-grid">
                    <div class="form-group">
                        <label for="add_username">Login Username</label>
                        <input type="text" name="username" id="add_username" placeholder="e.g. ivan.eng">
                    </div>
                    <div class="form-group">
                        <label for="add_password">Strong Password</label>
                        <input type="password" name="password" id="add_password" placeholder="Min 8 chars, A-Z, a-z, 0-9, !@#">
                        <small id="add_pass_hint" class="password-hint text-muted">
                            Must contain: 8+ chars, uppercase, lowercase, digit, special symbol.
                        </small>
                    </div>
                    <div class="form-group">
                        <label for="add_system_role">System Access Role</label>
                        <select id="add_system_role" name="system_role">
                            <option value="Engineer">Engineer</option>
                            <option value="Operator">Operator</option>
                            <option value="Accountant">Accountant</option>
                            <option value="Superadmin">Superadmin</option>
                        </select>
                    </div>
                </div>

                <button type="submit" name="add_employee" class="btn-primary mt-20">Add Employee</button>
            </form>
        </div>
    </div>

    <?php if ($viewEmp): ?>
        <div class="modal-overlay active">
            <div class="modal-content">
                <div class="modal-header">
                    <h3>Employee Details #<?= (int)$viewEmp['employee_id'] ?></h3>
                    <a href="employees.php?page=<?= $page ?>&q=<?= urlencode($searchQ) ?>&staff_type=<?= urlencode($filterStaff) ?>&work_status=<?= urlencode($filterStatus) ?>" class="close-btn">&times;</a>
                </div>
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Full Name</label>
                            <strong><?= htmlspecialchars(trim($viewEmp['last_name'] . ' ' . $viewEmp['first_name'] . ' ' . ($viewEmp['middle_name'] ?? ''))) ?></strong>
                        </div>
                        <div class="form-group">
                            <label>Staff Category &amp; Position</label>
                            <span><strong><?= htmlspecialchars((string)$viewEmp['staff_type']) ?></strong> — <?= htmlspecialchars((string)$viewEmp['position']) ?></span>
                        </div>
                        <div class="form-group">
                            <label>Compensation Plan</label>
                            <strong class="text-success">$<?= number_format((float)($viewEmp['salary'] ?? 0), 2) ?>/mo</strong>
                            <small class="sub-text"><?= htmlspecialchars(getBonusLabel((string)$viewEmp['staff_type'])) ?></small>
                        </div>
                        <div class="form-group">
                            <label>Work Status</label>
                            <div>
                                <span class="status-badge <?= $viewEmp['work_status'] === 'Active' ? 'status-Ready' : 'status-Accepted' ?>">
                                    <?= htmlspecialchars(str_replace('_', ' ', (string)$viewEmp['work_status'])) ?>
                                </span>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Phone Number</label>
                            <strong><?= htmlspecialchars((string)$viewEmp['phone_number']) ?></strong>
                        </div>
                        <div class="form-group">
                            <label>Birth Date</label>
                            <strong><?= htmlspecialchars((string)$viewEmp['birth_date']) ?></strong>
                        </div>
                        <div class="form-group">
                            <label>Hire Date</label>
                            <strong><?= htmlspecialchars((string)$viewEmp['hire_date']) ?></strong>
                        </div>
                        <div class="form-group">
                            <label>System Login &amp; Role</label>
                            <?php if (!empty($viewEmp['username'])): ?>
                                <span><code><?= htmlspecialchars((string)$viewEmp['username']) ?></code> (<?= htmlspecialchars((string)$viewEmp['system_role']) ?>)</span>
                            <?php else: ?>
                                <span class="sub-text">No system login</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="btn-group mt-20 modal-actions-between">
                        <span></span>
                        <div class="flex-gap-10">
                            <a href="employees.php?edit_id=<?= (int)$viewEmp['employee_id'] ?>" class="btn-primary">Edit Employee</a>
                            <a href="employees.php?page=<?= $page ?>&q=<?= urlencode($searchQ) ?>&staff_type=<?= urlencode($filterStaff) ?>&work_status=<?= urlencode($filterStatus) ?>" class="btn-secondary">Close</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($editEmp): ?>
        <div class="modal-overlay active">
            <div class="modal-content">
                <div class="modal-header">
                    <h3>Edit Employee #<?= (int)$editEmp['employee_id'] ?></h3>
                    <a href="employees.php" class="close-btn">&times;</a>
                </div>
                <form action="employees.php" method="POST" id="editEmployeeForm">
                    <input type="hidden" name="employee_id" value="<?= (int)$editEmp['employee_id'] ?>">
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="edit_first_name">First Name</label>
                            <input type="text" id="edit_first_name" name="first_name" value="<?= htmlspecialchars((string)$editEmp['first_name'], ENT_QUOTES) ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="edit_last_name">Last Name</label>
                            <input type="text" id="edit_last_name" name="last_name" value="<?= htmlspecialchars((string)$editEmp['last_name'], ENT_QUOTES) ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="edit_middle_name">Middle Name</label>
                            <input type="text" id="edit_middle_name" name="middle_name" value="<?= htmlspecialchars((string)($editEmp['middle_name'] ?? ''), ENT_QUOTES) ?>">
                        </div>
                        <div class="form-group">
                            <label for="edit_staff_type">Staff Category</label>
                            <select id="edit_staff_type" name="staff_type">
                                <option value="Engineer" <?= $editEmp['staff_type'] === 'Engineer' ? 'selected' : '' ?>>Engineer</option>
                                <option value="Operator" <?= $editEmp['staff_type'] === 'Operator' ? 'selected' : '' ?>>Operator</option>
                                <option value="Accountant" <?= $editEmp['staff_type'] === 'Accountant' ? 'selected' : '' ?>>Accountant</option>
                                <option value="Admin" <?= $editEmp['staff_type'] === 'Admin' ? 'selected' : '' ?>>Admin</option>
                                <option value="Support" <?= $editEmp['staff_type'] === 'Support' ? 'selected' : '' ?>>Support</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="edit_position">Position</label>
                            <input type="text" id="edit_position" name="position" value="<?= htmlspecialchars((string)$editEmp['position'], ENT_QUOTES) ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="edit_salary">Base Salary ($)</label>
                            <input type="number" id="edit_salary" step="0.01" min="0" name="salary" value="<?= htmlspecialchars((string)($editEmp['salary'] ?? '0.00'), ENT_QUOTES) ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="edit_phone">Phone Number</label>
                            <input type="text" id="edit_phone" name="phone_number" value="<?= htmlspecialchars((string)$editEmp['phone_number'], ENT_QUOTES) ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="edit_work_status">Work Status</label>
                            <select id="edit_work_status" name="work_status">
                                <option value="Active" <?= $editEmp['work_status'] === 'Active' ? 'selected' : '' ?>>Active</option>
                                <option value="On_Leave" <?= $editEmp['work_status'] === 'On_Leave' ? 'selected' : '' ?>>On Leave</option>
                                <option value="Sick_Leave" <?= $editEmp['work_status'] === 'Sick_Leave' ? 'selected' : '' ?>>Sick Leave</option>
                            </select>
                        </div>
                    </div>

                    <h4 class="mt-20 mb-10 text-primary">System Account Settings</h4>
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="edit_username">Login Username</label>
                            <input type="text" id="edit_username" name="username" value="<?= htmlspecialchars((string)($editEmp['username'] ?? ''), ENT_QUOTES) ?>" placeholder="Leave empty if no login">
                        </div>
                        <div class="form-group">
                            <label for="edit_password">New Strong Password</label>
                            <input type="password" name="password" id="edit_password" placeholder="<?= !empty($editEmp['username']) ? 'Keep current password' : 'Min 8 chars, A-Z, a-z, 0-9, !@#' ?>">
                            <small id="edit_pass_hint" class="password-hint text-muted">
                                8+ chars, uppercase, lowercase, digit, special symbol.
                            </small>
                        </div>
                        <div class="form-group form-group-full">
                            <label for="edit_system_role">System Access Role</label>
                            <select id="edit_system_role" name="system_role">
                                <option value="Engineer" <?= ($editEmp['system_role'] ?? '') === 'Engineer' ? 'selected' : '' ?>>Engineer</option>
                                <option value="Operator" <?= ($editEmp['system_role'] ?? '') === 'Operator' ? 'selected' : '' ?>>Operator</option>
                                <option value="Accountant" <?= ($editEmp['system_role'] ?? '') === 'Accountant' ? 'selected' : '' ?>>Accountant</option>
                                <option value="Superadmin" <?= ($editEmp['system_role'] ?? '') === 'Superadmin' ? 'selected' : '' ?>>Superadmin</option>
                            </select>
                        </div>
                    </div>

                    <?php if (!empty($editEmp['username'])): ?>
                        <div class="checkbox-group mt-15">
                            <input type="checkbox" name="remove_account" value="1" id="rem_acc">
                            <label for="rem_acc" class="text-danger">Revoke system login access for this employee</label>
                        </div>
                    <?php endif; ?>

                    <div class="btn-group mt-20 modal-actions-between">
                        <button type="submit" name="delete_employee" class="btn-danger js-confirm-btn" data-confirm="Are you sure you want to delete employee #<?= (int)$editEmp['employee_id'] ?>?">Delete Employee</button>
                        <div class="flex-gap-10">
                            <a href="employees.php" class="btn-secondary">Cancel</a>
                            <button type="submit" name="update_employee" class="btn-primary">Save Changes</button>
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

    <script src="../assets/js/admin.js?v=8"></script>
</body>
</html>
