<?php

declare(strict_types=1);

$adminPage = basename((string) ($_SERVER['PHP_SELF'] ?? ''));
$adminActivePage = match ($adminPage) {
    'products.php' => 'products',
    'orders.php' => 'orders',
    'inventory.php' => 'inventory',
    'purchases.php' => 'purchases',
    'suppliers.php' => 'suppliers',
    'reports.php' => 'reports',
    'notifications.php' => 'notifications',
    default => 'home',
};
$adminUnreadNotifications = getUnreadStockNotificationCount();
$adminNavItems = [
    'home' => ['الرئيسية', 'admin/index.php'],
    'products' => ['المنتجات', 'admin/products.php'],
    'orders' => ['الطلبات', 'admin/orders.php'],
    'inventory' => ['المخزون', 'admin/inventory.php'],
    'purchases' => ['المشتريات', 'admin/purchases.php'],
    'suppliers' => ['الموردون', 'admin/suppliers.php'],
    'reports' => ['التقارير', 'admin/reports.php'],
];
?>
<header class="admin-navigation">
    <div class="admin-navigation-inner">
        <a class="admin-navigation-brand" href="<?= e(urlFor('admin/index.php')) ?>">Youyou Shop</a>
        <button class="admin-menu-toggle" type="button" aria-expanded="false" aria-controls="admin-navigation-links">
            <span class="admin-menu-toggle-icon" aria-hidden="true">☰</span>
            <span>القائمة</span>
        </button>
        <nav class="admin-navigation-links" id="admin-navigation-links" aria-label="القائمة الإدارية">
            <?php foreach ($adminNavItems as $key => [$label, $path]): ?>
                <a class="admin-navigation-link<?= $adminActivePage === $key ? ' is-active' : '' ?>"
                   href="<?= e(urlFor($path)) ?>"
                   <?= $adminActivePage === $key ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
            <a class="admin-navigation-link admin-notifications-link<?= $adminActivePage === 'notifications' ? ' is-active' : '' ?>"
               href="<?= e(urlFor('admin/notifications.php')) ?>"
               aria-label="تنبيهات نفاد المخزون<?= $adminUnreadNotifications > 0 ? '، ' . $adminUnreadNotifications . ' غير مقروء' : '' ?>"
               <?= $adminActivePage === 'notifications' ? 'aria-current="page"' : '' ?>>
                <span aria-hidden="true">🔔</span>
                <?php if ($adminUnreadNotifications > 0): ?><span class="notification-count"><?= $adminUnreadNotifications ?></span><?php endif; ?>
            </a>
            <a class="admin-navigation-link admin-logout-link" href="<?= e(urlFor('admin/login.php?logout=1')) ?>">تسجيل الخروج</a>
        </nav>
    </div>
</header>
<script>
    (() => {
        const toggle = document.querySelector('.admin-menu-toggle');
        const navigation = document.querySelector('.admin-navigation-links');
        if (!toggle || !navigation) {
            return;
        }
        toggle.addEventListener('click', () => {
            const expanded = toggle.getAttribute('aria-expanded') === 'true';
            toggle.setAttribute('aria-expanded', String(!expanded));
            navigation.classList.toggle('is-open', !expanded);
        });
        navigation.querySelectorAll('a').forEach((link) => {
            link.addEventListener('click', () => {
                toggle.setAttribute('aria-expanded', 'false');
                navigation.classList.remove('is-open');
            });
        });
    })();
</script>
