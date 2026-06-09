<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$role = $_SESSION['role'] ?? null;
?>

<nav>
    <a href="index.php">首頁</a>

    <?php if ($role === 'member'): ?>
        <a href="member_dashboard.php">會員首頁</a>
        <a href="member_equipment_list.php">設備清單</a>
        <a href="member_applications.php">我的申請</a>
        <a href="member_borrow_records.php">借用紀錄</a>
        <a href="member_fault_report.php">異常回報</a>
        <a href="logout.php">登出</a>
    <?php elseif ($role === 'manager'): ?>
        <a href="manager_dashboard.php">管理者首頁</a>
        <a href="manager_category_manage.php">類型管理</a>
        <a href="manager_equipment_manage.php">設備管理</a>
        <a href="manager_application_review.php">申請審核</a>
        <a href="manager_borrow_manage.php">借出歸還</a>
        <a href="manager_maintenance_manage.php">維修管理</a>
        <a href="manager_statistics.php">統計查詢</a>
        <a href="logout.php">登出</a>
    <?php else: ?>
        <a href="login.php">登入</a>
    <?php endif; ?>
</nav>
