<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$role = $_SESSION['role'] ?? null;
$memberStats = [];
$managerStats = [];
$pendingApplications = [];
$overdueRecords = [];
$openFaults = [];
$categories = [];
$equipments = [];
$search = trim((string)($_GET['search'] ?? ''));
$category = (int)($_GET['category'] ?? 0);
$equipmentStatusLabel = [
    'Available' => '可借用',
    'Borrowed' => '借用中',
    'Maintenance' => '維修中',
    'Disabled' => '停用',
    'Lost' => '遺失',
];

if ($role === 'member') {
    $memberId = (int)$_SESSION['user_id'];

    $stmtPending = $pdo->prepare('
        SELECT COUNT(*)
        FROM BorrowApplication
        WHERE Member_ID = :member_id
          AND Apply_Status = :status
    ');
    $stmtPending->execute([
        ':member_id' => $memberId,
        ':status' => 'Pending',
    ]);

    $stmtBorrowed = $pdo->prepare('
        SELECT COUNT(*)
        FROM BorrowRecord br
        JOIN BorrowApplication ba
            ON br.Application_ID = ba.Application_ID
        WHERE ba.Member_ID = :member_id
          AND br.Actual_Return_Date IS NULL
          AND ba.Due_Date >= CURDATE()
    ');
    $stmtBorrowed->execute([':member_id' => $memberId]);

    $stmtOverdue = $pdo->prepare('
        SELECT COUNT(*)
        FROM BorrowRecord br
        JOIN BorrowApplication ba
            ON br.Application_ID = ba.Application_ID
        WHERE ba.Member_ID = :member_id
          AND ba.Due_Date < CURDATE()
          AND br.Actual_Return_Date IS NULL
    ');
    $stmtOverdue->execute([':member_id' => $memberId]);

    $stmtFaults = $pdo->prepare('
        SELECT COUNT(*)
        FROM FaultReport
        WHERE Member_ID = :member_id
    ');
    $stmtFaults->execute([':member_id' => $memberId]);

    $memberStats = [
        'pending_applications' => (int)$stmtPending->fetchColumn(),
        'currently_borrowed' => (int)$stmtBorrowed->fetchColumn(),
        'overdue_records' => (int)$stmtOverdue->fetchColumn(),
        'fault_reports' => (int)$stmtFaults->fetchColumn(),
    ];
} elseif ($role === 'manager') {
    $countValue = static function (PDO $pdo, string $sql): int {
        return (int)$pdo->query($sql)->fetchColumn();
    };

    $managerStats = [
        'pending_applications' => $countValue($pdo, "
            SELECT COUNT(*)
            FROM BorrowApplication
            WHERE Apply_Status = 'Pending'
        "),
        'currently_borrowed' => $countValue($pdo, "
            SELECT COUNT(*)
            FROM BorrowRecord br
            JOIN BorrowApplication ba ON br.Application_ID = ba.Application_ID
            WHERE br.Actual_Return_Date IS NULL
              AND ba.Due_Date >= CURDATE()
        "),
        'overdue_not_returned' => $countValue($pdo, "
            SELECT COUNT(*)
            FROM BorrowRecord br
            JOIN BorrowApplication ba ON br.Application_ID = ba.Application_ID
            WHERE ba.Due_Date < CURDATE()
              AND br.Actual_Return_Date IS NULL
        "),
        'open_fault_reports' => $countValue($pdo, "
            SELECT COUNT(*)
            FROM FaultReport
            WHERE Fault_Status IN ('Open', 'Processing')
        "),
        'maintenance_records' => $countValue($pdo, '
            SELECT COUNT(*)
            FROM MaintenanceRecord
        '),
        'available_equipment' => $countValue($pdo, "
            SELECT COUNT(*)
            FROM Equipment
            WHERE Available_Status = 'Available'
        "),
    ];

    $stmtPending = $pdo->query("
        SELECT ba.Application_ID,
               u.Name AS Member_Name,
               e.Equipment_Name,
               ba.Borrow_Date,
               ba.Due_Date
        FROM BorrowApplication ba
        JOIN Member m ON ba.Member_ID = m.Member_ID
        JOIN `User` u ON m.Member_ID = u.User_ID
        JOIN Equipment e ON ba.Equipment_ID = e.Equipment_ID
        WHERE ba.Apply_Status = 'Pending'
        ORDER BY ba.Apply_Date ASC, ba.Application_ID ASC
        LIMIT 5
    ");
    $pendingApplications = $stmtPending->fetchAll(PDO::FETCH_ASSOC);

    $stmtOverdue = $pdo->query("
        SELECT br.Borrow_ID,
               u.Name AS Member_Name,
               e.Equipment_Name,
               ba.Due_Date,
               DATEDIFF(CURDATE(), ba.Due_Date) AS Overdue_Days
        FROM BorrowRecord br
        JOIN BorrowApplication ba ON br.Application_ID = ba.Application_ID
        JOIN Member m ON ba.Member_ID = m.Member_ID
        JOIN `User` u ON m.Member_ID = u.User_ID
        JOIN Equipment e ON ba.Equipment_ID = e.Equipment_ID
        WHERE ba.Due_Date < CURDATE()
          AND br.Actual_Return_Date IS NULL
        ORDER BY ba.Due_Date ASC, br.Borrow_ID ASC
        LIMIT 5
    ");
    $overdueRecords = $stmtOverdue->fetchAll(PDO::FETCH_ASSOC);

    $stmtFaults = $pdo->query("
        SELECT fr.Report_ID,
               u.Name AS Member_Name,
               e.Equipment_Name,
               fr.Report_Date,
               fr.Description
        FROM FaultReport fr
        JOIN Member m ON fr.Member_ID = m.Member_ID
        JOIN `User` u ON m.Member_ID = u.User_ID
        JOIN Equipment e ON fr.Equipment_ID = e.Equipment_ID
        WHERE fr.Fault_Status IN ('Open', 'Processing')
        ORDER BY fr.Report_Date ASC, fr.Report_ID ASC
        LIMIT 5
    ");
    $openFaults = $stmtFaults->fetchAll(PDO::FETCH_ASSOC);
} else {
    $stmtCategories = $pdo->query('
        SELECT EquipmentCategory_ID, Category_Name
        FROM EquipmentCategory
        ORDER BY Category_Name
    ');
    $categories = $stmtCategories->fetchAll(PDO::FETCH_ASSOC);

    $sql = '
        SELECT e.Equipment_Name,
               e.EquipmentCategory_ID,
               ec.Category_Name,
               e.Specification,
               e.Location,
               e.Borrow_rule,
               e.Available_Status
        FROM Equipment e
        JOIN EquipmentCategory ec
            ON e.EquipmentCategory_ID = ec.EquipmentCategory_ID
        WHERE 1 = 1
    ';
    $params = [];

    if ($search !== '') {
        $sql .= ' AND e.Equipment_Name LIKE :search';
        $params[':search'] = '%' . $search . '%';
    }

    if ($category > 0) {
        $sql .= ' AND e.EquipmentCategory_ID = :category';
        $params[':category'] = $category;
    }

    $sql .= ' ORDER BY ec.Category_Name, e.Equipment_Name';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $equipments = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

require_once __DIR__ . '/includes/header.php';
?>

<?php if ($role === 'member'): ?>
    <h1>會員首頁</h1>
    <p>歡迎，<?= e((string)($_SESSION['name'] ?? '會員')) ?>。</p>

    <h2>借用狀態總覽</h2>
    <table>
        <thead>
            <tr>
                <th>項目</th>
                <th>數量</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>待審核申請數</td>
                <td><?= $memberStats['pending_applications'] ?></td>
            </tr>
            <tr>
                <td>目前借用中數量</td>
                <td><?= $memberStats['currently_borrowed'] ?></td>
            </tr>
            <tr>
                <td>逾期未歸還數量</td>
                <td><?= $memberStats['overdue_records'] ?></td>
            </tr>
            <tr>
                <td>異常回報數量</td>
                <td><?= $memberStats['fault_reports'] ?></td>
            </tr>
        </tbody>
    </table>

    <p>
        <a href="member_equipment_list.php">查看設備清單</a> |
        <a href="member_applications.php">我的申請</a> |
        <a href="member_borrow_records.php">借用紀錄</a> |
        <a href="member_fault_report.php">異常回報</a>
    </p>
<?php elseif ($role === 'manager'): ?>
    <h1>管理者首頁</h1>

    <h2>管理統計總覽</h2>
    <table>
        <thead>
            <tr>
                <th>項目</th>
                <th>數量</th>
            </tr>
        </thead>
        <tbody>
            <tr><td>待審核申請數</td><td><?= $managerStats['pending_applications'] ?></td></tr>
            <tr><td>目前借用中數量</td><td><?= $managerStats['currently_borrowed'] ?></td></tr>
            <tr><td>逾期未歸還數量</td><td><?= $managerStats['overdue_not_returned'] ?></td></tr>
            <tr><td>未處理故障回報數量</td><td><?= $managerStats['open_fault_reports'] ?></td></tr>
            <tr><td>維修紀錄數量</td><td><?= $managerStats['maintenance_records'] ?></td></tr>
            <tr><td>可借設備數量</td><td><?= $managerStats['available_equipment'] ?></td></tr>
        </tbody>
    </table>

    <h2>最近待審核申請</h2>
    <?php if (empty($pendingApplications)): ?>
        <p>目前沒有待審核申請。</p>
    <?php else: ?>
        <table>
            <thead>
                <tr><th>#</th><th>申請人</th><th>設備</th><th>借用日</th><th>歸還日</th></tr>
            </thead>
            <tbody>
                <?php foreach ($pendingApplications as $row): ?>
                    <tr>
                        <td><?= (int)$row['Application_ID'] ?></td>
                        <td><?= e($row['Member_Name']) ?></td>
                        <td><?= e($row['Equipment_Name']) ?></td>
                        <td><?= e($row['Borrow_Date']) ?></td>
                        <td><?= e($row['Due_Date']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <h2>逾期未歸還</h2>
    <?php if (empty($overdueRecords)): ?>
        <p>目前沒有逾期未歸還紀錄。</p>
    <?php else: ?>
        <table>
            <thead>
                <tr><th>借用紀錄編號</th><th>會員</th><th>設備</th><th>到期日</th><th>逾期天數</th></tr>
            </thead>
            <tbody>
                <?php foreach ($overdueRecords as $row): ?>
                    <tr>
                        <td><?= (int)$row['Borrow_ID'] ?></td>
                        <td><?= e($row['Member_Name']) ?></td>
                        <td><?= e($row['Equipment_Name']) ?></td>
                        <td><?= e($row['Due_Date']) ?></td>
                        <td><?= (int)$row['Overdue_Days'] ?> 天</td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <h2>未處理故障回報</h2>
    <?php if (empty($openFaults)): ?>
        <p>目前沒有未處理故障回報。</p>
    <?php else: ?>
        <table>
            <thead>
                <tr><th>異常回報編號</th><th>回報會員</th><th>設備</th><th>回報日期</th><th>描述</th></tr>
            </thead>
            <tbody>
                <?php foreach ($openFaults as $row): ?>
                    <tr>
                        <td><?= (int)$row['Report_ID'] ?></td>
                        <td><?= e($row['Member_Name']) ?></td>
                        <td><?= e($row['Equipment_Name']) ?></td>
                        <td><?= e($row['Report_Date']) ?></td>
                        <td><?= nl2br(e($row['Description'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
<?php else: ?>
    <h1>設備借用與維護管理平台</h1>
    <p>非會員可先查詢設備資訊；若要申請借用，請先登入。</p>

    <form method="get" action="index.php">
        <label for="search">設備名稱</label>
        <input
            id="search"
            name="search"
            type="text"
            placeholder="搜尋設備名稱"
            value="<?= e($search) ?>"
        >

        <label for="category">類型</label>
        <select id="category" name="category">
            <option value="0">所有類型</option>
            <?php foreach ($categories as $cat): ?>
                <option
                    value="<?= (int)$cat['EquipmentCategory_ID'] ?>"
                    <?= $category === (int)$cat['EquipmentCategory_ID'] ? 'selected' : '' ?>
                >
                    <?= e($cat['Category_Name']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button type="submit">篩選</button>
        <a href="index.php">清除篩選</a>
    </form>

    <?php if (empty($equipments)): ?>
        <p>目前沒有符合條件的設備。</p>
    <?php else: ?>
        <h2>設備清單</h2>
        <table>
            <thead>
                <tr>
                    <th>設備名稱</th>
                    <th>類型</th>
                    <th>規格</th>
                    <th>所在位置</th>
                    <th>借用規則</th>
                    <th>可借狀態</th>
                    <th>操作</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($equipments as $equipment): ?>
                    <tr>
                        <td><?= e($equipment['Equipment_Name']) ?></td>
                        <td><?= e($equipment['Category_Name']) ?></td>
                        <td><?= e($equipment['Specification']) ?></td>
                        <td><?= e($equipment['Location']) ?></td>
                        <td><?= e($equipment['Borrow_rule']) ?></td>
                        <td><?= e($equipmentStatusLabel[$equipment['Available_Status']] ?? $equipment['Available_Status']) ?></td>
                        <td>
                            <?php if ($equipment['Available_Status'] === 'Available'): ?>
                                <a href="login.php">登入後申請</a>
                            <?php else: ?>
                                不可申請
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
