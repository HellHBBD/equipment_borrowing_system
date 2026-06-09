<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireManager();
require_once __DIR__ . '/config/db.php';

if (!function_exists('h')) {
    function h($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

$allowedStatuses = ['Available', 'Borrowed', 'Maintenance', 'Disabled', 'Lost'];
$statusLabel = [
    'Available'   => '可借用',
    'Borrowed'    => '借用中',
    'Maintenance' => '維修中',
    'Disabled'    => '停用',
    'Lost'        => '遺失',
];

$errors = [];
$success = '';
$editEquipment = null;

$stmtCategories = $pdo->query('
    SELECT EquipmentCategory_ID, Category_Name
    FROM EquipmentCategory
    ORDER BY Category_Name ASC
');
$categories = $stmtCategories->fetchAll(PDO::FETCH_ASSOC);
$categoryIds = array_map(static fn($row) => (int)$row['EquipmentCategory_ID'], $categories);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $equipmentId = (int)($_POST['equipment_id'] ?? 0);
    $categoryId = (int)($_POST['equipment_category_id'] ?? 0);
    $equipmentName = trim((string)($_POST['equipment_name'] ?? ''));
    $specification = trim((string)($_POST['specification'] ?? ''));
    $location = trim((string)($_POST['location'] ?? ''));
    $borrowRule = trim((string)($_POST['borrow_rule'] ?? ''));
    $availableStatus = trim((string)($_POST['available_status'] ?? ''));

    if (!in_array($categoryId, $categoryIds, true)) {
        $errors[] = '請選擇正確的設備類型。';
    }
    if ($equipmentName === '') {
        $errors[] = '設備名稱不可空白。';
    }
    if ($specification === '') {
        $errors[] = '規格不可空白。';
    }
    if ($location === '') {
        $errors[] = '位置不可空白。';
    }
    if ($borrowRule === '') {
        $errors[] = '借用規則不可空白。';
    }
    if (!in_array($availableStatus, $allowedStatuses, true)) {
        $errors[] = '設備狀態不合法。';
    }

    if (empty($errors)) {
        try {
            if ($action === 'add') {
                $stmt = $pdo->prepare('
                    INSERT INTO Equipment
                        (EquipmentCategory_ID, Equipment_Name, Specification, Location, Borrow_rule, Available_Status)
                    VALUES
                        (:category_id, :equipment_name, :specification, :location, :borrow_rule, :available_status)
                ');
                $stmt->execute([
                    ':category_id' => $categoryId,
                    ':equipment_name' => $equipmentName,
                    ':specification' => $specification,
                    ':location' => $location,
                    ':borrow_rule' => $borrowRule,
                    ':available_status' => $availableStatus,
                ]);
                $success = '新增設備成功。';
            } elseif ($action === 'update') {
                if ($equipmentId <= 0) {
                    $errors[] = '找不到要修改的設備。';
                } else {
                    $stmtActiveBorrow = $pdo->prepare('
                        SELECT COUNT(*)
                        FROM BorrowRecord br
                        JOIN BorrowApplication ba
                            ON br.Application_ID = ba.Application_ID
                        WHERE ba.Equipment_ID = :equipment_id
                          AND br.Actual_Return_Date IS NULL
                    ');
                    $stmtActiveBorrow->execute([':equipment_id' => $equipmentId]);
                    $hasActiveBorrow = (int)$stmtActiveBorrow->fetchColumn() > 0;

                    if ($hasActiveBorrow && $availableStatus === 'Available') {
                        $errors[] = '此設備仍有未歸還借用紀錄，不能手動改為 Available。';
                    } else {
                        $stmt = $pdo->prepare('
                            UPDATE Equipment
                            SET EquipmentCategory_ID = :category_id,
                                Equipment_Name = :equipment_name,
                                Specification = :specification,
                                Location = :location,
                                Borrow_rule = :borrow_rule,
                                Available_Status = :available_status
                            WHERE Equipment_ID = :equipment_id
                        ');
                        $stmt->execute([
                            ':category_id' => $categoryId,
                            ':equipment_name' => $equipmentName,
                            ':specification' => $specification,
                            ':location' => $location,
                            ':borrow_rule' => $borrowRule,
                            ':available_status' => $availableStatus,
                            ':equipment_id' => $equipmentId,
                        ]);
                        $success = '修改設備成功。';
                    }
                }
            } else {
                $errors[] = '不支援的操作。';
            }
        } catch (PDOException $e) {
            $errors[] = '資料庫操作失敗：' . $e->getMessage();
        }
    }
}

$editId = (int)($_GET['edit_id'] ?? 0);
if ($editId > 0) {
    $stmtEdit = $pdo->prepare('
        SELECT Equipment_ID,
               EquipmentCategory_ID,
               Equipment_Name,
               Specification,
               Location,
               Borrow_rule,
               Available_Status
        FROM Equipment
        WHERE Equipment_ID = :id
    ');
    $stmtEdit->execute([':id' => $editId]);
    $editEquipment = $stmtEdit->fetch(PDO::FETCH_ASSOC) ?: null;
}

$stmtEquipment = $pdo->query('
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
    ORDER BY e.Equipment_ID ASC
');
$equipments = $stmtEquipment->fetchAll(PDO::FETCH_ASSOC);

function postOrEdit(string $field, ?array $editEquipment): string
{
    $map = [
        'equipment_id' => 'Equipment_ID',
        'equipment_category_id' => 'EquipmentCategory_ID',
        'equipment_name' => 'Equipment_Name',
        'specification' => 'Specification',
        'location' => 'Location',
        'borrow_rule' => 'Borrow_rule',
        'available_status' => 'Available_Status',
    ];

    if (array_key_exists($field, $_POST)) {
        return (string)$_POST[$field];
    }

    if ($editEquipment && isset($map[$field])) {
        return (string)$editEquipment[$map[$field]];
    }

    return '';
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="container mt-4">
    <h1 class="mb-4">設備資料管理</h1>

    <?php if ($success !== ''): ?>
        <div class="alert alert-success"><?= h($success) ?></div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($errors as $error): ?>
                    <li><?= h($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="card mb-4">
        <div class="card-header fw-bold">
            <?= $editEquipment ? '修改設備' : '新增設備' ?>
        </div>
        <div class="card-body">
            <?php if (empty($categories)): ?>
                <div class="alert alert-warning mb-0">
                    尚無設備類型，請先到「設備類型管理」新增類型。
                </div>
            <?php else: ?>
                <form method="post" class="row g-3">
                    <input type="hidden" name="action" value="<?= $editEquipment ? 'update' : 'add' ?>">
                    <?php if ($editEquipment): ?>
                        <input type="hidden" name="equipment_id" value="<?= (int)$editEquipment['Equipment_ID'] ?>">
                    <?php endif; ?>

                    <div class="col-md-4">
                        <label for="equipment_category_id" class="form-label">設備類型 <span class="text-danger">*</span></label>
                        <select id="equipment_category_id" name="equipment_category_id" class="form-select" required>
                            <option value="">── 請選擇 ──</option>
                            <?php foreach ($categories as $category): ?>
                                <?php $selectedCategory = (int)postOrEdit('equipment_category_id', $editEquipment); ?>
                                <option value="<?= (int)$category['EquipmentCategory_ID'] ?>"
                                    <?= $selectedCategory === (int)$category['EquipmentCategory_ID'] ? 'selected' : '' ?>>
                                    <?= h($category['Category_Name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label for="equipment_name" class="form-label">設備名稱 <span class="text-danger">*</span></label>
                        <input type="text" id="equipment_name" name="equipment_name" class="form-control" maxlength="100" required
                               value="<?= h(postOrEdit('equipment_name', $editEquipment)) ?>">
                    </div>

                    <div class="col-md-4">
                        <label for="available_status" class="form-label">設備狀態 <span class="text-danger">*</span></label>
                        <select id="available_status" name="available_status" class="form-select" required>
                            <option value="">── 請選擇 ──</option>
                            <?php foreach ($allowedStatuses as $status): ?>
                                <option value="<?= h($status) ?>"
                                    <?= postOrEdit('available_status', $editEquipment) === $status ? 'selected' : '' ?>>
                                    <?= h($statusLabel[$status]) ?>（<?= h($status) ?>）
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label for="specification" class="form-label">規格 <span class="text-danger">*</span></label>
                        <input type="text" id="specification" name="specification" class="form-control" maxlength="255" required
                               value="<?= h(postOrEdit('specification', $editEquipment)) ?>">
                    </div>

                    <div class="col-md-6">
                        <label for="location" class="form-label">位置 <span class="text-danger">*</span></label>
                        <input type="text" id="location" name="location" class="form-control" maxlength="100" required
                               value="<?= h(postOrEdit('location', $editEquipment)) ?>">
                    </div>

                    <div class="col-12">
                        <label for="borrow_rule" class="form-label">借用規則 <span class="text-danger">*</span></label>
                        <textarea id="borrow_rule" name="borrow_rule" rows="2" class="form-control" maxlength="255" required><?= h(postOrEdit('borrow_rule', $editEquipment)) ?></textarea>
                    </div>

                    <div class="col-12 d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <?= $editEquipment ? '儲存修改' : '新增設備' ?>
                        </button>
                        <?php if ($editEquipment): ?>
                            <a href="manager_equipment_manage.php" class="btn btn-outline-secondary">取消修改</a>
                        <?php endif; ?>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header fw-bold">設備列表</div>
        <div class="card-body">
            <?php if (empty($equipments)): ?>
                <div class="alert alert-info mb-0">目前尚無設備資料。</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>ID</th>
                                <th>類型</th>
                                <th>設備名稱</th>
                                <th>規格</th>
                                <th>位置</th>
                                <th>借用規則</th>
                                <th>狀態</th>
                                <th>操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($equipments as $equipment): ?>
                                <tr>
                                    <td><?= (int)$equipment['Equipment_ID'] ?></td>
                                    <td><?= h($equipment['Category_Name']) ?></td>
                                    <td><?= h($equipment['Equipment_Name']) ?></td>
                                    <td><?= h($equipment['Specification']) ?></td>
                                    <td><?= h($equipment['Location']) ?></td>
                                    <td><?= h($equipment['Borrow_rule']) ?></td>
                                    <td>
                                        <span class="badge bg-secondary">
                                            <?= h($statusLabel[$equipment['Available_Status']] ?? $equipment['Available_Status']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a class="btn btn-sm btn-outline-primary"
                                           href="manager_equipment_manage.php?edit_id=<?= (int)$equipment['Equipment_ID'] ?>">
                                            修改
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
