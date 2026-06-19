<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireMember();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/header.php';

$memberId     = (int)$_SESSION['user_id'];
$filterStatus = $_GET['status'] ?? 'all';   // all | Pending | Approved | Rejected

// 允許的 Apply_Status 值（防止 SQL injection 透過 GET 參數）
$allowedStatuses = ['Pending', 'Approved', 'Rejected'];

// 建立主查詢：查看此會員的所有申請
// 對應分工文件「查詢某會員目前仍在審核中的借用申請」亦透過 Pending 篩選完成
$sql = '
    SELECT ba.Application_ID,
           e.Equipment_Name,
           ec.Category_Name,
           ba.Apply_Date,
           ba.Borrow_Date,
           ba.Due_Date,
           ba.Purpose,
           ba.Apply_Status
    FROM BorrowApplication ba
    JOIN Equipment e ON ba.Equipment_ID = e.Equipment_ID
    JOIN EquipmentCategory ec ON e.EquipmentCategory_ID = ec.EquipmentCategory_ID
    WHERE ba.Member_ID = :member_id
';
$params = [':member_id' => $memberId];

if (in_array($filterStatus, $allowedStatuses, true)) {
    $sql .= ' AND ba.Apply_Status = :status';
    $params[':status'] = $filterStatus;
}

$sql .= ' ORDER BY ba.Apply_Date DESC, ba.Application_ID DESC';

$stmt         = $pdo->prepare($sql);
$stmt->execute($params);
$applications = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 計算各狀態數量（供頁面頂部摘要）
$stmtCount = $pdo->prepare(
    'SELECT Apply_Status, COUNT(*) AS cnt
     FROM BorrowApplication
     WHERE Member_ID = :member_id
     GROUP BY Apply_Status'
);
$stmtCount->execute([':member_id' => $memberId]);
$counts = [];
foreach ($stmtCount->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $counts[$row['Apply_Status']] = (int)$row['cnt'];
}

// Badge 樣式對應
$badgeClass = [
    'Pending'  => 'bg-warning text-dark',
    'Approved' => 'bg-success',
    'Rejected' => 'bg-danger',
];
$statusLabel = [
    'Pending'  => '審核中',
    'Approved' => '已核准',
    'Rejected' => '已拒絕',
];
?>

<div class="container mt-4">
    <h1 class="mb-4">我的申請</h1>

    <!-- 摘要數量 -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="card text-center border-warning">
                <div class="card-body">
                    <div class="fs-2 fw-bold text-warning"><?= $counts['Pending']  ?? 0 ?></div>
                    <div class="text-muted">審核中</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card text-center border-success">
                <div class="card-body">
                    <div class="fs-2 fw-bold text-success"><?= $counts['Approved'] ?? 0 ?></div>
                    <div class="text-muted">已核准</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card text-center border-danger">
                <div class="card-body">
                    <div class="fs-2 fw-bold text-danger"><?= $counts['Rejected']  ?? 0 ?></div>
                    <div class="text-muted">已拒絕</div>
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
            'Pending'  => '審核中',
            'Approved' => '已核准',
            'Rejected' => '已拒絕',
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

    <?php if (empty($applications)): ?>
        <div class="alert alert-info">目前沒有符合條件的申請紀錄。</div>
    <?php else: ?>
        <h2 class="h4 mb-3">申請紀錄列表</h2>
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle">
                <thead class="table-dark">
                    <tr>
                        <th>#</th>
                        <th>設備名稱</th>
                        <th>類別</th>
                        <th>申請日期</th>
                        <th>預計借用日</th>
                        <th>預定歸還日</th>
                        <th>借用目的</th>
                        <th>狀態</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($applications as $app): ?>
                        <tr>
                            <td><?= (int)$app['Application_ID']                 ?></td>
                            <td><?= htmlspecialchars($app['Equipment_Name'])    ?></td>
                            <td><?= htmlspecialchars($app['Category_Name'])     ?></td>
                            <td><?= htmlspecialchars($app['Apply_Date'])        ?></td>
                            <td><?= htmlspecialchars($app['Borrow_Date'])       ?></td>
                            <td><?= htmlspecialchars($app['Due_Date'])          ?></td>
                            <td><?= htmlspecialchars($app['Purpose'])           ?></td>
                            <td>
                                <span class="badge <?= $badgeClass[$app['Apply_Status']] ?? 'bg-secondary' ?>">
                                    <?= $statusLabel[$app['Apply_Status']] ?? htmlspecialchars($app['Apply_Status']) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <a href="member_equipment_list.php" class="btn btn-outline-primary mt-2">前往設備清單申請借用</a>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
