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
$success = (string)($_SESSION['maintenance_success'] ?? '');
unset($_SESSION['maintenance_success']);
$allowedFaultStatuses = ['Open', 'Processing', 'Resolved'];
$allowedEquipmentStatuses = ['Available', 'Borrowed', 'Maintenance', 'Disabled', 'Lost'];
$equipmentStatusLabel = [
    'Available' => '可借用',
    'Borrowed' => '借用中',
    'Maintenance' => '維修中',
    'Disabled' => '停用',
    'Lost' => '遺失',
];
$faultStatusLabel = [
    'Open' => '未處理',
    'Processing' => '處理中',
    'Resolved' => '已解決',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $reportId = (int)($_POST['report_id'] ?? 0);
    $maintenanceDate = trim((string)($_POST['maintenance_date'] ?? ''));
    $consumables = trim((string)($_POST['consumables'] ?? ''));
    $result = trim((string)($_POST['result'] ?? ''));
    $faultStatus = trim((string)($_POST['fault_status'] ?? ''));
    $equipmentStatus = trim((string)($_POST['equipment_status'] ?? ''));

    if ($reportId <= 0) {
        $errors[] = '找不到要處理的故障回報。';
    }
    if ($maintenanceDate === '') {
        $errors[] = 'Maintenance_Date 不可空白。';
    }
    if ($result === '') {
        $errors[] = 'Result 不可空白。';
    }
    if (!in_array($faultStatus, $allowedFaultStatuses, true)) {
        $errors[] = 'Fault_Status 不合法。';
    }
    if (!in_array($equipmentStatus, $allowedEquipmentStatuses, true)) {
        $errors[] = 'Equipment.Available_Status 不合法。';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $stmtReport = $pdo->prepare('
                SELECT fr.Report_ID,
                       fr.Equipment_ID,
                       fr.Fault_Status,
                       e.Equipment_Name
                FROM FaultReport fr
                JOIN Equipment e ON fr.Equipment_ID = e.Equipment_ID
                WHERE fr.Report_ID = :report_id
                FOR UPDATE
            ');
            $stmtReport->execute([':report_id' => $reportId]);
            $report = $stmtReport->fetch(PDO::FETCH_ASSOC);

            if (!$report) {
                $errors[] = '故障回報不存在。';
                $pdo->rollBack();
            } elseif (!in_array($report['Fault_Status'], ['Open', 'Processing'], true)) {
                $errors[] = '此故障回報已結案，不能再建立維修紀錄。';
                $pdo->rollBack();
            } else {
                if ($equipmentStatus === 'Available') {
                    $stmtActiveBorrow = $pdo->prepare('
                        SELECT COUNT(*)
                        FROM BorrowApplication ba
                        JOIN BorrowRecord br ON br.Application_ID = ba.Application_ID
                        WHERE ba.Equipment_ID = :equipment_id
                          AND br.Actual_Return_Date IS NULL
                    ');
                    $stmtActiveBorrow->execute([':equipment_id' => (int)$report['Equipment_ID']]);

                    if ((int)$stmtActiveBorrow->fetchColumn() > 0) {
                        $errors[] = '此設備仍有未歸還借用紀錄，不能將設備狀態更新為 Available。';
                        $pdo->rollBack();
                    }
                }

                if (empty($errors)) {
                    $stmtInsert = $pdo->prepare('
                        INSERT INTO MaintenanceRecord
                            (Equipment_ID, Manager_ID, Report_ID, Maintenance_Date, Consumables, Result)
                        VALUES
                            (:equipment_id, :manager_id, :report_id, :maintenance_date, :consumables, :result)
                    ');
                    $stmtInsert->execute([
                        ':equipment_id' => (int)$report['Equipment_ID'],
                        ':manager_id' => $managerId,
                        ':report_id' => $reportId,
                        ':maintenance_date' => $maintenanceDate,
                        ':consumables' => $consumables === '' ? null : $consumables,
                        ':result' => $result,
                    ]);

                    $stmtFault = $pdo->prepare('
                        UPDATE FaultReport
                        SET Fault_Status = :fault_status
                        WHERE Report_ID = :report_id
                    ');
                    $stmtFault->execute([
                        ':fault_status' => $faultStatus,
                        ':report_id' => $reportId,
                    ]);

                    $stmtEquipment = $pdo->prepare('
                        UPDATE Equipment
                        SET Available_Status = :equipment_status
                        WHERE Equipment_ID = :equipment_id
                    ');
                    $stmtEquipment->execute([
                        ':equipment_status' => $equipmentStatus,
                        ':equipment_id' => (int)$report['Equipment_ID'],
                    ]);

                    $pdo->commit();
                    $_SESSION['maintenance_success'] = '已新增維修紀錄，並更新故障回報與設備狀態。';
                    header('Location: manager_maintenance_manage.php');
                    exit;
                }
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = '維修處理失敗：' . $e->getMessage();
        }
    }
}

$stmtOpenReports = $pdo->query("
    SELECT fr.Report_ID,
           fr.Member_ID,
           fr.Equipment_ID,
           fr.Borrow_ID,
           fr.Report_Date,
           fr.Description,
           fr.Fault_Status,
           u.Name AS Member_Name,
           e.Equipment_Name,
           e.Available_Status
    FROM FaultReport fr
    JOIN Member m ON fr.Member_ID = m.Member_ID
    JOIN `User` u ON m.Member_ID = u.User_ID
    JOIN Equipment e ON fr.Equipment_ID = e.Equipment_ID
    WHERE fr.Fault_Status IN ('Open', 'Processing')
    ORDER BY fr.Report_Date ASC, fr.Report_ID ASC
");
$openReports = $stmtOpenReports->fetchAll(PDO::FETCH_ASSOC);

$stmtAllFaultReports = $pdo->query("
    SELECT fr.Report_ID,
           fr.Report_Date,
           fr.Description,
           fr.Fault_Status,
           u.Name AS Member_Name,
           e.Equipment_Name
    FROM FaultReport fr
    JOIN Member m ON fr.Member_ID = m.Member_ID
    JOIN `User` u ON m.Member_ID = u.User_ID
    JOIN Equipment e ON fr.Equipment_ID = e.Equipment_ID
    ORDER BY fr.Report_ID ASC
");
$allFaultReports = $stmtAllFaultReports->fetchAll(PDO::FETCH_ASSOC);

$stmtMaintenance = $pdo->query("
    SELECT mr.Maintenance_ID,
           mr.Report_ID,
           mr.Maintenance_Date,
           mr.Consumables,
           mr.Result,
           e.Equipment_Name,
           u.Name AS Manager_Name,
           fr.Fault_Status
    FROM MaintenanceRecord mr
    JOIN Equipment e ON mr.Equipment_ID = e.Equipment_ID
    JOIN Manager mg ON mr.Manager_ID = mg.Manager_ID
    JOIN `User` u ON mg.Manager_ID = u.User_ID
    LEFT JOIN FaultReport fr ON mr.Report_ID = fr.Report_ID
    ORDER BY mr.Maintenance_Date DESC, mr.Maintenance_ID DESC
");
$maintenanceRecords = $stmtMaintenance->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/includes/header.php';
?>

<div class="container mt-4">
    <h1 class="mb-4">維修管理</h1>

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
        <div class="card-header fw-bold"><h2 class="h5 mb-0">所有異常回報</h2></div>
        <div class="card-body">
            <?php if (empty($allFaultReports)): ?>
                <div class="alert alert-info mb-0">目前沒有故障回報。</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>異常回報編號</th>
                                <th>回報會員</th>
                                <th>設備名稱</th>
                                <th>回報日期</th>
                                <th>異常描述</th>
                                <th>處理狀態</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allFaultReports as $report): ?>
                                <tr>
                                    <td><?= (int)$report['Report_ID'] ?></td>
                                    <td><?= h($report['Member_Name']) ?></td>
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

    <div class="card mb-4">
        <div class="card-header fw-bold"><h2 class="h5 mb-0">待處理故障回報</h2></div>
        <div class="card-body">
            <?php if (empty($openReports)): ?>
                <div class="alert alert-success mb-0">目前沒有尚未處理的故障回報。</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>異常回報編號</th>
                                <th>會員</th>
                                <th>設備</th>
                                <th>借用紀錄編號</th>
                                <th>回報日期</th>
                                <th>描述</th>
                                <th>目前狀態</th>
                                <th style="min-width: 520px;">建立維修紀錄 / 更新狀態</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($openReports as $report): ?>
                                <tr>
                                    <td><?= (int)$report['Report_ID'] ?></td>
                                    <td><?= h($report['Member_Name']) ?></td>
                                    <td><?= h($report['Equipment_Name']) ?></td>
                                    <td><?= $report['Borrow_ID'] === null ? '—' : (int)$report['Borrow_ID'] ?></td>
                                    <td><?= h($report['Report_Date']) ?></td>
                                    <td><?= nl2br(h($report['Description'])) ?></td>
                                    <td>
                                        <span class="badge bg-warning text-dark"><?= h($faultStatusLabel[$report['Fault_Status']] ?? $report['Fault_Status']) ?></span><br>
                                        <small class="text-muted">設備：<?= h($equipmentStatusLabel[$report['Available_Status']] ?? $report['Available_Status']) ?></small>
                                    </td>
                                    <td>
                                        <form method="post" class="row g-2">
                                            <input type="hidden" name="report_id" value="<?= (int)$report['Report_ID'] ?>">

                                            <div class="col-md-4">
                                                <label class="form-label small">Maintenance_Date</label>
                                                <input type="date" name="maintenance_date" class="form-control form-control-sm"
                                                       value="<?= h(date('Y-m-d')) ?>" required>
                                            </div>

                                            <div class="col-md-4">
                                                <label class="form-label small">Fault_Status</label>
                                                <select name="fault_status" class="form-select form-select-sm" required>
                                                    <?php foreach ($allowedFaultStatuses as $status): ?>
                                                        <?php
                                                        $defaultFault = $report['Fault_Status'] === 'Open' ? 'Processing' : $report['Fault_Status'];
                                                        ?>
                                                        <option value="<?= h($status) ?>" <?= $defaultFault === $status ? 'selected' : '' ?>>
                                                            <?= h($faultStatusLabel[$status] ?? $status) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>

                                            <div class="col-md-4">
                                                <label class="form-label small">設備狀態</label>
                                                <select name="equipment_status" class="form-select form-select-sm" required>
                                                    <?php foreach ($allowedEquipmentStatuses as $status): ?>
                                                        <?php $defaultEquipment = $report['Fault_Status'] === 'Open' ? 'Maintenance' : $report['Available_Status']; ?>
                                                        <option value="<?= h($status) ?>" <?= $defaultEquipment === $status ? 'selected' : '' ?>>
                                                            <?= h($equipmentStatusLabel[$status]) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>

                                            <div class="col-md-12">
                                                <label class="form-label small">Consumables</label>
                                                <input type="text" name="consumables" class="form-control form-control-sm" maxlength="255"
                                                       placeholder="例如：更換電池、線材；若無可空白">
                                            </div>

                                            <div class="col-md-12">
                                                <label class="form-label small">Result <span class="text-danger">*</span></label>
                                                <textarea name="result" rows="2" class="form-control form-control-sm" required></textarea>
                                            </div>

                                            <div class="col-md-12">
                                                <button type="submit" class="btn btn-sm btn-primary">建立維修紀錄並更新</button>
                                            </div>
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
        <div class="card-header fw-bold"><h2 class="h5 mb-0">所有維修紀錄</h2></div>
        <div class="card-body">
            <?php if (empty($maintenanceRecords)): ?>
                <div class="alert alert-info mb-0">目前沒有維修紀錄。</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>維修紀錄編號</th>
                                <th>異常回報編號</th>
                                <th>設備名稱</th>
                                <th>管理者姓名</th>
                                <th>維修日期</th>
                                <th>耗材</th>
                                <th>維修結果</th>
                                <th>故障狀態</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($maintenanceRecords as $record): ?>
                                <tr>
                                    <td><?= (int)$record['Maintenance_ID'] ?></td>
                                    <td><?= $record['Report_ID'] === null ? '無' : (int)$record['Report_ID'] ?></td>
                                    <td><?= h($record['Equipment_Name']) ?></td>
                                    <td><?= h($record['Manager_Name']) ?></td>
                                    <td><?= h($record['Maintenance_Date']) ?></td>
                                    <td><?= $record['Consumables'] === null || $record['Consumables'] === '' ? '無' : h($record['Consumables']) ?></td>
                                    <td><?= nl2br(h($record['Result'])) ?></td>
                                    <td><?= h($faultStatusLabel[$record['Fault_Status'] ?? ''] ?? ($record['Fault_Status'] ?? '—')) ?></td>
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
