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

$errors = [];
$success = (string)($_SESSION['borrow_manage_success'] ?? '');
unset($_SESSION['borrow_manage_success']);
$allowedReturnResults = ['Normal', 'Damaged', 'Lost'];
$returnLabel = [
    'Normal' => '正常',
    'Damaged' => '損壞',
    'Lost' => '遺失',
];
$borrowStatusLabel = [
    'Borrowed' => '借用中',
    'Returned' => '已歸還',
    'Overdue' => '逾期',
];
$equipmentStatusLabel = [
    'Available' => '可借用',
    'Borrowed' => '借用中',
    'Maintenance' => '維修中',
    'Disabled' => '停用',
    'Lost' => '遺失',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $borrowId = (int)($_POST['borrow_id'] ?? 0);
    $returnResult = trim((string)($_POST['return_check_result'] ?? ''));

    if ($borrowId <= 0) {
        $errors[] = '找不到要歸還的借用紀錄。';
    }
    if (!in_array($returnResult, $allowedReturnResults, true)) {
        $errors[] = '歸還檢查結果不合法。';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare('
                SELECT br.Borrow_ID,
                       br.Application_ID,
                       br.Actual_Return_Date,
                       br.Record_Status,
                       ba.Equipment_ID,
                       e.Equipment_Name
                FROM BorrowRecord br
                JOIN BorrowApplication ba ON br.Application_ID = ba.Application_ID
                JOIN Equipment e ON ba.Equipment_ID = e.Equipment_ID
                WHERE br.Borrow_ID = :borrow_id
                FOR UPDATE
            ');
            $stmt->execute([':borrow_id' => $borrowId]);
            $record = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$record) {
                $errors[] = '借用紀錄不存在。';
            } elseif ($record['Actual_Return_Date'] !== null || $record['Record_Status'] === 'Returned') {
                $errors[] = '此筆資料已經歸還，不能再次歸還。';
            }

            if (!empty($errors)) {
                $pdo->rollBack();
            } else {
                $equipmentStatus = match ($returnResult) {
                    'Normal' => 'Available',
                    'Damaged' => 'Maintenance',
                    'Lost' => 'Lost',
                    default => 'Available',
                };

                $stmtUpdateRecord = $pdo->prepare('
                    UPDATE BorrowRecord
                    SET Actual_Return_Date = CURDATE(),
                        Record_Status = :record_status,
                        Return_Check_Result = :return_result
                    WHERE Borrow_ID = :borrow_id
                ');
                $stmtUpdateRecord->execute([
                    ':record_status' => 'Returned',
                    ':return_result' => $returnResult,
                    ':borrow_id' => $borrowId,
                ]);

                $stmtUpdateEquipment = $pdo->prepare('
                    UPDATE Equipment
                    SET Available_Status = :equipment_status
                    WHERE Equipment_ID = :equipment_id
                ');
                $stmtUpdateEquipment->execute([
                    ':equipment_status' => $equipmentStatus,
                    ':equipment_id' => (int)$record['Equipment_ID'],
                ]);

                $pdo->commit();
                $_SESSION['borrow_manage_success'] = '已完成 Borrow_ID #' . $borrowId . ' 歸還；設備狀態已更新為' . ($equipmentStatusLabel[$equipmentStatus] ?? $equipmentStatus) . '。';
                header('Location: manager_borrow_manage.php');
                exit;
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = '歸還處理失敗：' . $e->getMessage();
        }
    }
}

$stmtActive = $pdo->query("
    SELECT br.Borrow_ID,
           br.Record_Status,
           br.Return_Check_Result,
           br.Actual_Return_Date,
           ba.Application_ID,
           ba.Borrow_Date,
           ba.Due_Date,
           u.Name AS Member_Name,
           e.Equipment_ID,
           e.Equipment_Name,
           ec.Category_Name,
           CASE
               WHEN ba.Due_Date < CURDATE() AND br.Actual_Return_Date IS NULL THEN 'Overdue'
               ELSE br.Record_Status
           END AS Display_Status,
           CASE
               WHEN ba.Due_Date < CURDATE() AND br.Actual_Return_Date IS NULL THEN DATEDIFF(CURDATE(), ba.Due_Date)
               ELSE 0
           END AS Overdue_Days
    FROM BorrowRecord br
    JOIN BorrowApplication ba ON br.Application_ID = ba.Application_ID
    JOIN Member m ON ba.Member_ID = m.Member_ID
    JOIN `User` u ON m.Member_ID = u.User_ID
    JOIN Equipment e ON ba.Equipment_ID = e.Equipment_ID
    JOIN EquipmentCategory ec ON e.EquipmentCategory_ID = ec.EquipmentCategory_ID
    WHERE br.Actual_Return_Date IS NULL
    ORDER BY ba.Due_Date ASC, br.Borrow_ID ASC
");
$activeRecords = $stmtActive->fetchAll(PDO::FETCH_ASSOC);

$stmtReturned = $pdo->query("
    SELECT br.Borrow_ID,
           br.Record_Status,
           br.Return_Check_Result,
           br.Actual_Return_Date,
           ba.Application_ID,
           ba.Borrow_Date,
           ba.Due_Date,
           u.Name AS Member_Name,
           e.Equipment_Name,
           ec.Category_Name
    FROM BorrowRecord br
    JOIN BorrowApplication ba ON br.Application_ID = ba.Application_ID
    JOIN Member m ON ba.Member_ID = m.Member_ID
    JOIN `User` u ON m.Member_ID = u.User_ID
    JOIN Equipment e ON ba.Equipment_ID = e.Equipment_ID
    JOIN EquipmentCategory ec ON e.EquipmentCategory_ID = ec.EquipmentCategory_ID
    WHERE br.Actual_Return_Date IS NOT NULL
       OR br.Record_Status = 'Returned'
    ORDER BY br.Actual_Return_Date DESC, br.Borrow_ID DESC
    LIMIT 20
");
$returnedRecords = $stmtReturned->fetchAll(PDO::FETCH_ASSOC);

$stmtAllRecords = $pdo->query("
    SELECT br.Borrow_ID,
           br.Record_Status,
           br.Return_Check_Result,
           br.Actual_Return_Date,
           ba.Application_ID,
           ba.Borrow_Date,
           ba.Due_Date,
           u.Name AS Member_Name,
           e.Equipment_Name,
           ec.Category_Name
    FROM BorrowRecord br
    JOIN BorrowApplication ba ON br.Application_ID = ba.Application_ID
    JOIN Member m ON ba.Member_ID = m.Member_ID
    JOIN `User` u ON m.Member_ID = u.User_ID
    JOIN Equipment e ON ba.Equipment_ID = e.Equipment_ID
    JOIN EquipmentCategory ec ON e.EquipmentCategory_ID = ec.EquipmentCategory_ID
    ORDER BY br.Borrow_ID ASC
");
$allRecords = $stmtAllRecords->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/includes/header.php';
?>

<div class="container mt-4">
    <h1 class="mb-4">借出與歸還管理</h1>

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
        <div class="card-header fw-bold"><h2 class="h5 mb-0">所有借用紀錄</h2></div>
        <div class="card-body">
            <?php if (empty($allRecords)): ?>
                <div class="alert alert-info mb-0">目前沒有借用紀錄。</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>借用紀錄編號</th>
                                <th>會員姓名</th>
                                <th>設備名稱</th>
                                <th>借用日期</th>
                                <th>預定歸還日</th>
                                <th>實際歸還日</th>
                                <th>借用狀態</th>
                                <th>歸還檢查結果</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allRecords as $record): ?>
                                <tr>
                                    <td><?= (int)$record['Borrow_ID'] ?></td>
                                    <td><?= h($record['Member_Name']) ?></td>
                                    <td><?= h($record['Equipment_Name']) ?></td>
                                    <td><?= h($record['Borrow_Date']) ?></td>
                                    <td><?= h($record['Due_Date']) ?></td>
                                    <td><?= $record['Actual_Return_Date'] === null ? '尚未歸還' : h($record['Actual_Return_Date']) ?></td>
                                    <td><?= h($borrowStatusLabel[$record['Record_Status']] ?? $record['Record_Status']) ?></td>
                                    <td><?= $record['Return_Check_Result'] === null ? '尚未檢查' : h($returnLabel[$record['Return_Check_Result']] ?? $record['Return_Check_Result']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header fw-bold"><h2 class="h5 mb-0">借用中 / 逾期未歸還紀錄</h2></div>
        <div class="card-body">
            <?php if (empty($activeRecords)): ?>
                <div class="alert alert-success mb-0">目前沒有借用中或逾期未歸還紀錄。</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>借用紀錄編號</th>
                                <th>申請編號</th>
                                <th>會員</th>
                                <th>設備</th>
                                <th>類型</th>
                                <th>借用日</th>
                                <th>預定歸還日</th>
                                <th>狀態</th>
                                <th>歸還處理</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($activeRecords as $record): ?>
                                <tr>
                                    <td><?= (int)$record['Borrow_ID'] ?></td>
                                    <td><?= (int)$record['Application_ID'] ?></td>
                                    <td><?= h($record['Member_Name']) ?></td>
                                    <td><?= h($record['Equipment_Name']) ?></td>
                                    <td><?= h($record['Category_Name']) ?></td>
                                    <td><?= h($record['Borrow_Date']) ?></td>
                                    <td><?= h($record['Due_Date']) ?></td>
                                    <td>
                                        <?php if ($record['Display_Status'] === 'Overdue'): ?>
                                            <span class="badge bg-danger">逾期 <?= (int)$record['Overdue_Days'] ?> 天</span>
                                        <?php else: ?>
                                            <span class="badge bg-primary">借用中</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="min-width: 260px;">
                                        <form method="post" class="d-flex gap-2 align-items-center"
                                              onsubmit="return confirm('確定要辦理歸還嗎？');">
                                            <input type="hidden" name="borrow_id" value="<?= (int)$record['Borrow_ID'] ?>">
                                            <select name="return_check_result" class="form-select form-select-sm" required>
                                                <option value="">歸還檢查結果</option>
                                                <?php foreach ($allowedReturnResults as $result): ?>
                                                    <option value="<?= h($result) ?>"><?= h($returnLabel[$result]) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="btn btn-sm btn-success">歸還</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header fw-bold"><h2 class="h5 mb-0">最近已歸還紀錄</h2></div>
        <div class="card-body">
            <?php if (empty($returnedRecords)): ?>
                <div class="alert alert-info mb-0">目前沒有已歸還紀錄。</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>借用紀錄編號</th>
                                <th>會員</th>
                                <th>設備</th>
                                <th>借用日</th>
                                <th>預定歸還日</th>
                                <th>實際歸還日</th>
                                <th>歸還結果</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($returnedRecords as $record): ?>
                                <tr>
                                    <td><?= (int)$record['Borrow_ID'] ?></td>
                                    <td><?= h($record['Member_Name']) ?></td>
                                    <td><?= h($record['Equipment_Name']) ?></td>
                                    <td><?= h($record['Borrow_Date']) ?></td>
                                    <td><?= h($record['Due_Date']) ?></td>
                                    <td><?= h($record['Actual_Return_Date']) ?></td>
                                    <td><?= h($returnLabel[$record['Return_Check_Result']] ?? ($record['Return_Check_Result'] ?? '')) ?></td>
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
