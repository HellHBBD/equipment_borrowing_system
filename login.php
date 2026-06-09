<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (isset($_SESSION['user_id'], $_SESSION['role'])) {
    if ($_SESSION['role'] === 'member') {
        header('Location: member_dashboard.php');
        exit;
    }

    if ($_SESSION['role'] === 'manager') {
        header('Location: manager_dashboard.php');
        exit;
    }
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $account = trim((string)($_POST['account'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($account === '' || $password === '') {
        $error = '請輸入帳號與密碼。';
    } else {
        $stmt = $pdo->prepare('SELECT User_ID, Name, Account, Password FROM `User` WHERE Account = :account LIMIT 1');
        $stmt->execute([':account' => $account]);
        $user = $stmt->fetch();

        if ($user === false || $user['Password'] !== $password) {
            $error = '帳號或密碼錯誤。';
        } else {
            $memberStmt = $pdo->prepare('SELECT Member_ID FROM Member WHERE Member_ID = :user_id LIMIT 1');
            $memberStmt->execute([':user_id' => $user['User_ID']]);
            $member = $memberStmt->fetch();

            $managerStmt = $pdo->prepare('SELECT Manager_ID FROM Manager WHERE Manager_ID = :user_id LIMIT 1');
            $managerStmt->execute([':user_id' => $user['User_ID']]);
            $manager = $managerStmt->fetch();

            if ($member === false && $manager === false) {
                $error = '此帳號尚未被指派為會員或管理者。';
            } else {
                $_SESSION['user_id'] = (int)$user['User_ID'];
                $_SESSION['name'] = (string)$user['Name'];
                $_SESSION['role'] = $member !== false ? 'member' : 'manager';

                if ($_SESSION['role'] === 'member') {
                    header('Location: member_dashboard.php');
                    exit;
                }

                header('Location: manager_dashboard.php');
                exit;
            }
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<h1>登入</h1>

<?php if ($error !== ''): ?>
    <p class="error"><?= e($error) ?></p>
<?php endif; ?>

<form method="post" action="login.php">
    <label for="account">帳號</label><br>
    <input id="account" name="account" type="text" required><br><br>

    <label for="password">密碼</label><br>
    <input id="password" name="password" type="password" required><br><br>

    <button type="submit">登入</button>
</form>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
