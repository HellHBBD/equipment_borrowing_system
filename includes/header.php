<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>設備借用與維護管理平台</title>
    <style>
        body {
            font-family: Arial, "Microsoft JhengHei", sans-serif;
            margin: 24px;
            line-height: 1.5;
        }
        nav a {
            margin-right: 12px;
        }
        table {
            border-collapse: collapse;
            width: 100%;
            margin-top: 16px;
        }
        th, td {
            border: 1px solid #ccc;
            padding: 8px;
            text-align: left;
        }
        th {
            background: #f3f3f3;
        }
        .error {
            color: #b00020;
        }
        .success {
            color: #0a7f28;
        }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/navbar.php'; ?>
<hr>
