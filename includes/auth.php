<?php

declare(strict_types=1);

/**
 * Модуль автентифікації та рольового розмежування доступу (RBAC) для адміністративної панелі.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Повертає читабельну назву ролі користувача для відображення в інтерфейсі.
 *
 * @param string $role Системний ідентифікатор ролі.
 * @return string
 */
function getRoleLabel(string $role): string
{
    return match (strtolower(trim($role))) {
        'superadmin' => 'Superadmin',
        'operator'   => 'Operator',
        'engineer'   => 'Engineer',
        'accountant' => 'Accountant',
        default      => ucfirst($role),
    };
}

/**
 * Перевіряє активну сесію користувача та наявність прав доступу до поточної сторінки.
 * У разі відсутності прав перенаправляє користувача на дозволений розділ.
 *
 * @param string[] $allowedRoles Перелік ролей, яким дозволено перегляд сторінки.
 * @return void
 */
function checkAccess(array $allowedRoles): void
{
    if (!isset($_SESSION['admin_id'])) {
        header('Location: ../login.php');
        exit;
    }

    $currentRole = strtolower(trim((string)($_SESSION['admin_role'] ?? '')));
    $normalizedAllowed = array_map('strtolower', $allowedRoles);

    if (!in_array($currentRole, $normalizedAllowed, true)) {
        $redirectTarget = ($currentRole === 'accountant') ? 'reports.php' : 'index.php?msg=no_access';
        header("Location: {$redirectTarget}");
        exit;
    }
}
