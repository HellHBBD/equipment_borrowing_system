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
$success = '';
$editCategory = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $categoryName = trim((string)($_POST['category_name'] ?? ''));

    if ($categoryName === '') {
        $errors[] = '類型名稱不可空白。';
    } elseif (mb_strlen($categoryName, 'UTF-8') > 50) {
        $errors[] = '類型名稱不可超過 50 個字。';
    }

    if (empty($errors)) {
        try {
            if ($action === 'add') {
                $stmt = $pdo->prepare('
                    INSERT INTO EquipmentCategory (Category_Name)
                    VALUES (:category_name)
                ');
                $stmt->execute([':category_name' => $categoryName]);
                $success = '新增設備類型成功。';
            } elseif ($action === 'update') {
                $categoryId = (int)($_POST['category_id'] ?? 0);
                if ($categoryId <= 0) {
                    $errors[] = '找不到要修改的類型。';
                } else {
                    $stmt = $pdo->prepare('
                        UPDATE EquipmentCategory
                        SET Category_Name = :category_name
                        WHERE EquipmentCategory_ID = :category_id
                    ');
                    $stmt->execute([
                        ':category_name' => $categoryName,
                        ':category_id' => $categoryId,
                    ]);
                    $success = '修改設備類型成功。';
                }
            } else {
                $errors[] = '不支援的操作。';
            }
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $errors[] = '類型名稱已存在，請使用其他名稱。';
            } else {
                $errors[] = '資料庫操作失敗：' . $e->getMessage();
            }
        }
    }
}

$editId = (int)($_GET['edit_id'] ?? 0);
if ($editId > 0) {
    $stmtEdit = $pdo->prepare('
        SELECT EquipmentCategory_ID, Category_Name
        FROM EquipmentCategory
        WHERE EquipmentCategory_ID = :id
    ');
    $stmtEdit->execute([':id' => $editId]);
    $editCategory = $stmtEdit->fetch(PDO::FETCH_ASSOC) ?: null;
}

$stmtCategories = $pdo->query('
    SELECT ec.EquipmentCategory_ID,
           ec.Category_Name,
           COUNT(e.Equipment_ID) AS Equipment_Count
    FROM EquipmentCategory ec
    LEFT JOIN Equipment e
        ON ec.EquipmentCategory_ID = e.EquipmentCategory_ID
    GROUP BY ec.EquipmentCategory_ID, ec.Category_Name
    ORDER BY ec.EquipmentCategory_ID ASC
');
$categories = $stmtCategories->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/includes/header.php';
?>

<div class="container mt-4">
    <h1 class="mb-4">設備類型管理</h1>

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
            <?= $editCategory ? '修改類型名稱' : '新增類型' ?>
        </div>
        <div class="card-body">
            <form method="post" class="row g-3 align-items-end">
                <input type="hidden" name="action" value="<?= $editCategory ? 'update' : 'add' ?>">
                <?php if ($editCategory): ?>
                    <input type="hidden" name="category_id" value="<?= (int)$editCategory['EquipmentCategory_ID'] ?>">
                <?php endif; ?>

                <div class="col-md-8">
                    <label for="category_name" class="form-label">類型名稱 <span class="text-danger">*</span></label>
                    <input type="text" id="category_name" name="category_name"
                           class="form-control" maxlength="50" required
                           value="<?= h($_POST['category_name'] ?? ($editCategory['Category_Name'] ?? '')) ?>">
                </div>
                <div class="col-md-4 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <?= $editCategory ? '儲存修改' : '新增類型' ?>
                    </button>
                    <?php if ($editCategory): ?>
                        <a href="manager_category_manage.php" class="btn btn-outline-secondary">取消修改</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header fw-bold">類型列表</div>
        <div class="card-body">
            <?php if (empty($categories)): ?>
                <div class="alert alert-info mb-0">目前尚無設備類型。</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0">
                        <thead class="table-dark">
                            <tr>
                                <th>ID</th>
                                <th>類型名稱</th>
                                <th>設備數量</th>
                                <th>操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($categories as $category): ?>
                                <tr>
                                    <td><?= (int)$category['EquipmentCategory_ID'] ?></td>
                                    <td><?= h($category['Category_Name']) ?></td>
                                    <td><?= (int)$category['Equipment_Count'] ?></td>
                                    <td>
                                        <a class="btn btn-sm btn-outline-primary"
                                           href="manager_category_manage.php?edit_id=<?= (int)$category['EquipmentCategory_ID'] ?>">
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

    <div class="alert alert-secondary mt-3 mb-0">
        提醒：此頁面不提供刪除功能，避免因外鍵限制造成刪除錯誤。
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
