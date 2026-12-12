<?php

declare(strict_types=1);

/**
 * Допоміжні функції інтерфейсу: сесійні flash-сповіщення та посторінкова навігація (пагінація).
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Зберігає одноразове flash-повідомлення в сесії для виводу після редіректу.
 *
 * @param string $type Тип повідомлення ('success' або 'error').
 * @param string $text Текст повідомлення.
 * @return void
 */
function setFlash(string $type, string $text): void
{
    $_SESSION['flash'] = [
        'type' => $type,
        'text' => $text,
    ];
}

/**
 * Виводить збережене flash-повідомлення та видаляє його із сесії.
 *
 * @return void
 */
function renderFlash(): void
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);

        $class = ($flash['type'] === 'error') ? 'alert-danger' : 'alert-success';
        echo '<div class="alert-message ' . $class . '">' . htmlspecialchars((string)$flash['text']) . '</div>';
    }
}

/**
 * Генерує блок посторінкової навігації зі збереженням активних GET-параметрів фільтрації.
 *
 * @param int $currentPage Поточний номер сторінки.
 * @param int $totalPages Загальна кількість сторінок.
 * @param array<string, mixed> $queryParams Поточні параметри запиту ($_GET).
 * @return void
 */
function renderPagination(int $currentPage, int $totalPages, array $queryParams = []): void
{
    if ($totalPages <= 1) {
        return;
    }

    unset($queryParams['page'], $queryParams['edit_id']);

    $buildUrl = static function (int $page) use ($queryParams): string {
        $params = array_merge($queryParams, ['page' => $page]);
        return '?' . http_build_query($params);
    };

    echo '<div class="pagination-wrapper">';
    echo '<span class="pagination-info">Page <strong>' . $currentPage . '</strong> of <strong>' . $totalPages . '</strong></span>';
    echo '<div class="pagination-links">';

    if ($currentPage > 1) {
        echo '<a href="' . htmlspecialchars($buildUrl($currentPage - 1)) . '" class="btn-secondary btn-sm">&laquo; Prev</a>';
    }

    for ($p = 1; $p <= $totalPages; $p++) {
        if ($p === $currentPage) {
            echo '<span class="btn-primary btn-sm pagination-current">' . $p . '</span>';
        } else {
            echo '<a href="' . htmlspecialchars($buildUrl($p)) . '" class="btn-secondary btn-sm">' . $p . '</a>';
        }
    }

    if ($currentPage < $totalPages) {
        echo '<a href="' . htmlspecialchars($buildUrl($currentPage + 1)) . '" class="btn-secondary btn-sm">Next &raquo;</a>';
    }

    echo '</div></div>';
}
