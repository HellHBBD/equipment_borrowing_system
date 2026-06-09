<?php
declare(strict_types=1);

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function formatDate(?string $date): string
{
    if ($date === null || $date === '') {
        return '尚未歸還';
    }

    return $date;
}

function statusLabel(?string $status): string
{
    return $status ?? '';
}
