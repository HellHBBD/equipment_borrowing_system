<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireMember();
require_once __DIR__ . '/config/db.php';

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
$pendingApplications = (int)$stmtPending->fetchColumn();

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
$currentlyBorrowed = (int)$stmtBorrowed->fetchColumn();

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
$overdueRecords = (int)$stmtOverdue->fetchColumn();

$stmtFaults = $pdo->prepare('
    SELECT COUNT(*)
    FROM FaultReport
    WHERE Member_ID = :member_id
');
$stmtFaults->execute([':member_id' => $memberId]);
$faultReports = (int)$stmtFaults->fetchColumn();

require_once __DIR__ . '/includes/header.php';
?>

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
            <td><?= $pendingApplications ?></td>
        </tr>
        <tr>
            <td>目前借用中數量</td>
            <td><?= $currentlyBorrowed ?></td>
        </tr>
        <tr>
            <td>逾期未歸還數量</td>
            <td><?= $overdueRecords ?></td>
        </tr>
        <tr>
            <td>異常回報數量</td>
            <td><?= $faultReports ?></td>
        </tr>
    </tbody>
</table>

<p>
    <a href="member_equipment_list.php">查看設備清單</a> |
    <a href="member_applications.php">我的申請</a> |
    <a href="member_borrow_records.php">借用紀錄</a> |
    <a href="member_fault_report.php">異常回報</a>
</p>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
