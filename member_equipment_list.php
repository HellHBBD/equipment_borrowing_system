<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireMember();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/header.php';

// 取得篩選條件（搜尋關鍵字、類別）
$search   = trim($_GET['search']   ?? '');
$category = (int)($_GET['category'] ?? 0);

// 取得所有類別（供下拉選單）
$stmtCat = $pdo->query(
    'SELECT EquipmentCategory_ID, Category_Name
     FROM EquipmentCategory
     ORDER BY Category_Name'
);
$categories = $stmtCat->fetchAll(PDO::FETCH_ASSOC);

// 建立設備查詢
$sql = '
    SELECT e.Equipment_ID,
           e.Equipment_Name,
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
    $sql     .= ' AND e.Equipment_Name LIKE :search';
    $params[':search'] = '%' . $search . '%';
}
if ($category > 0) {
    $sql     .= ' AND e.EquipmentCategory_ID = :category';
    $params[':category'] = $category;
}
$sql .= ' ORDER BY ec.Category_Name, e.Equipment_Name';

$stmtEq = $pdo->prepare($sql);
$stmtEq->execute($params);
$equipments = $stmtEq->fetchAll(PDO::FETCH_ASSOC);

// 狀態對應中文
$statusLabel = [
    'Available'   => '<span class="badge bg-success">可借用</span>',
    'Borrowed'    => '<span class="badge bg-warning text-dark">借用中</span>',
    'Maintenance' => '<span class="badge bg-info text-dark">維修中</span>',
    'Disabled'    => '<span class="badge bg-secondary">停用</span>',
    'Lost'        => '<span class="badge bg-danger">遺失</span>',
];
?>

<div class="container mt-4">
    <h1 class="mb-4">設備清單</h1>

    <!-- 搜尋 / 篩選 -->
    <form method="get" class="row g-2 mb-4">
        <div class="col-md-5">
            <input type="text" name="search" class="form-control"
                   placeholder="搜尋設備名稱…"
                   value="<?= htmlspecialchars($search) ?>">
        </div>
        <div class="col-md-4">
            <select name="category" class="form-select">
                <option value="0">── 所有類別 ──</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int)$cat['EquipmentCategory_ID'] ?>"
                        <?= $category === (int)$cat['EquipmentCategory_ID'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($cat['Category_Name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <button type="submit" class="btn btn-primary w-100">篩選</button>
        </div>
    </form>

    <?php if (empty($equipments)): ?>
        <div class="alert alert-info">目前沒有符合條件的設備。</div>
    <?php else: ?>
        <h2 class="h4 mb-3">設備清單</h2>
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle">
                <thead class="table-dark">
                    <tr>
                        <th>設備名稱</th>
                        <th>類別</th>
                        <th>規格</th>
                        <th>所在位置</th>
                        <th>借用規則</th>
                        <th>狀態</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($equipments as $eq): ?>
                        <tr>
                            <td><?= htmlspecialchars($eq['Equipment_Name']) ?></td>
                            <td><?= htmlspecialchars($eq['Category_Name'])  ?></td>
                            <td><?= htmlspecialchars($eq['Specification'])  ?></td>
                            <td><?= htmlspecialchars($eq['Location'])       ?></td>
                            <td><?= htmlspecialchars($eq['Borrow_rule'])    ?></td>
                            <td><?= $statusLabel[$eq['Available_Status']] ?? htmlspecialchars($eq['Available_Status']) ?></td>
                            <td>
                                <?php if ($eq['Available_Status'] === 'Available'): ?>
                                    <a href="member_borrow_apply.php?equipment_id=<?= (int)$eq['Equipment_ID'] ?>"
                                       class="btn btn-sm btn-success">申請借用</a>
                                <?php else: ?>
                                    <span class="text-muted">不可申請</span>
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
