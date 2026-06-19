<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireMember();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/header.php';

$memberId    = (int)$_SESSION['user_id'];
$equipmentId = (int)($_GET['equipment_id'] ?? $_POST['equipment_id'] ?? 0);
$errors      = [];
$success     = false;
$statusLabel = [
    'Available' => '可借用',
    'Borrowed' => '借用中',
    'Maintenance' => '維修中',
    'Disabled' => '停用',
    'Lost' => '遺失',
];

// 驗證設備存在且狀態為 Available
$stmtEq = $pdo->prepare(
    'SELECT e.Equipment_ID, e.Equipment_Name, e.Specification,
            e.Location, e.Borrow_rule, e.Available_Status,
            ec.Category_Name
     FROM Equipment e
     JOIN EquipmentCategory ec ON e.EquipmentCategory_ID = ec.EquipmentCategory_ID
     WHERE e.Equipment_ID = :id'
);
$stmtEq->execute([':id' => $equipmentId]);
$equipment = $stmtEq->fetch(PDO::FETCH_ASSOC);

if (!$equipment) {
    $errors[] = '設備不存在，請返回設備清單重新選擇。';
} elseif ($equipment['Available_Status'] !== 'Available') {
    $errors[] = '此設備目前狀態為「' . htmlspecialchars($statusLabel[$equipment['Available_Status']] ?? $equipment['Available_Status']) . '」，無法申請借用。';
}

// 取得任一 Manager 作為預設審核者（實際專案可改為下拉選擇）
$stmtMgr  = $pdo->query('SELECT Manager_ID FROM Manager LIMIT 1');
$manager  = $stmtMgr->fetch(PDO::FETCH_ASSOC);
$managerId = $manager ? (int)$manager['Manager_ID'] : 0;

if ($managerId === 0) {
    $errors[] = '系統尚無管理者，無法提交申請，請聯絡系統管理員。';
}

// 處理表單提交
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($errors)) {
    $purpose     = trim($_POST['purpose']      ?? '');
    $borrowDate  = trim($_POST['borrow_date']  ?? '');
    $dueDate     = trim($_POST['due_date']      ?? '');
    $applyDate   = date('Y-m-d');

    // --- 欄位驗證 ---
    if ($purpose === '') {
        $errors[] = '請填寫借用目的。';
    }
    if ($borrowDate === '') {
        $errors[] = '請選擇預計借用日期。';
    }
    if ($dueDate === '') {
        $errors[] = '請選擇預定歸還日期。';
    }

    if (empty($errors)) {
        if ($borrowDate < $applyDate) {
            $errors[] = '預計借用日期不得早於今天（' . $applyDate . '）。';
        }
        if ($dueDate < $borrowDate) {
            $errors[] = '預定歸還日期不得早於預計借用日期。';
        }
    }

    // 再次確認設備仍為 Available（防止同時申請競態）
    if (empty($errors)) {
        $stmtCheck = $pdo->prepare(
            'SELECT Available_Status FROM Equipment WHERE Equipment_ID = :id FOR UPDATE'
        );
        $pdo->beginTransaction();
        try {
            $stmtCheck->execute([':id' => $equipmentId]);
            $currentStatus = $stmtCheck->fetchColumn();

            if ($currentStatus !== 'Available') {
                $errors[] = '此設備已被他人申請或狀態已變更，無法借用。';
                $pdo->rollBack();
            } else {
                $stmtInsert = $pdo->prepare(
                    'INSERT INTO BorrowApplication
                        (Member_ID, Equipment_ID, Manager_ID, Apply_Date,
                         Purpose, Borrow_Date, Due_Date, Apply_Status)
                     VALUES
                        (:member_id, :equipment_id, :manager_id, :apply_date,
                         :purpose, :borrow_date, :due_date, \'Pending\')'
                );
                $stmtInsert->execute([
                    ':member_id'    => $memberId,
                    ':equipment_id' => $equipmentId,
                    ':manager_id'   => $managerId,
                    ':apply_date'   => $applyDate,
                    ':purpose'      => $purpose,
                    ':borrow_date'  => $borrowDate,
                    ':due_date'     => $dueDate,
                ]);
                $pdo->commit();
                $success = true;
            }
        } catch (Exception $e) {
            $pdo->rollBack();
            $errors[] = '申請送出時發生錯誤，請稍後再試。';
        }
    }
}
?>

<div class="container mt-4" style="max-width: 700px;">
    <h1 class="mb-4">借用申請</h1>

    <?php if ($success): ?>
        <div class="alert alert-success">
            申請已成功送出，請至「<a href="member_applications.php">我的申請</a>」查看審核狀態。
        </div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($errors as $e): ?>
                    <li><?= htmlspecialchars($e) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($equipment && !$success): ?>
        <!-- 設備資訊卡 -->
        <div class="card mb-4">
            <div class="card-header bg-secondary text-white">設備資訊</div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">設備名稱</dt>
                    <dd class="col-sm-8"><?= htmlspecialchars($equipment['Equipment_Name']) ?></dd>

                    <dt class="col-sm-4">類別</dt>
                    <dd class="col-sm-8"><?= htmlspecialchars($equipment['Category_Name'])  ?></dd>

                    <dt class="col-sm-4">規格</dt>
                    <dd class="col-sm-8"><?= htmlspecialchars($equipment['Specification'])  ?></dd>

                    <dt class="col-sm-4">位置</dt>
                    <dd class="col-sm-8"><?= htmlspecialchars($equipment['Location'])       ?></dd>

                    <dt class="col-sm-4">借用規則</dt>
                    <dd class="col-sm-8"><?= htmlspecialchars($equipment['Borrow_rule'])    ?></dd>
                </dl>
            </div>
        </div>

        <!-- 申請表單 -->
        <?php if ($equipment['Available_Status'] === 'Available' && $managerId > 0): ?>
        <form method="post">
            <input type="hidden" name="equipment_id" value="<?= (int)$equipmentId ?>">

            <div class="mb-3">
                <label for="purpose" class="form-label">借用目的 <span class="text-danger">*</span></label>
                <textarea id="purpose" name="purpose" rows="3"
                          class="form-control" placeholder="請說明借用用途…" required><?=
                    htmlspecialchars($_POST['purpose'] ?? '')
                ?></textarea>
            </div>

            <div class="mb-3">
                <label for="borrow_date" class="form-label">預計借用日期 <span class="text-danger">*</span></label>
                <input type="date" id="borrow_date" name="borrow_date"
                       class="form-control"
                       min="<?= date('Y-m-d') ?>"
                       value="<?= htmlspecialchars($_POST['borrow_date'] ?? '') ?>" required>
            </div>

            <div class="mb-3">
                <label for="due_date" class="form-label">預定歸還日期 <span class="text-danger">*</span></label>
                <input type="date" id="due_date" name="due_date"
                       class="form-control"
                       min="<?= date('Y-m-d') ?>"
                       value="<?= htmlspecialchars($_POST['due_date'] ?? '') ?>" required>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-success">送出申請</button>
                <a href="member_equipment_list.php" class="btn btn-outline-secondary">返回設備清單</a>
            </div>
        </form>
        <?php endif; ?>

    <?php elseif (!$success): ?>
        <a href="member_equipment_list.php" class="btn btn-outline-secondary">返回設備清單</a>
    <?php endif; ?>
</div>

<!-- 前端輔助：確保歸還日期不早於借用日期 -->
<script>
document.getElementById('borrow_date')?.addEventListener('change', function () {
    const dueInput = document.getElementById('due_date');
    if (dueInput.value && dueInput.value < this.value) {
        dueInput.value = this.value;
    }
    dueInput.min = this.value;
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
