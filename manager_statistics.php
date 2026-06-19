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
$faultStatusLabel = [
    'Open' => '未處理',
    'Processing' => '處理中',
    'Resolved' => '已解決',
];

$errors = [];
$selectedEquipmentId = (int)($_GET['equipment_id'] ?? 0);
$startDate = trim((string)($_GET['start_date'] ?? date('Y-m-01')));
$endDate = trim((string)($_GET['end_date'] ?? date('Y-m-d')));
$periodStats = [];
$equipmentHistory = [];
$equipmentBorrowCount = 0;
$selectedEquipment = null;

$stmtEquipmentOptions = $pdo->query('
    SELECT e.Equipment_ID,
           e.Equipment_Name,
           ec.Category_Name
    FROM Equipment e
    JOIN EquipmentCategory ec ON e.EquipmentCategory_ID = ec.EquipmentCategory_ID
    ORDER BY ec.Category_Name ASC, e.Equipment_Name ASC
');
$equipmentOptions = $stmtEquipmentOptions->fetchAll(PDO::FETCH_ASSOC);

if ($selectedEquipmentId > 0) {
    $stmtSelected = $pdo->prepare('
        SELECT e.Equipment_ID,
               e.Equipment_Name,
               ec.Category_Name,
               e.Available_Status
        FROM Equipment e
        JOIN EquipmentCategory ec ON e.EquipmentCategory_ID = ec.EquipmentCategory_ID
        WHERE e.Equipment_ID = :equipment_id
    ');
    $stmtSelected->execute([':equipment_id' => $selectedEquipmentId]);
    $selectedEquipment = $stmtSelected->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($selectedEquipment) {
        $stmtBorrowCount = $pdo->prepare('
            SELECT COUNT(DISTINCT br.Borrow_ID)
            FROM BorrowApplication ba
            JOIN BorrowRecord br ON ba.Application_ID = br.Application_ID
            WHERE ba.Equipment_ID = :equipment_id
              AND ba.Apply_Status = :approved
        ');
        $stmtBorrowCount->execute([
            ':equipment_id' => $selectedEquipmentId,
            ':approved' => 'Approved',
        ]);
        $equipmentBorrowCount = (int)$stmtBorrowCount->fetchColumn();

        $stmtHistory = $pdo->prepare('
            SELECT history.*
            FROM (
                SELECT
                    "Borrow" AS History_Type,
                    CONCAT(ba.Borrow_Date, " 00:00:00") AS Sort_Date,
                    u.Name AS Member_Name,
                    ba.Application_ID,
                    ba.Borrow_Date,
                    ba.Due_Date,
                    br.Borrow_ID,
                    br.Actual_Return_Date,
                    br.Record_Status,
                    NULL AS Report_ID,
                    NULL AS Report_Date,
                    NULL AS Fault_Description,
                    NULL AS Fault_Status,
                    NULL AS Maintenance_ID,
                    NULL AS Maintenance_Date,
                    NULL AS Maintenance_Result
                FROM BorrowApplication ba
                JOIN BorrowRecord br
                    ON br.Application_ID = ba.Application_ID
                JOIN Member m
                    ON ba.Member_ID = m.Member_ID
                JOIN `User` u
                    ON m.Member_ID = u.User_ID
                WHERE ba.Equipment_ID = :equipment_id_borrow
                  AND ba.Apply_Status = :approved

                UNION ALL

                SELECT
                    "Fault" AS History_Type,
                    fr.Report_Date AS Sort_Date,
                    u.Name AS Member_Name,
                    ba.Application_ID,
                    ba.Borrow_Date,
                    ba.Due_Date,
                    fr.Borrow_ID,
                    br.Actual_Return_Date,
                    br.Record_Status,
                    fr.Report_ID,
                    fr.Report_Date,
                    fr.Description AS Fault_Description,
                    fr.Fault_Status,
                    mr.Maintenance_ID,
                    mr.Maintenance_Date,
                    mr.Result AS Maintenance_Result
                FROM FaultReport fr
                JOIN Member m
                    ON fr.Member_ID = m.Member_ID
                JOIN `User` u
                    ON m.Member_ID = u.User_ID
                LEFT JOIN BorrowRecord br
                    ON fr.Borrow_ID = br.Borrow_ID
                LEFT JOIN BorrowApplication ba
                    ON br.Application_ID = ba.Application_ID
                LEFT JOIN MaintenanceRecord mr
                    ON mr.Report_ID = fr.Report_ID
                WHERE fr.Equipment_ID = :equipment_id_fault
            ) history
            ORDER BY history.Sort_Date DESC,
                     history.Borrow_ID DESC,
                     history.Report_ID DESC,
                     history.Maintenance_Date DESC,
                     history.Maintenance_ID DESC
        ');
        $stmtHistory->execute([
            ':approved' => 'Approved',
            ':equipment_id_borrow' => $selectedEquipmentId,
            ':equipment_id_fault' => $selectedEquipmentId,
        ]);
        $equipmentHistory = $stmtHistory->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $errors[] = '查無指定設備。';
    }
}

if ($startDate === '' || $endDate === '') {
    $errors[] = '開始日期與結束日期都必填。';
} elseif ($endDate < $startDate) {
    $errors[] = '結束日期不可早於開始日期。';
} else {
    $stmtPeriod = $pdo->prepare('
        SELECT ec.EquipmentCategory_ID,
               ec.Category_Name,
               COUNT(DISTINCT e.Equipment_ID) AS Equipment_Count,
               COUNT(DISTINCT br.Borrow_ID) AS Borrow_Count,
               COUNT(DISTINCT fr.Report_ID) AS Fault_Count,
               COUNT(DISTINCT mr.Maintenance_ID) AS Maintenance_Count
        FROM EquipmentCategory ec
        LEFT JOIN Equipment e
            ON ec.EquipmentCategory_ID = e.EquipmentCategory_ID
        LEFT JOIN BorrowApplication ba
            ON ba.Equipment_ID = e.Equipment_ID
           AND ba.Apply_Status = :approved
           AND ba.Borrow_Date BETWEEN :start_date AND :end_date
        LEFT JOIN BorrowRecord br
            ON br.Application_ID = ba.Application_ID
        LEFT JOIN FaultReport fr
            ON fr.Equipment_ID = e.Equipment_ID
           AND DATE(fr.Report_Date) BETWEEN :start_date2 AND :end_date2
        LEFT JOIN MaintenanceRecord mr
            ON mr.Equipment_ID = e.Equipment_ID
           AND mr.Maintenance_Date BETWEEN :start_date3 AND :end_date3
        GROUP BY ec.EquipmentCategory_ID, ec.Category_Name
        ORDER BY ec.EquipmentCategory_ID ASC
    ');
    $stmtPeriod->execute([
        ':approved' => 'Approved',
        ':start_date' => $startDate,
        ':end_date' => $endDate,
        ':start_date2' => $startDate,
        ':end_date2' => $endDate,
        ':start_date3' => $startDate,
        ':end_date3' => $endDate,
    ]);
    $periodStats = $stmtPeriod->fetchAll(PDO::FETCH_ASSOC);
}

$stmtOverdue = $pdo->query("
    SELECT e.Equipment_Name,
           e.Available_Status,
           ec.Category_Name,
           u.Name AS Member_Name,
           ba.Application_ID,
           ba.Borrow_Date,
           ba.Due_Date,
           br.Borrow_ID,
           br.Actual_Return_Date,
           br.Record_Status,
           DATEDIFF(CURDATE(), ba.Due_Date) AS Overdue_Days
    FROM BorrowRecord br
    JOIN BorrowApplication ba ON br.Application_ID = ba.Application_ID
    JOIN Member m ON ba.Member_ID = m.Member_ID
    JOIN `User` u ON m.Member_ID = u.User_ID
    JOIN Equipment e ON ba.Equipment_ID = e.Equipment_ID
    JOIN EquipmentCategory ec ON e.EquipmentCategory_ID = ec.EquipmentCategory_ID
    WHERE ba.Due_Date < CURDATE()
      AND br.Actual_Return_Date IS NULL
    ORDER BY ba.Due_Date ASC, br.Borrow_ID ASC
");
$overdueRows = $stmtOverdue->fetchAll(PDO::FETCH_ASSOC);

$stmtApprovedMonthly = $pdo->query("
    SELECT mg.Manager_ID,
           u.Name AS Manager_Name,
           COUNT(*) AS Approved_Count
    FROM BorrowApplication ba
    JOIN Manager mg ON ba.Manager_ID = mg.Manager_ID
    JOIN `User` u ON mg.Manager_ID = u.User_ID
    WHERE ba.Apply_Status = 'Approved'
      AND ba.Apply_Date >= DATE_SUB(CURDATE(), INTERVAL 1 MONTH)
    GROUP BY mg.Manager_ID, u.Name
    ORDER BY Approved_Count DESC, mg.Manager_ID ASC
");
$approvedMonthlyRows = $stmtApprovedMonthly->fetchAll(PDO::FETCH_ASSOC);

$stmtNeverBorrowed = $pdo->query("
    SELECT e.Equipment_ID,
           e.Equipment_Name,
           ec.Category_Name,
           e.Location,
           e.Available_Status
    FROM Equipment e
    JOIN EquipmentCategory ec ON e.EquipmentCategory_ID = ec.EquipmentCategory_ID
    WHERE NOT EXISTS (
        SELECT 1
        FROM BorrowApplication ba
        JOIN BorrowRecord br ON br.Application_ID = ba.Application_ID
        WHERE ba.Equipment_ID = e.Equipment_ID
          AND ba.Apply_Status = 'Approved'
    )
    ORDER BY ec.Category_Name ASC, e.Equipment_Name ASC
");
$neverBorrowedRows = $stmtNeverBorrowed->fetchAll(PDO::FETCH_ASSOC);

$stmtFaultNoMaintenance = $pdo->query("
    SELECT fr.Report_ID,
           u.Name AS Member_Name,
           e.Equipment_Name,
           ec.Category_Name,
           fr.Report_Date,
           fr.Description,
           fr.Fault_Status
    FROM FaultReport fr
    JOIN Member m ON fr.Member_ID = m.Member_ID
    JOIN `User` u ON m.Member_ID = u.User_ID
    JOIN Equipment e ON fr.Equipment_ID = e.Equipment_ID
    JOIN EquipmentCategory ec ON e.EquipmentCategory_ID = ec.EquipmentCategory_ID
    WHERE NOT EXISTS (
        SELECT 1
        FROM MaintenanceRecord mr
        WHERE mr.Report_ID = fr.Report_ID
    )
    ORDER BY fr.Report_Date ASC, fr.Report_ID ASC
");
$faultNoMaintenanceRows = $stmtFaultNoMaintenance->fetchAll(PDO::FETCH_ASSOC);

$stmtAvailableByCategory = $pdo->query("
    SELECT ec.EquipmentCategory_ID,
           ec.Category_Name,
           COUNT(e.Equipment_ID) AS Available_Count
    FROM EquipmentCategory ec
    LEFT JOIN Equipment e
        ON ec.EquipmentCategory_ID = e.EquipmentCategory_ID
       AND e.Available_Status = 'Available'
    GROUP BY ec.EquipmentCategory_ID, ec.Category_Name
    ORDER BY Available_Count DESC, ec.Category_Name ASC
");
$availableByCategoryRows = $stmtAvailableByCategory->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/includes/header.php';
?>

<div class="container mt-4">
    <h1 class="mb-4">統計查詢</h1>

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
        <div class="card-header fw-bold"><h2 class="h5 mb-0">統計區塊 1：查詢某設備之使用與維護歷程</h2></div>
        <div class="card-body">
            <form method="get" class="row g-2 align-items-end mb-3">
                <div class="col-md-8">
                    <label for="equipment_id" class="form-label">選擇設備</label>
                    <select id="equipment_id" name="equipment_id" class="form-select">
                        <option value="0">-- 請選擇設備 --</option>
                        <?php foreach ($equipmentOptions as $equipment): ?>
                            <option value="<?= (int)$equipment['Equipment_ID'] ?>"
                                <?= $selectedEquipmentId === (int)$equipment['Equipment_ID'] ? 'selected' : '' ?>>
                                #<?= (int)$equipment['Equipment_ID'] ?>｜<?= h($equipment['Category_Name']) ?>｜<?= h($equipment['Equipment_Name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <input type="hidden" name="start_date" value="<?= h($startDate) ?>">
                    <input type="hidden" name="end_date" value="<?= h($endDate) ?>">
                    <button type="submit" class="btn btn-primary w-100">查詢歷程</button>
                </div>
            </form>

            <?php if ($selectedEquipment): ?>
                <div class="alert alert-secondary">
                    Equipment_ID：<strong><?= (int)$selectedEquipment['Equipment_ID'] ?></strong>，
                    設備名稱：<strong><?= h($selectedEquipment['Equipment_Name']) ?></strong>，
                    類型：<?= h($selectedEquipment['Category_Name']) ?>，
                    目前狀態：<?= h($equipmentStatusLabel[$selectedEquipment['Available_Status']] ?? $selectedEquipment['Available_Status']) ?>，
                    借用次數：<strong><?= $equipmentBorrowCount ?></strong>
                </div>

                <?php if (empty($equipmentHistory)): ?>
                    <div class="alert alert-info mb-0">此設備目前沒有借用、故障或維修歷程。</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th>歷程類型</th>
                                    <th>借用人 / 回報會員</th>
                                    <th>借用紀錄編號</th>
                                    <th>借用日期</th>
                                    <th>預定歸還日</th>
                                    <th>實際歸還日</th>
                                    <th>處理狀態</th>
                                    <th>故障回報描述</th>
                                    <th>維修日期</th>
                                    <th>維修結果</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($equipmentHistory as $row): ?>
                                    <tr>
                                        <td><?= $row['History_Type'] === 'Borrow' ? '借用' : '故障 / 維修' ?></td>
                                        <td><?= h($row['Member_Name'] ?? '無') ?></td>
                                        <td><?= $row['Borrow_ID'] === null ? '無' : (int)$row['Borrow_ID'] ?></td>
                                        <td><?= h($row['Borrow_Date'] ?? '無') ?></td>
                                        <td><?= h($row['Due_Date'] ?? '無') ?></td>
                                        <td><?= h($row['Actual_Return_Date'] ?? '尚未歸還') ?></td>
                                        <td><?= h($faultStatusLabel[$row['Fault_Status'] ?? ''] ?? ($row['Fault_Status'] ?? '無')) ?></td>
                                        <td>
                                            <?php if ($row['Report_ID'] === null): ?>
                                                <span class="text-muted">無</span>
                                            <?php else: ?>
                                                #<?= (int)$row['Report_ID'] ?><br>
                                                <?= nl2br(h($row['Fault_Description'])) ?>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= h($row['Maintenance_Date'] ?? '無') ?></td>
                                        <td><?= $row['Maintenance_Result'] === null ? '<span class="text-muted">無</span>' : nl2br(h($row['Maintenance_Result'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="alert alert-info mb-0">請先選擇一台設備查詢。</div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header fw-bold"><h2 class="h5 mb-0">統計區塊 2：目前逾期未歸還設備清單</h2></div>
        <div class="card-body">
            <?php if (empty($overdueRows)): ?>
                <div class="alert alert-success mb-0">目前沒有逾期未歸還的設備。</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>設備名稱</th>
                                <th>設備狀態</th>
                                <th>類型</th>
                                <th>會員姓名</th>
                                <th>申請編號</th>
                                <th>借用紀錄編號</th>
                                <th>借用日期</th>
                                <th>預定歸還日</th>
                                <th>實際歸還日</th>
                                <th>借用狀態</th>
                                <th>逾期天數</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($overdueRows as $row): ?>
                                <tr>
                                    <td><?= h($row['Equipment_Name']) ?></td>
                                    <td><?= h($equipmentStatusLabel[$row['Available_Status']] ?? $row['Available_Status']) ?></td>
                                    <td><?= h($row['Category_Name']) ?></td>
                                    <td><?= h($row['Member_Name']) ?></td>
                                    <td><?= (int)$row['Application_ID'] ?></td>
                                    <td><?= (int)$row['Borrow_ID'] ?></td>
                                    <td><?= h($row['Borrow_Date']) ?></td>
                                    <td><?= h($row['Due_Date']) ?></td>
                                    <td><?= $row['Actual_Return_Date'] === null ? '尚未歸還' : h($row['Actual_Return_Date']) ?></td>
                                    <td><?= h($borrowStatusLabel[$row['Record_Status']] ?? $row['Record_Status']) ?></td>
                                    <td><span class="badge bg-danger"><?= (int)$row['Overdue_Days'] ?> 天</span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header fw-bold"><h2 class="h5 mb-0">統計區塊 3：各類型設備於指定期間內之使用率與故障率</h2></div>
        <div class="card-body">
            <form method="get" class="row g-2 align-items-end mb-3">
                <input type="hidden" name="equipment_id" value="<?= (int)$selectedEquipmentId ?>">
                <div class="col-md-5">
                    <label for="start_date" class="form-label">開始日期</label>
                    <input type="date" id="start_date" name="start_date" class="form-control" value="<?= h($startDate) ?>" required>
                </div>
                <div class="col-md-5">
                    <label for="end_date" class="form-label">結束日期</label>
                    <input type="date" id="end_date" name="end_date" class="form-control" value="<?= h($endDate) ?>" required>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">統計</button>
                </div>
            </form>

            <?php if (!empty($periodStats)): ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>設備類型名稱</th>
                                <th>設備總數</th>
                                <th>借用次數</th>
                                <th>使用率</th>
                                <th>故障回報次數</th>
                                <th>維修次數</th>
                                <th>故障/維修次數</th>
                                <th>故障率</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($periodStats as $row): ?>
                                <?php
                                $equipmentCount = (int)$row['Equipment_Count'];
                                $borrowCount = (int)$row['Borrow_Count'];
                                $faultCount = (int)$row['Fault_Count'];
                                $maintenanceCount = (int)$row['Maintenance_Count'];
                                $faultOrMaintenanceCount = $faultCount + $maintenanceCount;
                                $usageRate = $equipmentCount > 0 ? $borrowCount / $equipmentCount : 0;
                                $faultRate = $borrowCount > 0 ? $faultOrMaintenanceCount / $borrowCount : 0;
                                ?>
                                <tr>
                                    <td><?= h($row['Category_Name']) ?></td>
                                    <td><?= $equipmentCount ?></td>
                                    <td><?= $borrowCount ?></td>
                                    <td><?= number_format($usageRate * 100, 2) ?>%</td>
                                    <td><?= $faultCount ?></td>
                                    <td><?= $maintenanceCount ?></td>
                                    <td><?= $faultOrMaintenanceCount ?></td>
                                    <td><?= number_format($faultRate * 100, 2) ?>%</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header fw-bold"><h2 class="h5 mb-0">統計區塊 4：近一個月內提出，且目前已核准的借用申請數量</h2></div>
        <div class="card-body">
            <?php if (empty($approvedMonthlyRows)): ?>
                <div class="alert alert-info mb-0">近一個月沒有已核准申請。</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>管理者編號</th>
                                <th>管理者姓名</th>
                                <th>核准件數</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($approvedMonthlyRows as $row): ?>
                                <tr>
                                    <td><?= (int)$row['Manager_ID'] ?></td>
                                    <td><?= h($row['Manager_Name']) ?></td>
                                    <td><?= (int)$row['Approved_Count'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header fw-bold"><h2 class="h5 mb-0">統計區塊 5：從未被借用過的設備清單</h2></div>
        <div class="card-body">
            <?php if (empty($neverBorrowedRows)): ?>
                <div class="alert alert-info mb-0">目前沒有從未被借用過的設備。</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>設備編號</th>
                                <th>設備名稱</th>
                                <th>設備類型</th>
                                <th>位置</th>
                                <th>設備狀態</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($neverBorrowedRows as $row): ?>
                                <tr>
                                    <td><?= (int)$row['Equipment_ID'] ?></td>
                                    <td><?= h($row['Equipment_Name']) ?></td>
                                    <td><?= h($row['Category_Name']) ?></td>
                                    <td><?= h($row['Location']) ?></td>
                                    <td><?= h($equipmentStatusLabel[$row['Available_Status']] ?? $row['Available_Status']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header fw-bold"><h2 class="h5 mb-0">統計區塊 6：有故障回報但尚未建立維修紀錄的設備異常案件</h2></div>
        <div class="card-body">
            <?php if (empty($faultNoMaintenanceRows)): ?>
                <div class="alert alert-success mb-0">目前沒有尚未建立維修紀錄的故障回報。</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>異常回報編號</th>
                                <th>回報會員</th>
                                <th>設備名稱</th>
                                <th>設備類型</th>
                                <th>回報日期</th>
                                <th>異常描述</th>
                                <th>處理狀態</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($faultNoMaintenanceRows as $row): ?>
                                <tr>
                                    <td><?= (int)$row['Report_ID'] ?></td>
                                    <td><?= h($row['Member_Name']) ?></td>
                                    <td><?= h($row['Equipment_Name']) ?></td>
                                    <td><?= h($row['Category_Name']) ?></td>
                                    <td><?= h($row['Report_Date']) ?></td>
                                    <td><?= nl2br(h($row['Description'])) ?></td>
                                    <td><?= h($faultStatusLabel[$row['Fault_Status']] ?? $row['Fault_Status']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header fw-bold"><h2 class="h5 mb-0">統計區塊 7：各設備類型目前可借用設備數量</h2></div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>設備類型編號</th>
                            <th>設備類型名稱</th>
                            <th>目前可借用設備數量</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($availableByCategoryRows as $row): ?>
                            <tr>
                                <td><?= (int)$row['EquipmentCategory_ID'] ?></td>
                                <td><?= h($row['Category_Name']) ?></td>
                                <td><?= (int)$row['Available_Count'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
