<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';
requireAdmin();

$statusMessage = '';
$statusError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_order_outcome'])) {
    try {
        verifyCsrf();
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $outcome = (string) ($_POST['outcome'] ?? '');
        if ($orderId <= 0 || !in_array($outcome, ['sold', 'rejected'], true)) {
            throw new InvalidArgumentException('بيانات تحديث الطلب غير صحيحة.');
        }
        $pdo = db();
        $pdo->beginTransaction();
        updateOrderOutcome($pdo, $orderId, $outcome, isset($_SESSION['admin_id']) ? (int) $_SESSION['admin_id'] : null);
        $pdo->commit();
        $statusMessage = $outcome === 'sold'
            ? 'تم تسجيل الطلب كمباع وتحديث المخزون.'
            : 'تم تسجيل الطلب كمرفوض وتحرير المخزون المحجوز.';
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $statusError = $e->getMessage();
    }
}

$stats = getDashboardStats();
$searchTerm = trim((string) ($_GET['q'] ?? ''));
$searchResults = [];
$outOfStockProducts = getOutOfStockProducts();
if ($searchTerm !== '') {
    $normalizedSearchTerm = '%' . normalizeArabicSearchTerm($searchTerm) . '%';
    $searchStmt = db()->prepare(
        'SELECT results.* FROM (
            SELECT o.id AS order_id, o.order_reference, oi.product_name, oi.sku, p.id AS product_id,
                o.created_at AS result_date, oi.quantity, COALESCE(ib.stock_added, 0) AS initial_quantity,
                COALESCE(ib.available_stock, 0) AS available_quantity,
                CASE WHEN COALESCE(oi.product_category_slug, cat.slug) = "accessories" THEN ""
                    ELSE COALESCE(NULLIF(s.name_ar, ""), NULLIF(s.name_en, ""), oi.size_name, "-") END AS size_name
            FROM orders o
            JOIN order_items oi ON oi.order_id = o.id
            LEFT JOIN product_variants pv ON pv.id = oi.variant_id
            LEFT JOIN products p ON p.id = pv.product_id
            LEFT JOIN categories cat ON cat.id = p.category_id
            LEFT JOIN inventory_balances ib ON ib.variant_id = pv.id
            LEFT JOIN sizes s ON s.id = pv.size_id
            WHERE LOWER(o.order_reference) LIKE :reference_term OR ' . arabicSearchSqlExpression('oi.product_name') . ' LIKE :order_product_term
                OR ' . arabicSearchSqlExpression('p.name_en') . ' LIKE :order_product_en_term
            UNION ALL
            SELECT NULL AS order_id, NULL AS order_reference, p.name_ar AS product_name, pv.sku,
                p.id AS product_id, p.created_at AS result_date, 0 AS quantity,
                COALESCE(ib.stock_added, 0) AS initial_quantity, COALESCE(ib.available_stock, 0) AS available_quantity,
                CASE WHEN cat.slug = "accessories" THEN ""
                    ELSE COALESCE(NULLIF(s.name_ar, ""), NULLIF(s.name_en, ""), "-") END AS size_name
            FROM products p
            LEFT JOIN categories cat ON cat.id = p.category_id
            LEFT JOIN product_variants pv ON pv.product_id = p.id AND pv.status = "active"
            LEFT JOIN inventory_balances ib ON ib.variant_id = pv.id
            LEFT JOIN sizes s ON s.id = pv.size_id
            WHERE ' . arabicSearchSqlExpression('p.name_ar') . ' LIKE :product_term
                OR ' . arabicSearchSqlExpression('p.name_en') . ' LIKE :product_en_term
                OR LOWER(COALESCE(pv.sku, "")) LIKE :sku_term
        ) AS results ORDER BY results.result_date DESC LIMIT 100'
    );
    $likeTerm = '%' . $searchTerm . '%';
    $searchStmt->execute([
        ':reference_term' => strtolower($likeTerm),
        ':order_product_term' => $normalizedSearchTerm,
        ':order_product_en_term' => $normalizedSearchTerm,
        ':product_term' => $normalizedSearchTerm,
        ':product_en_term' => $normalizedSearchTerm,
        ':sku_term' => $likeTerm,
    ]);
    $searchResults = $searchStmt->fetchAll();
}
$orders = db()->query(
    'SELECT o.*, c.full_name, GROUP_CONCAT(CONCAT(oi.product_name, " × ", oi.quantity,
        IF(COALESCE(oi.color_name, "") = "", "", CONCAT(" — اللون: ", oi.color_name)),
        " (", oi.sku, ")") ORDER BY oi.id SEPARATOR ", ") AS products
     FROM orders o LEFT JOIN customers c ON c.id = o.customer_id LEFT JOIN order_items oi ON oi.order_id = o.id
     GROUP BY o.id ORDER BY o.created_at DESC LIMIT 5'
)->fetchAll();
$unreadStockNotifications = getUnreadStockNotificationCount();
$siteTitle = 'لوحة التحكم | Youyou Shop';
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
            <div class="admin-topbar">
                <div>
                    <span class="eyebrow">لوحة القيادة</span>
                    <h1>مرحباً بك في Youyou Shop</h1>
                </div>
                <div class="admin-topbar-actions">
                    <a class="btn btn-secondary" href="<?= e(urlFor('admin/products.php#product-form')) ?>">إضافة منتج</a>
                    <a class="btn btn-primary" href="<?= e(urlFor()) ?>">زيارة المتجر</a>
                </div>
            </div>

            <?php if ($outOfStockProducts !== []): ?>
                <div class="alert alert-error stock-alert-banner">
                    <strong>منتجات نفد مخزونها:</strong>
                    <?= e(implode('، ', array_column($outOfStockProducts, 'name_ar'))) ?>
                </div>
            <?php endif; ?>
            <?php if ($statusMessage !== ''): ?>
                <div class="alert alert-success"><?= e($statusMessage) ?></div>
            <?php endif; ?>
            <?php if ($statusError !== ''): ?>
                <div class="alert alert-error"><?= e($statusError) ?></div>
            <?php endif; ?>

            <div class="panel dashboard-search">
                <form method="get" class="dashboard-search-form">
                    <label for="dashboard-search">البحث باسم المنتج أو المرجع أو الرمز (يمكن إدخال جزء من الاسم)</label>
                    <div class="dashboard-search-controls">
                        <input id="dashboard-search" type="search" name="q" value="<?= e($searchTerm) ?>" placeholder="أدخل جزءاً من الاسم أو المرجع أو الرمز">
                        <button class="btn btn-primary" type="submit">بحث</button>
                    </div>
                </form>
                <?php if ($searchTerm !== ''): ?>
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th>مرجع الطلب</th><th>اسم المنتج</th><th>رمز المنتج</th><th>الكمية الأولية</th><th>الكمية المتاحة</th><th>المقاس</th><th>الإجراء</th></tr></thead>
                            <tbody>
                                <?php foreach ($searchResults as $result): ?>
                                    <tr>
                                        <td><?= e((string) ($result['order_reference'] ?? '-')) ?></td>
                                        <td><?= e((string) $result['product_name']) ?></td>
                                        <td><?= e((string) $result['sku']) ?></td>
                                        <td><?= (int) $result['initial_quantity'] ?></td>
                                        <td><?= (int) $result['available_quantity'] ?></td>
                                        <td><?= e((string) $result['size_name']) ?></td>
                                        <td>
                                            <?php if ($result['product_id'] !== null): ?>
                                                <a class="btn btn-secondary" href="<?= e(urlFor('admin/products.php?edit=' . (int) $result['product_id'])) ?>">فتح المنتج</a>
                                            <?php endif; ?>
                                            <?php if ($result['order_id'] !== null): ?>
                                                <a class="btn btn-secondary" href="<?= e(urlFor('admin/orders.php?edit=' . (int) $result['order_id'])) ?>">فتح الطلب</a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if ($searchResults === []): ?><tr><td colspan="7">لا توجد نتائج مطابقة.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <div class="stats-grid">
                <a class="stat-card stat-card-link" href="<?= e(urlFor('admin/dashboard-details.php?view=products')) ?>"><span>إجمالي المنتجات</span><strong><?= (int) $stats['products'] ?></strong></a>
                <a class="stat-card stat-card-link" href="<?= e(urlFor('admin/dashboard-details.php?view=collections')) ?>"><span>المجموعات</span><strong><?= (int) $stats['categories'] ?></strong></a>
                <a class="stat-card stat-card-link" href="<?= e(urlFor('admin/dashboard-details.php?view=orders')) ?>"><span>إجمالي الطلبات</span><strong><?= (int) $stats['orders'] ?></strong></a>
                <a class="stat-card stat-card-link" href="<?= e(urlFor('admin/dashboard-details.php?view=sales')) ?>"><span>إجمالي المبيعات</span><strong><?= formatMoney((float) $stats['sales_total']) ?></strong></a>
                <a class="stat-card stat-card-link" href="<?= e(urlFor('admin/dashboard-details.php?view=physical-stock')) ?>"><span>المخزون الفعلي</span><strong><?= (int) $stats['physical_stock'] ?></strong></a>
                <a class="stat-card stat-card-link" href="<?= e(urlFor('admin/dashboard-details.php?view=available-stock')) ?>"><span>المخزون المتاح</span><strong><?= (int) $stats['available_stock'] ?></strong></a>
                <a class="stat-card stat-card-link" href="<?= e(urlFor('admin/dashboard-details.php?view=reserved-stock')) ?>"><span>المخزون المحجوز</span><strong><?= (int) $stats['reserved_stock'] ?></strong></a>
                <a class="stat-card stat-card-link" href="<?= e(urlFor('admin/dashboard-details.php?view=rejected-orders')) ?>"><span>الطلبات المرفوضة</span><strong><?= (int) $stats['rejected_orders'] ?></strong></a>
            </div>

            <div class="panel">
                <div class="panel-header">
                    <h2>أحدث الطلبات</h2>
                    <a class="btn btn-secondary" href="<?= e(urlFor('admin/orders.php')) ?>">إدارة الطلبات</a>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th>المرجع</th>
                            <th>المنتج ورمزه</th>
                            <th>اسم العميل</th>
                            <th>رقم الهاتف</th>
                            <th>الحالة</th>
                            <th>المبلغ</th>
                            <th>الإجراء</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $order): ?>
                            <tr>
                                <td><?= e($order['order_reference']) ?></td>
                                <td><?= e($order['products'] ?: '-') ?></td>
                                <td><?= e($order['full_name'] ?: $order['customer_name']) ?></td>
                                <td><?= e($order['customer_phone']) ?></td>
                                <td><?= e(getOrderStatusLabel($order['status'])) ?></td>
                                <td><?= formatMoney((float) $order['total_amount']) ?></td>
                                <td>
                                    <?php if (!in_array($order['status'], ['sold', 'rejected', 'delivered', 'cancelled', 'returned'], true)): ?>
                                        <div class="product-actions">
                                            <form method="post">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="update_order_outcome" value="1">
                                                <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                                <input type="hidden" name="outcome" value="sold">
                                                <button class="btn btn-primary" type="submit">بيعت</button>
                                            </form>
                                            <form method="post">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="update_order_outcome" value="1">
                                                <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                                <input type="hidden" name="outcome" value="rejected">
                                                <button class="btn btn-danger" type="submit">رفضت</button>
                                            </form>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</body>
</html>
