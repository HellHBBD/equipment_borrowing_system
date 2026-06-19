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

function countValue(PDO $pdo, string $sql, array $params = []): int
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

$stats = [
    'pending_applications' => countValue($pdo, "
        SELECT COUNT(*)
        FROM BorrowApplication
        WHERE Apply_Status = 'Pending'
    "),
    'currently_borrowed' => countValue($pdo, "
        SELECT COUNT(*)
        FROM BorrowRecord br
        JOIN BorrowApplication ba ON br.Application_ID = ba.Application_ID
        WHERE br.Actual_Return_Date IS NULL
          AND ba.Apply_Status = 'Approved'
          AND ba.Due_Date >= CURDATE()
    "),
    'overdue_not_returned' => countValue($pdo, "
        SELECT COUNT(*)
        FROM BorrowRecord br
        JOIN BorrowApplication ba ON br.Application_ID = ba.Application_ID
        WHERE ba.Due_Date < CURDATE()
          AND br.Actual_Return_Date IS NULL
    "),
    'open_fault_reports' => countValue($pdo, "
        SELECT COUNT(*)
        FROM FaultReport
        WHERE Fault_Status = 'Open'
    "),
    'maintenance_equipment' => countValue($pdo, "
        SELECT COUNT(*)
        FROM Equipment
        WHERE Available_Status = 'Maintenance'
    "),
    'maintenance_records' => countValue($pdo, "
        SELECT COUNT(*)
        FROM MaintenanceRecord
    "),
    'available_equipment' => countValue($pdo, "
        SELECT COUNT(*)
        FROM Equipment
        WHERE Available_Status = 'Available'
    "),
];

$stmtPending = $pdo->query("
    SELECT ba.Application_ID,
           u.Name AS Member_Name,
           e.Equipment_Name,
           ba.Apply_Date,
           ba.Borrow_Date,
           ba.Due_Date,
           ba.Purpose
    FROM BorrowApplication ba
    JOIN Member m ON ba.Member_ID = m.Member_ID
    JOIN `User` u ON m.Member_ID = u.User_ID
    JOIN Equipment e ON ba.Equipment_ID = e.Equipment_ID
    WHERE ba.Apply_Status = 'Pending'
    ORDER BY ba.Apply_Date ASC, ba.Application_ID ASC
    LIMIT 5
");
$pendingApplications = $stmtPending->fetchAll(PDO::FETCH_ASSOC);

$stmtOverdue = $pdo->query("
    SELECT br.Borrow_ID,
           ba.Application_ID,
           u.Name AS Member_Name,
           e.Equipment_Name,
           ba.Borrow_Date,
           ba.Due_Date,
           DATEDIFF(CURDATE(), ba.Due_Date) AS Overdue_Days
    FROM BorrowRecord br
    JOIN BorrowApplication ba ON br.Application_ID = ba.Application_ID
    JOIN Member m ON ba.Member_ID = m.Member_ID
    JOIN `User` u ON m.Member_ID = u.User_ID
    JOIN Equipment e ON ba.Equipment_ID = e.Equipment_ID
    WHERE ba.Due_Date < CURDATE()
      AND br.Actual_Return_Date IS NULL
    ORDER BY ba.Due_Date ASC, br.Borrow_ID ASC
    LIMIT 5
");
$overdueRecords = $stmtOverdue->fetchAll(PDO::FETCH_ASSOC);

$stmtFaults = $pdo->query("
    SELECT fr.Report_ID,
           u.Name AS Member_Name,
           e.Equipment_Name,
           fr.Report_Date,
           fr.Description
    FROM FaultReport fr
    JOIN Member m ON fr.Member_ID = m.Member_ID
    JOIN `User` u ON m.Member_ID = u.User_ID
    JOIN Equipment e ON fr.Equipment_ID = e.Equipment_ID
    WHERE fr.Fault_Status = 'Open'
    ORDER BY fr.Report_Date ASC, fr.Report_ID ASC
");
$openFaults = $stmtFaults->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/includes/header.php';
?>

<div class="container mt-4">
    <h1 class="mb-4">管理者首頁</h1>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg">
            <div class="card text-center border-warning h-100">
                <div class="card-body">
                    <div class="fs-2 fw-bold text-warning"><?= $stats['pending_applications'] ?></div>
                    <div class="text-muted">待審核申請數</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg">
            <div class="card text-center border-primary h-100">
                <div class="card-body">
                    <div class="fs-2 fw-bold text-primary"><?= $stats['currently_borrowed'] ?></div>
                    <div class="text-muted">目前借用中數量</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg">
            <div class="card text-center border-danger h-100">
                <div class="card-body">
                    <div class="fs-2 fw-bold text-danger"><?= $stats['overdue_not_returned'] ?></div>
                    <div class="text-muted">逾期未歸還數量</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg">
            <div class="card text-center border-danger h-100">
                <div class="card-body">
                    <div class="fs-2 fw-bold text-danger"><?= $stats['open_fault_reports'] ?></div>
                    <div class="text-muted">未處理故障回報數量</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg">
            <div class="card text-center border-info h-100">
                <div class="card-body">
                    <div class="fs-2 fw-bold text-info"><?= $stats['maintenance_equipment'] ?></div>
                    <div class="text-muted">維修中設備數量</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg">
            <div class="card text-center border-secondary h-100">
                <div class="card-body">
                    <div class="fs-2 fw-bold text-secondary"><?= $stats['maintenance_records'] ?></div>
                    <div class="text-muted">維修紀錄數</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg">
            <div class="card text-center border-success h-100">
                <div class="card-body">
                    <div class="fs-2 fw-bold text-success"><?= $stats['available_equipment'] ?></div>
                    <div class="text-muted">可借設備數</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header bg-warning fw-bold"><h2 class="h5 mb-0">最近待審核申請</h2></div>
                <div class="card-body">
                    <?php if (empty($pendingApplications)): ?>
                        <div class="alert alert-success mb-0">目前沒有待審核申請。</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>#</th>
                                        <th>申請人</th>
                                        <th>設備</th>
                                        <th>借用日</th>
                                        <th>歸還日</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pendingApplications as $row): ?>
                                        <tr>
                                            <td><?= (int)$row['Application_ID'] ?></td>
                                            <td><?= h($row['Member_Name']) ?></td>
                                            <td><?= h($row['Equipment_Name']) ?></td>
                                            <td><?= h($row['Borrow_Date']) ?></td>
                                            <td><?= h($row['Due_Date']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <a href="manager_application_review.php" class="btn btn-sm btn-outline-primary mt-3">前往審核</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header bg-danger text-white fw-bold"><h2 class="h5 mb-0">逾期未歸還</h2></div>
                <div class="card-body">
                    <?php if (empty($overdueRecords)): ?>
                        <div class="alert alert-success mb-0">目前沒有逾期未歸還紀錄。</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>借用紀錄編號</th>
                                        <th>會員</th>
                                        <th>設備</th>
                                        <th>到期日</th>
                                        <th>逾期天數</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($overdueRecords as $row): ?>
                                        <tr>
                                            <td><?= (int)$row['Borrow_ID'] ?></td>
                                            <td><?= h($row['Member_Name']) ?></td>
                                            <td><?= h($row['Equipment_Name']) ?></td>
                                            <td><?= h($row['Due_Date']) ?></td>
                                            <td><span class="badge bg-danger"><?= (int)$row['Overdue_Days'] ?> 天</span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <a href="manager_borrow_manage.php" class="btn btn-sm btn-outline-primary mt-3">前往借出歸還管理</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="card">
                <div class="card-header bg-secondary text-white fw-bold"><h2 class="h5 mb-0">未處理故障回報</h2></div>
                <div class="card-body">
                    <?php if (empty($openFaults)): ?>
                        <div class="alert alert-success mb-0">目前沒有未處理故障回報。</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>異常回報編號</th>
                                        <th>回報會員</th>
                                        <th>設備</th>
                                        <th>回報日期</th>
                                        <th>描述</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($openFaults as $row): ?>
                                        <tr>
                                            <td><?= (int)$row['Report_ID'] ?></td>
                                            <td><?= h($row['Member_Name']) ?></td>
                                            <td><?= h($row['Equipment_Name']) ?></td>
                                            <td><?= h($row['Report_Date']) ?></td>
                                            <td><?= nl2br(h($row['Description'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <a href="manager_maintenance_manage.php" class="btn btn-sm btn-outline-primary mt-3">前往維修管理</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
