<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

if (isset($_GET['logout'])) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $_SESSION = [];
    session_destroy();
    redirect('admin/login.php');
}

$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $login = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($login === '' || $password === '') {
            throw new InvalidArgumentException('يرجى إدخال اسم المستخدم وكلمة المرور.');
        }

        $stmt = db()->prepare('SELECT * FROM users WHERE (username = :username OR email = :email) AND status = "active" LIMIT 1');
        $stmt->execute([':username' => $login, ':email' => $login]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            throw new InvalidArgumentException('بيانات الدخول غير صحيحة.');
        }

        $_SESSION['admin_id'] = (int) $user['id'];
        $_SESSION['admin_name'] = $user['full_name'];
        redirect('admin/index.php');
    } catch (Throwable $e) {
        $loginError = $e->getMessage();
    }
}

$siteTitle = 'تسجيل الدخول | لوحة التحكم';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($siteTitle) ?></title>
    <link rel="stylesheet" href="<?= e(assetUrl('css/style.css')) ?>?v=20261120084635">
</head>
<body class="admin-body">
    <main class="admin-login-shell">
        <div class="admin-login-box">
            <div class="admin-brand">Youyou Shop</div>
            <h1>تسجيل الدخول</h1>
            <?php if ($loginError !== ''): ?>
                <div class="alert alert-error"><?= e($loginError) ?></div>
            <?php endif; ?>
            <form method="post" class="admin-form">
                <?= csrfField() ?>
                <label>
                    <span>اسم المستخدم أو البريد الإلكتروني</span>
                    <input type="text" name="username" required>
                </label>
                <label>
                    <span>كلمة المرور</span>
                    <input type="password" name="password" required>
                </label>
                <button class="btn btn-primary full" type="submit">login</button>
            </form>
            <div class="admin-login-back">
                <a href="<?= e(urlFor()) ?>">العودة إلى المتجر</a>
            </div>
        </div>
    </main>
</body>
</html>
