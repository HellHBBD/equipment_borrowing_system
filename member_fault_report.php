<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
requireMember();
require_once __DIR__ . '/config/db.php';

if (!function_exists('h')) {
    function h($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

$memberId = (int)$_SESSION['user_id'];
$errors = [];
$success = '';
$borrowStatusLabel = [
    'Borrowed' => '借用中',
    'Returned' => '已歸還',
    'Overdue' => '逾期',
];
$faultStatusLabel = [
    'Open' => '未處理',
    'Processing' => '處理中',
    'Resolved' => '已解決',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $borrowId = (int)($_POST['borrow_id'] ?? 0);
    $description = trim((string)($_POST['description'] ?? ''));

    if ($borrowId <= 0) {
        $errors[] = '請選擇要回報的借用紀錄。';
    }
    if ($description === '') {
        $errors[] = '異常描述不可空白。';
    }

    if (empty($errors)) {
        $stmtBorrow = $pdo->prepare('
            SELECT br.Borrow_ID,
                   ba.Member_ID,
                   ba.Equipment_ID,
                   e.Equipment_Name
            FROM BorrowRecord br
            JOIN BorrowApplication ba ON br.Application_ID = ba.Application_ID
            JOIN Equipment e ON ba.Equipment_ID = e.Equipment_ID
            WHERE br.Borrow_ID = :borrow_id
              AND ba.Member_ID = :member_id
              AND br.Actual_Return_Date IS NULL
            LIMIT 1
        ');
        $stmtBorrow->execute([
            ':borrow_id' => $borrowId,
            ':member_id' => $memberId,
        ]);
        $borrow = $stmtBorrow->fetch(PDO::FETCH_ASSOC);

        if (!$borrow) {
            $errors[] = '此 Borrow_ID 不存在，或不屬於目前登入會員，不能替別人回報。';
        } else {
            try {
                $stmtInsert = $pdo->prepare('
                    INSERT INTO FaultReport
                        (Member_ID, Equipment_ID, Borrow_ID, Report_Date, Description, Fault_Status)
                    VALUES
                        (:member_id, :equipment_id, :borrow_id, CURRENT_TIMESTAMP, :description, :fault_status)
                ');
                $stmtInsert->execute([
                    ':member_id' => $memberId,
                    ':equipment_id' => (int)$borrow['Equipment_ID'],
                    ':borrow_id' => $borrowId,
                    ':description' => $description,
                    ':fault_status' => 'Open',
                ]);
                $success = '異常回報已送出，狀態為未處理。';
                $_POST = [];
            } catch (PDOException $e) {
                $errors[] = '新增異常回報失敗：' . $e->getMessage();
            }
        }
    }
}

$stmtBorrowOptions = $pdo->prepare("
    SELECT br.Borrow_ID,
           br.Record_Status,
           br.Actual_Return_Date,
           br.Return_Check_Result,
           ba.Borrow_Date,
           ba.Due_Date,
           e.Equipment_ID,
           e.Equipment_Name,
           ec.Category_Name,
           CASE
               WHEN ba.Due_Date < CURDATE() AND br.Actual_Return_Date IS NULL THEN 'Overdue'
               ELSE br.Record_Status
           END AS Display_Status
    FROM BorrowRecord br
    JOIN BorrowApplication ba ON br.Application_ID = ba.Application_ID
    JOIN Equipment e ON ba.Equipment_ID = e.Equipment_ID
    JOIN EquipmentCategory ec ON e.EquipmentCategory_ID = ec.EquipmentCategory_ID
    WHERE ba.Member_ID = :member_id
      AND br.Actual_Return_Date IS NULL
    ORDER BY br.Actual_Return_Date IS NULL DESC,
             br.Borrow_ID DESC
");
$stmtBorrowOptions->execute([':member_id' => $memberId]);
$borrowOptions = $stmtBorrowOptions->fetchAll(PDO::FETCH_ASSOC);

$stmtReports = $pdo->prepare("
    SELECT fr.Report_ID,
           fr.Report_Date,
           fr.Description,
           fr.Fault_Status,
           fr.Borrow_ID,
           e.Equipment_Name
    FROM FaultReport fr
    JOIN Equipment e ON fr.Equipment_ID = e.Equipment_ID
    WHERE fr.Member_ID = :member_id
    ORDER BY fr.Report_ID DESC
");
$stmtReports->execute([':member_id' => $memberId]);
$reports = $stmtReports->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/includes/header.php';
?>

<div class="container mt-4">
    <h1 class="mb-4">異常回報</h1>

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
        <div class="card-header fw-bold">新增設備異常回報</div>
        <div class="card-body">
            <?php if (empty($borrowOptions)): ?>
                <div class="alert alert-info mb-0">你目前沒有可對應的借用紀錄，因此不能新增異常回報。</div>
            <?php else: ?>
                <form method="post" class="row g-3">
                    <div class="col-12">
                        <label for="borrow_id" class="form-label">選擇自己的借用紀錄 <span class="text-danger">*</span></label>
                        <select id="borrow_id" name="borrow_id" class="form-select" required>
                            <option value="">── 請選擇 ──</option>
                            <?php foreach ($borrowOptions as $option): ?>
                                <option value="<?= (int)$option['Borrow_ID'] ?>"
                                    <?= (int)($_POST['borrow_id'] ?? 0) === (int)$option['Borrow_ID'] ? 'selected' : '' ?>>
                                    Borrow_ID #<?= (int)$option['Borrow_ID'] ?>｜<?= h($option['Equipment_Name']) ?>｜<?= h($option['Category_Name']) ?>｜<?= h($option['Borrow_Date']) ?> ~ <?= h($option['Due_Date']) ?>｜<?= h($borrowStatusLabel[$option['Display_Status']] ?? $option['Display_Status']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-12">
                        <label for="description" class="form-label">異常描述 <span class="text-danger">*</span></label>
                        <textarea id="description" name="description" rows="4" class="form-control" required><?= h($_POST['description'] ?? '') ?></textarea>
                    </div>

                    <div class="col-12">
                        <button type="submit" class="btn btn-primary">送出回報</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header fw-bold"><h2 class="h5 mb-0">我的異常回報紀錄</h2></div>
        <div class="card-body">
            <?php if (empty($reports)): ?>
                <div class="alert alert-info mb-0">目前沒有異常回報紀錄。</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>異常回報編號</th>
                                <th>借用紀錄編號</th>
                                <th>設備</th>
                                <th>回報日期</th>
                                <th>描述</th>
                                <th>狀態</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reports as $report): ?>
                                <tr>
                                    <td><?= (int)$report['Report_ID'] ?></td>
                                    <td><?= $report['Borrow_ID'] === null ? '—' : (int)$report['Borrow_ID'] ?></td>
                                    <td><?= h($report['Equipment_Name']) ?></td>
                                    <td><?= h($report['Report_Date']) ?></td>
                                    <td><?= nl2br(h($report['Description'])) ?></td>
                                    <td><?= h($faultStatusLabel[$report['Fault_Status']] ?? $report['Fault_Status']) ?></td>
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
