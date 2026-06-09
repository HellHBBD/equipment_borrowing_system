<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function isLoggedIn(): bool
{
    return isset($_SESSION['user_id'], $_SESSION['role']);
}

function requireLogin(): void
{
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit;
    }
}

function requireMember(): void
{
    requireLogin();

    if ($_SESSION['role'] !== 'member') {
        header('Location: index.php');
        exit;
    }
}

function requireManager(): void
{
    requireLogin();

    if ($_SESSION['role'] !== 'manager') {
        header('Location: index.php');
        exit;
    }
}
