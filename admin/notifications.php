<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';
requireAdmin();

$statusMessage = '';
$statusError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $action = (string) ($_POST['notification_action'] ?? '');
        if ($action === 'mark_read') {
            $notificationId = (int) ($_POST['notification_id'] ?? 0);
            if ($notificationId <= 0) {
                throw new InvalidArgumentException('التنبيه المحدد غير صحيح.');
            }
            markStockNotificationRead($notificationId);
            $statusMessage = 'تم تحديد التنبيه كمقروء.';
        } elseif ($action === 'mark_all_read') {
            markAllStockNotificationsRead();
            $statusMessage = 'تم تحديد جميع التنبيهات كمقروءة.';
        } else {
            throw new InvalidArgumentException('الإجراء المطلوب غير معروف.');
        }
    } catch (Throwable $e) {
        $statusError = $e->getMessage();
    }
}

$notifications = getStockNotifications();
$unreadCount = getUnreadStockNotificationCount();
$siteTitle = 'تنبيهات المخزون | Youyou Shop';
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
    <?php include __DIR__ . '/../includes/admin-header.php'; ?>
    <main class="admin-main">
        <div class="container admin-shell">
            <div class="panel">
                <div class="panel-header">
                    <h1>تنبيهات نفاد المخزون</h1>
                    <?php if ($unreadCount > 0): ?>
                        <form method="post">
                            <?= csrfField() ?>
                            <input type="hidden" name="notification_action" value="mark_all_read">
                            <button class="btn btn-secondary" type="submit">تحديد الكل كمقروء</button>
                        </form>
                    <?php endif; ?>
                </div>
                <?php if ($statusMessage !== ''): ?><div class="alert alert-success"><?= e($statusMessage) ?></div><?php endif; ?>
                <?php if ($statusError !== ''): ?><div class="alert alert-error"><?= e($statusError) ?></div><?php endif; ?>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>المنتج</th><th>التاريخ والوقت</th><th>الحالة</th><th>الإجراء</th></tr></thead>
                        <tbody>
                            <?php foreach ($notifications as $notification): ?>
                                <tr class="<?= $notification['read_at'] === null ? 'unread-notification' : '' ?>">
                                    <td><?= e($notification['product_name']) ?></td>
                                    <td><?= e($notification['created_at']) ?></td>
                                    <td><?= $notification['read_at'] === null ? 'غير مقروء' : 'مقروء' ?></td>
                                    <td>
                                        <?php if ($notification['read_at'] === null): ?>
                                            <form method="post">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="notification_action" value="mark_read">
                                                <input type="hidden" name="notification_id" value="<?= (int) $notification['id'] ?>">
                                                <button class="btn btn-secondary" type="submit">تحديد كمقروء</button>
                                            </form>
                                        <?php else: ?>-<?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if ($notifications === []): ?><tr><td colspan="4">لا توجد تنبيهات حتى الآن.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
