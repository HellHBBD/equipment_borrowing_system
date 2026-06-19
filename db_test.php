<?php
declare(strict_types=1);

/*
 * db_test.php
 *
 * 用途：
 * 1. 測試 MySQL / MariaDB 是否可連線
 * 2. 測試 database 是否存在
 * 3. 測試最後版 schema 的資料表是否存在
 * 4. 測試欄位是否存在
 * 5. 測試主要 foreign key 是否存在
 * 6. 測試基本 JOIN 查詢是否能執行
 *
 * 特別處理：
 * Windows XAMPP 常會把 table name 存成小寫，例如 BorrowApplication 變成 borrowapplication。
 * 所以這份測試檔會用「大小寫不敏感」的方式檢查 table name，避免誤判 table missing。
 */

/* =========================
 * 需要時只改這裡
 * ========================= */
$dbHost = 'localhost';
$dbName = 'equipment_borrowing_system';
$dbUser = 'root';
$dbPass = '';       // XAMPP 預設 root 通常是空密碼；Linux 若有密碼請改這裡


/* =========================
 * 工具函式
 * ========================= */
function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function printResult(string $name, bool $ok, string $message = ''): void
{
    $status = $ok ? 'PASS' : 'FAIL';
    $color = $ok ? '#0a7f28' : '#b00020';

    echo '<tr>';
    echo '<td>' . h($name) . '</td>';
    echo '<td style="color:' . $color . '; font-weight:bold;">' . $status . '</td>';
    echo '<td>' . h($message) . '</td>';
    echo '</tr>';
}

function quoteIdentifier(string $identifier): string
{
    return '`' . str_replace('`', '``', $identifier) . '`';
}

function getRealTableName(array $tableMap, string $expectedTable): ?string
{
    $key = strtolower($expectedTable);
    return $tableMap[$key] ?? null;
}

function qt(array $tableMap, string $expectedTable): string
{
    $realTable = getRealTableName($tableMap, $expectedTable);

    if ($realTable === null) {
        // 若前面 table check 已經失敗，這裡先回傳原本名稱，讓 SQL 錯誤訊息能顯示出來。
        $realTable = $expectedTable;
    }

    return quoteIdentifier($realTable);
}


/* =========================
 * 最後版 schema 應有的 table / column / FK
 * ========================= */
$expectedTables = [
    'User',
    'Member',
    'Manager',
    'EquipmentCategory',
    'Equipment',
    'BorrowApplication',
    'BorrowRecord',
    'FaultReport',
    'MaintenanceRecord',
];

$expectedColumns = [
    'User' => [
        'User_ID',
        'Name',
        'Account',
        'Password',
    ],
    'Member' => [
        'Member_ID',
    ],
    'Manager' => [
        'Manager_ID',
        'Role',
    ],
    'EquipmentCategory' => [
        'EquipmentCategory_ID',
        'Category_Name',
    ],
    'Equipment' => [
        'Equipment_ID',
        'EquipmentCategory_ID',
        'Equipment_Name',
        'Specification',
        'Location',
        'Borrow_rule',
        'Available_Status',
    ],
    'BorrowApplication' => [
        'Application_ID',
        'Member_ID',
        'Equipment_ID',
        'Manager_ID',
        'Apply_Date',
        'Purpose',
        'Borrow_Date',
        'Due_Date',
        'Apply_Status',
    ],
    'BorrowRecord' => [
        'Borrow_ID',
        'Application_ID',
        'Actual_Return_Date',
        'Record_Status',
        'Return_Check_Result',
    ],
    'FaultReport' => [
        'Report_ID',
        'Member_ID',
        'Equipment_ID',
        'Borrow_ID',
        'Report_Date',
        'Description',
        'Fault_Status',
    ],
    'MaintenanceRecord' => [
        'Maintenance_ID',
        'Equipment_ID',
        'Manager_ID',
        'Report_ID',
        'Maintenance_Date',
        'Consumables',
        'Result',
    ],
];

$expectedForeignKeys = [
    ['Member', 'Member_ID', 'User', 'User_ID'],
    ['Manager', 'Manager_ID', 'User', 'User_ID'],
    ['Equipment', 'EquipmentCategory_ID', 'EquipmentCategory', 'EquipmentCategory_ID'],
    ['BorrowApplication', 'Member_ID', 'Member', 'Member_ID'],
    ['BorrowApplication', 'Equipment_ID', 'Equipment', 'Equipment_ID'],
    ['BorrowApplication', 'Manager_ID', 'Manager', 'Manager_ID'],
    ['BorrowRecord', 'Application_ID', 'BorrowApplication', 'Application_ID'],
    ['FaultReport', 'Member_ID', 'Member', 'Member_ID'],
    ['FaultReport', 'Equipment_ID', 'Equipment', 'Equipment_ID'],
    ['FaultReport', 'Borrow_ID', 'BorrowRecord', 'Borrow_ID'],
    ['MaintenanceRecord', 'Equipment_ID', 'Equipment', 'Equipment_ID'],
    ['MaintenanceRecord', 'Manager_ID', 'Manager', 'Manager_ID'],
    ['MaintenanceRecord', 'Report_ID', 'FaultReport', 'Report_ID'],
];


/* =========================
 * HTML header
 * ========================= */
echo '<!DOCTYPE html>';
echo '<html lang="zh-Hant">';
echo '<head>';
echo '<meta charset="UTF-8">';
echo '<title>Database Test</title>';
echo '<style>
        body {
            font-family: Arial, "Microsoft JhengHei", sans-serif;
            margin: 24px;
            line-height: 1.5;
            color: #222;
        }
        h1 { margin-bottom: 8px; }
        h2 { margin-top: 28px; }
        .note {
            background: #f7f7f7;
            border-left: 4px solid #888;
            padding: 10px 12px;
            margin: 12px 0 20px;
        }
        table {
            border-collapse: collapse;
            width: 100%;
            margin-top: 10px;
            margin-bottom: 18px;
        }
        th, td {
            border: 1px solid #ccc;
            padding: 8px;
            text-align: left;
            vertical-align: top;
        }
        th { background: #f3f3f3; }
        code {
            background: #f3f3f3;
            padding: 1px 4px;
            border-radius: 3px;
        }
      </style>';
echo '</head>';
echo '<body>';
echo '<h1>Database Connection & Schema Test</h1>';
echo '<div class="note">';
echo 'Database: <code>' . h($dbName) . '</code><br>';
echo 'Host: <code>' . h($dbHost) . ':' . '</code><br>';
echo '</div>';


try {
    /* =========================
     * 1. 連線測試
     * ========================= */
    $dsn = "mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4";

    $pdo = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    echo '<h2>1. Connection Test</h2>';
    echo '<table>';
    echo '<tr><th>Test</th><th>Status</th><th>Message</th></tr>';
    printResult('Connect to database', true, "Connected to {$dbName}");
    echo '</table>';


    /* =========================
     * 2. 取得目前 database 的所有資料表
     * ========================= */
    $stmt = $pdo->prepare("
        SELECT TABLE_NAME
        FROM INFORMATION_SCHEMA.TABLES
        WHERE TABLE_SCHEMA = :schema
        ORDER BY TABLE_NAME
    ");
    $stmt->execute([':schema' => $dbName]);

    $existingTables = array_column($stmt->fetchAll(), 'TABLE_NAME');

    $existingTableMap = [];
    foreach ($existingTables as $realTableName) {
        $existingTableMap[strtolower($realTableName)] = $realTableName;
    }

    echo '<h2>2. Table Existence Test</h2>';
    echo '<table>';
    echo '<tr><th>Expected Table</th><th>Status</th><th>Message</th></tr>';

    foreach ($expectedTables as $table) {
        $key = strtolower($table);
        $exists = isset($existingTableMap[$key]);

        $message = $exists
            ? 'Table exists as `' . $existingTableMap[$key] . '`'
            : 'Table missing. Existing tables: ' . implode(', ', $existingTables);

        printResult($table, $exists, $message);
    }

    echo '</table>';


    /* =========================
     * 3. 欄位測試
     * ========================= */
    echo '<h2>3. Column Test</h2>';
    echo '<table>';
    echo '<tr><th>Expected Column</th><th>Status</th><th>Message</th></tr>';

    foreach ($expectedColumns as $table => $columns) {
        $stmt = $pdo->prepare("
            SELECT COLUMN_NAME
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = :schema
              AND LOWER(TABLE_NAME) = LOWER(:table)
            ORDER BY ORDINAL_POSITION
        ");
        $stmt->execute([
            ':schema' => $dbName,
            ':table' => $table,
        ]);

        $existingColumns = array_column($stmt->fetchAll(), 'COLUMN_NAME');

        $existingColumnMap = [];
        foreach ($existingColumns as $realColumnName) {
            $existingColumnMap[strtolower($realColumnName)] = $realColumnName;
        }

        foreach ($columns as $column) {
            $key = strtolower($column);
            $exists = isset($existingColumnMap[$key]);

            $message = $exists
                ? 'Column exists as `' . $existingColumnMap[$key] . '`'
                : 'Column missing. Existing columns in ' . $table . ': ' . implode(', ', $existingColumns);

            printResult("{$table}.{$column}", $exists, $message);
        }
    }

    echo '</table>';


    /* =========================
     * 4. Foreign Key 測試
     * ========================= */
    echo '<h2>4. Foreign Key Test</h2>';
    echo '<table>';
    echo '<tr><th>Expected Foreign Key</th><th>Status</th><th>Message</th></tr>';

    foreach ($expectedForeignKeys as [$table, $column, $refTable, $refColumn]) {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) AS cnt
            FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = :schema
              AND LOWER(TABLE_NAME) = LOWER(:table)
              AND LOWER(COLUMN_NAME) = LOWER(:column)
              AND LOWER(REFERENCED_TABLE_NAME) = LOWER(:ref_table)
              AND LOWER(REFERENCED_COLUMN_NAME) = LOWER(:ref_column)
        ");
        $stmt->execute([
            ':schema' => $dbName,
            ':table' => $table,
            ':column' => $column,
            ':ref_table' => $refTable,
            ':ref_column' => $refColumn,
        ]);

        $count = (int)($stmt->fetch()['cnt'] ?? 0);
        $ok = $count > 0;

        printResult(
            "{$table}.{$column} → {$refTable}.{$refColumn}",
            $ok,
            $ok ? 'FK exists' : 'FK missing'
        );
    }

    echo '</table>';


    /* =========================
     * 5. 基本 JOIN 測試
     * 使用實際查到的 table name，避免 Windows 小寫表名問題。
     * ========================= */
    $T = [
        'User' => qt($existingTableMap, 'User'),
        'Member' => qt($existingTableMap, 'Member'),
        'Manager' => qt($existingTableMap, 'Manager'),
        'EquipmentCategory' => qt($existingTableMap, 'EquipmentCategory'),
        'Equipment' => qt($existingTableMap, 'Equipment'),
        'BorrowApplication' => qt($existingTableMap, 'BorrowApplication'),
        'BorrowRecord' => qt($existingTableMap, 'BorrowRecord'),
        'FaultReport' => qt($existingTableMap, 'FaultReport'),
        'MaintenanceRecord' => qt($existingTableMap, 'MaintenanceRecord'),
    ];

    $testQueries = [
        'Member application query' => "
            SELECT COUNT(*) AS total
            FROM {$T['BorrowApplication']} ba
            JOIN {$T['Member']} m
                ON ba.Member_ID = m.Member_ID
            JOIN {$T['User']} u
                ON m.Member_ID = u.User_ID
            JOIN {$T['Equipment']} e
                ON ba.Equipment_ID = e.Equipment_ID
        ",

        'Manager approved application count query' => "
            SELECT COUNT(*) AS total
            FROM {$T['BorrowApplication']} ba
            JOIN {$T['Manager']} mg
                ON ba.Manager_ID = mg.Manager_ID
            JOIN {$T['User']} u
                ON mg.Manager_ID = u.User_ID
            WHERE ba.Apply_Status = 'Approved'
        ",

        'Borrow record application query' => "
            SELECT COUNT(*) AS total
            FROM {$T['BorrowRecord']} br
            JOIN {$T['BorrowApplication']} ba
                ON br.Application_ID = ba.Application_ID
        ",

        'Fault report query' => "
            SELECT COUNT(*) AS total
            FROM {$T['FaultReport']} fr
            JOIN {$T['Member']} m
                ON fr.Member_ID = m.Member_ID
            JOIN {$T['User']} u
                ON m.Member_ID = u.User_ID
            JOIN {$T['Equipment']} e
                ON fr.Equipment_ID = e.Equipment_ID
        ",

        'Maintenance query' => "
            SELECT COUNT(*) AS total
            FROM {$T['MaintenanceRecord']} mr
            JOIN {$T['Equipment']} e
                ON mr.Equipment_ID = e.Equipment_ID
            JOIN {$T['Manager']} mg
                ON mr.Manager_ID = mg.Manager_ID
        ",

        'Equipment category query' => "
            SELECT COUNT(*) AS total
            FROM {$T['EquipmentCategory']} ec
            LEFT JOIN {$T['Equipment']} e
                ON ec.EquipmentCategory_ID = e.EquipmentCategory_ID
        ",
    ];

    echo '<h2>5. Basic SELECT / JOIN Test</h2>';
    echo '<table>';
    echo '<tr><th>Query</th><th>Status</th><th>Message</th></tr>';

    foreach ($testQueries as $name => $sql) {
        try {
            $stmt = $pdo->query($sql);
            $row = $stmt->fetch();
            $total = $row['total'] ?? 0;

            printResult($name, true, "Query executed successfully. Count = {$total}");
        } catch (Throwable $e) {
            printResult($name, false, $e->getMessage());
        }
    }

    echo '</table>';


    /* =========================
     * 6. Row count 測試
     * ========================= */
    echo '<h2>6. Row Count</h2>';
    echo '<table>';
    echo '<tr><th>Table</th><th>Status</th><th>Message</th></tr>';

    foreach ($expectedTables as $table) {
        try {
            $realTable = getRealTableName($existingTableMap, $table);

            if ($realTable === null) {
                printResult($table, false, 'Cannot count rows because table is missing.');
                continue;
            }

            $sql = 'SELECT COUNT(*) AS total FROM ' . quoteIdentifier($realTable);
            $stmt = $pdo->query($sql);
            $row = $stmt->fetch();
            $total = $row['total'] ?? 0;

            printResult($table, true, "Rows = {$total}; real table name = `{$realTable}`");
        } catch (Throwable $e) {
            printResult($table, false, $e->getMessage());
        }
    }

    echo '</table>';


    /* =========================
     * 7. 簡單總結
     * ========================= */
    echo '<h2>7. Result</h2>';
    echo '<p>如果上面全部都是 <strong style="color:#0a7f28;">PASS</strong>，代表資料庫連線、資料表、欄位、外鍵與基本 JOIN 查詢都沒有明顯問題。</p>';
    echo '<p>如果只有 table name 顯示為小寫，例如 <code>borrowapplication</code>，這在 Windows XAMPP 屬於常見現象，不代表 schema 錯誤。</p>';

} catch (Throwable $e) {
    echo '<h2 style="color:#b00020;">Database connection failed</h2>';
    echo '<p>' . h($e->getMessage()) . '</p>';

    echo '<h3>請檢查</h3>';
    echo '<ul>';
    echo '<li>XAMPP / LAMP 的 MySQL 或 MariaDB 是否已啟動。</li>';
    echo '<li>database 名稱是否為 <code>' . h($dbName) . '</code>。</li>';
    echo '<li>帳號密碼是否正確。XAMPP 預設通常是 root / 空密碼。</li>';
    echo '<li>PHP 是否啟用 PDO MySQL extension。</li>';
    echo '<li>是否已經匯入 <code>schema.sql</code>。</li>';
    echo '</ul>';

    echo '<h3>可先在 phpMyAdmin 執行</h3>';
    echo '<pre>';
    echo h("SHOW DATABASES;\nUSE {$dbName};\nSHOW TABLES;");
    echo '</pre>';
}

echo '</body>';
echo '</html>';
