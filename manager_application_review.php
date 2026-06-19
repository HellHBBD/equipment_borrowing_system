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

$managerId = (int)$_SESSION['user_id'];
$errors = [];
$success = (string)($_SESSION['application_review_success'] ?? '');
unset($_SESSION['application_review_success']);
$applyStatusLabel = [
    'Pending' => '審核中',
    'Approved' => '已核准',
    'Rejected' => '已拒絕',
];
$equipmentStatusLabel = [
    'Available' => '可借用',
    'Borrowed' => '借用中',
    'Maintenance' => '維修中',
    'Disabled' => '停用',
    'Lost' => '遺失',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $applicationId = (int)($_POST['application_id'] ?? 0);
    $decision = $_POST['decision'] ?? '';

    if ($applicationId <= 0) {
        $errors[] = '找不到要審核的申請。';
    }
    if (!in_array($decision, ['approve', 'reject'], true)) {
        $errors[] = '審核操作不合法。';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare('
                SELECT ba.Application_ID,
                       ba.Member_ID,
                       ba.Equipment_ID,
                       ba.Apply_Status,
                       ba.Borrow_Date,
                       ba.Due_Date,
                       e.Available_Status,
                       e.Equipment_Name
                FROM BorrowApplication ba
                JOIN Equipment e ON ba.Equipment_ID = e.Equipment_ID
                WHERE ba.Application_ID = :application_id
                FOR UPDATE
            ');
            $stmt->execute([':application_id' => $applicationId]);
            $application = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$application) {
                $errors[] = '申請資料不存在。';
            } elseif ($application['Apply_Status'] !== 'Pending') {
                $errors[] = '此申請已審核完成，不能重複操作。';
            } elseif ($decision === 'approve' && $application['Available_Status'] !== 'Available') {
                $errors[] = '設備目前狀態為「' . ($equipmentStatusLabel[$application['Available_Status']] ?? $application['Available_Status']) . '」，不可核准借用。';
            }

            if (!empty($errors)) {
                $pdo->rollBack();
            } elseif ($decision === 'reject') {
                $stmtUpdate = $pdo->prepare('
                    UPDATE BorrowApplication
                    SET Apply_Status = :status,
                        Manager_ID = :manager_id
                    WHERE Application_ID = :application_id
                ');
                $stmtUpdate->execute([
                    ':status' => 'Rejected',
                    ':manager_id' => $managerId,
                    ':application_id' => $applicationId,
                ]);

                $pdo->commit();
                $_SESSION['application_review_success'] = '已駁回申請 #' . $applicationId . '。';
                header('Location: manager_application_review.php');
                exit;
            } else {
                $stmtUpdate = $pdo->prepare('
                    UPDATE BorrowApplication
                    SET Apply_Status = :status,
                        Manager_ID = :manager_id
                    WHERE Application_ID = :application_id
                ');
                $stmtUpdate->execute([
                    ':status' => 'Approved',
                    ':manager_id' => $managerId,
                    ':application_id' => $applicationId,
                ]);

                $stmtRecord = $pdo->prepare('
                    INSERT INTO BorrowRecord
                        (Application_ID, Actual_Return_Date, Record_Status, Return_Check_Result)
                    VALUES
                        (:application_id, NULL, :record_status, NULL)
                ');
                $stmtRecord->execute([
                    ':application_id' => $applicationId,
                    ':record_status' => 'Borrowed',
                ]);

                $stmtEquipment = $pdo->prepare('
                    UPDATE Equipment
                    SET Available_Status = :status
                    WHERE Equipment_ID = :equipment_id
                ');
                $stmtEquipment->execute([
                    ':status' => 'Borrowed',
                    ':equipment_id' => (int)$application['Equipment_ID'],
                ]);

                $pdo->commit();
                $_SESSION['application_review_success'] = '已核准申請 #' . $applicationId . '，並已建立借用紀錄、將設備狀態改為借用中。';
                header('Location: manager_application_review.php');
                exit;
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = '審核失敗：' . $e->getMessage();
        }
    }
}

$stmtApplications = $pdo->query("
    SELECT ba.Application_ID,
           u.Name AS Member_Name,
           e.Equipment_Name,
           ec.Category_Name,
           ba.Apply_Date,
           ba.Borrow_Date,
           ba.Due_Date,
           ba.Purpose,
           ba.Apply_Status,
           e.Available_Status
    FROM BorrowApplication ba
    JOIN Member m ON ba.Member_ID = m.Member_ID
    JOIN `User` u ON m.Member_ID = u.User_ID
    JOIN Equipment e ON ba.Equipment_ID = e.Equipment_ID
    JOIN EquipmentCategory ec ON e.EquipmentCategory_ID = ec.EquipmentCategory_ID
    WHERE ba.Apply_Status = 'Pending'
    ORDER BY ba.Apply_Date ASC, ba.Application_ID ASC
");
$applications = $stmtApplications->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/includes/header.php';
?>

<div class="container mt-4">
    <h1 class="mb-4">申請審核</h1>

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

    <?php if (empty($applications)): ?>
        <div class="alert alert-success">目前沒有待審核申請。</div>
    <?php else: ?>
        <h2 class="h4 mb-3">待審核申請列表</h2>
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle">
                <thead class="table-dark">
                    <tr>
                        <th>#</th>
                        <th>申請人姓名</th>
                        <th>設備名稱</th>
                        <th>類型</th>
                        <th>申請日期</th>
                        <th>預計借用日期</th>
                        <th>預定歸還日</th>
                        <th>用途</th>
                        <th>申請狀態</th>
                        <th>設備狀態</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($applications as $app): ?>
                        <tr>
                            <td><?= (int)$app['Application_ID'] ?></td>
                            <td><?= h($app['Member_Name']) ?></td>
                            <td><?= h($app['Equipment_Name']) ?></td>
                            <td><?= h($app['Category_Name']) ?></td>
                            <td><?= h($app['Apply_Date']) ?></td>
                            <td><?= h($app['Borrow_Date']) ?></td>
                            <td><?= h($app['Due_Date']) ?></td>
                            <td><?= nl2br(h($app['Purpose'])) ?></td>
                            <td><span class="badge bg-warning text-dark"><?= h($applyStatusLabel[$app['Apply_Status']] ?? $app['Apply_Status']) ?></span></td>
                            <td><?= h($equipmentStatusLabel[$app['Available_Status']] ?? $app['Available_Status']) ?></td>
                            <td>
                                <div class="d-flex gap-2 flex-wrap">
                                    <form method="post" onsubmit="return confirm('確定要核准這筆申請嗎？');">
                                        <input type="hidden" name="application_id" value="<?= (int)$app['Application_ID'] ?>">
                                        <input type="hidden" name="decision" value="approve">
                                        <button type="submit" class="btn btn-sm btn-success"
                                            <?= $app['Available_Status'] !== 'Available' ? 'disabled' : '' ?>>
                                            核准
                                        </button>
                                    </form>
                                    <form method="post" onsubmit="return confirm('確定要駁回這筆申請嗎？');">
                                        <input type="hidden" name="application_id" value="<?= (int)$app['Application_ID'] ?>">
                                        <input type="hidden" name="decision" value="reject">
                                        <button type="submit" class="btn btn-sm btn-danger">駁回</button>
                                    </form>
                                </div>
                                <?php if ($app['Available_Status'] !== 'Available'): ?>
                                    <div class="small text-danger mt-1">設備非可借用，不能核准。</div>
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
