<?php

declare(strict_types=1);

/**
 * Шаблон конфігурації підключення до бази даних MySQL через розширення PDO.
 * Скопіюйте цей файл як config/db.php та вкажіть актуальні облікові дані сервера БД.
 */

$host    = 'localhost';
$db      = 'cyberfix_db';
$user    = 'your_db_user';
$pass    = 'your_db_password';
$charset = 'utf8mb4';

$dsn = "mysql:host={$host};dbname={$db};charset={$charset}";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    die('Database connection failed.');
}
