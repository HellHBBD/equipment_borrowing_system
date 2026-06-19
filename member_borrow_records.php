<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireMember();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/header.php';

$memberId     = (int)$_SESSION['user_id'];
$filterStatus = $_GET['status'] ?? 'all';   // all | Borrowed | Returned | Overdue

$allowedStatuses = ['Borrowed', 'Returned', 'Overdue'];

/*
 * 查詢某會員之設備借用紀錄
 * 顯示：設備名稱、借用日期、預定歸還日、實際歸還日、借用狀態
 * 只顯示已建立 BorrowRecord 的申請（Approved + 已有紀錄），
 * 不顯示仍在 Pending / Rejected 且未建立紀錄的申請。
 */
$sql = '
    SELECT br.Borrow_ID,
           e.Equipment_Name,
           ec.Category_Name,
           ba.Borrow_Date,
           ba.Due_Date,
           br.Actual_Return_Date,
           br.Record_Status,
           br.Return_Check_Result
    FROM BorrowRecord br
    JOIN BorrowApplication ba ON br.Application_ID = ba.Application_ID
    JOIN Equipment e           ON ba.Equipment_ID   = e.Equipment_ID
    JOIN EquipmentCategory ec  ON e.EquipmentCategory_ID = ec.EquipmentCategory_ID
    WHERE ba.Member_ID = :member_id
';
$params = [':member_id' => $memberId];

if (in_array($filterStatus, $allowedStatuses, true)) {
    $sql .= ' AND br.Record_Status = :status';
    $params[':status'] = $filterStatus;
}

$sql .= ' ORDER BY ba.Borrow_Date DESC, br.Borrow_ID DESC';

$stmt   = $pdo->prepare($sql);
$stmt->execute($params);
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 計算各狀態數量
$stmtCount = $pdo->prepare(
    'SELECT br.Record_Status, COUNT(*) AS cnt
     FROM BorrowRecord br
     JOIN BorrowApplication ba ON br.Application_ID = ba.Application_ID
     WHERE ba.Member_ID = :member_id
     GROUP BY br.Record_Status'
);
$stmtCount->execute([':member_id' => $memberId]);
$counts = [];
foreach ($stmtCount->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $counts[$row['Record_Status']] = (int)$row['cnt'];
}

// Badge 樣式
$statusBadge = [
    'Borrowed' => '<span class="badge bg-primary">借用中</span>',
    'Returned' => '<span class="badge bg-success">已歸還</span>',
    'Overdue'  => '<span class="badge bg-danger">逾期</span>',
];
$returnCheckLabel = [
    'Normal'  => '<span class="badge bg-success">正常</span>',
    'Damaged' => '<span class="badge bg-warning text-dark">損壞</span>',
    'Lost'    => '<span class="badge bg-danger">遺失</span>',
];
?>

<div class="container mt-4">
    <h1 class="mb-4">借用紀錄</h1>

    <!-- 摘要數量 -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card text-center border-primary">
                <div class="card-body">
                    <div class="fs-2 fw-bold text-primary"><?= $counts['Borrowed'] ?? 0 ?></div>
                    <div class="text-muted">借用中</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card text-center border-success">
                <div class="card-body">
                    <div class="fs-2 fw-bold text-success"><?= $counts['Returned'] ?? 0 ?></div>
                    <div class="text-muted">已歸還</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card text-center border-danger">
                <div class="card-body">
                    <div class="fs-2 fw-bold text-danger"><?= $counts['Overdue']  ?? 0 ?></div>
                    <div class="text-muted">逾期</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card text-center border-secondary">
                <div class="card-body">
                    <div class="fs-2 fw-bold text-secondary"><?= array_sum($counts) ?></div>
                    <div class="text-muted">全部</div>
                </div>
            </div>
        </div>
    </div>

    <!-- 狀態篩選 Tab -->
    <ul class="nav nav-tabs mb-3">
        <?php
        $tabs = [
            'all'      => '全部',
            'Borrowed' => '借用中',
            'Returned' => '已歸還',
            'Overdue'  => '逾期',
        ];
        foreach ($tabs as $val => $label):
            $active = ($filterStatus === $val) ? 'active' : '';
        ?>
            <li class="nav-item">
                <a class="nav-link <?= $active ?>"
                   href="?status=<?= urlencode($val) ?>">
                    <?= $label ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if (empty($records)): ?>
        <div class="alert alert-info">目前沒有符合條件的借用紀錄。</div>
    <?php else: ?>
        <h2 class="h4 mb-3">借用紀錄列表</h2>
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle">
                <thead class="table-dark">
                    <tr>
                        <th>#</th>
                        <th>設備名稱</th>
                        <th>類別</th>
                        <th>預計借用日</th>
                        <th>預定歸還日</th>
                        <th>實際歸還日</th>
                        <th>狀態</th>
                        <th>歸還確認結果</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($records as $rec): ?>
                        <tr>
                            <td><?= (int)$rec['Borrow_ID']                        ?></td>
                            <td><?= htmlspecialchars($rec['Equipment_Name'])       ?></td>
                            <td><?= htmlspecialchars($rec['Category_Name'])        ?></td>
                            <td><?= htmlspecialchars($rec['Borrow_Date'])          ?></td>
                            <td><?= htmlspecialchars($rec['Due_Date'])             ?></td>
                            <td>
                                <?php if ($rec['Actual_Return_Date']): ?>
                                    <?= htmlspecialchars($rec['Actual_Return_Date']) ?>
                                <?php else: ?>
                                    <span class="text-muted">尚未歸還</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= $statusBadge[$rec['Record_Status']] ?? htmlspecialchars($rec['Record_Status']) ?>
                            </td>
                            <td>
                                <?php if ($rec['Return_Check_Result']): ?>
                                    <?= $returnCheckLabel[$rec['Return_Check_Result']] ?? htmlspecialchars($rec['Return_Check_Result']) ?>
                                <?php else: ?>
                                    <span class="text-muted">尚未檢查</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
