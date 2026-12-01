<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';
requireAdmin();

$views = [
    'products' => 'المنتجات المتاحة',
    'collections' => 'المجموعات',
    'orders' => 'الطلبات المؤكدة وغير المؤكدة',
    'sales' => 'المنتجات المباعة',
    'physical-stock' => 'المخزون الفعلي',
    'available-stock' => 'المخزون المتاح',
    'reserved-stock' => 'المخزون المحجوز',
    'rejected-orders' => 'الطلبات المرفوضة',
];
$view = (string) ($_GET['view'] ?? '');
if (!isset($views[$view])) {
    http_response_code(404);
    $view = '';
}

$rows = [];
$confirmedOrders = [];
$unconfirmedOrders = [];
$otherOrders = [];
$siteTitle = ($views[$view] ?? 'تفاصيل لوحة التحكم') . ' | Youyou Shop';
$pdo = db();

switch ($view) {
    case 'products':
        $rows = $pdo->query(
            'SELECT p.id, p.name_ar, c.name_ar AS category_name, GROUP_CONCAT(DISTINCT pv.sku ORDER BY pv.sku SEPARATOR ", ") AS sku_codes, COALESCE(SUM(ib.available_stock), 0) AS remaining_quantity, COALESCE(SUM(ib.stock_added), 0) AS initial_quantity FROM products p LEFT JOIN categories c ON c.id = p.category_id LEFT JOIN product_variants pv ON pv.product_id = p.id AND pv.status = "active" LEFT JOIN inventory_balances ib ON ib.variant_id = pv.id WHERE p.is_published = 1 AND p.is_archived = 0 GROUP BY p.id, p.name_ar, c.name_ar ORDER BY p.name_ar'
        )->fetchAll();
        break;

    case 'collections':
        $rows = $pdo->query(
            'SELECT c.id, c.name_ar, c.name_en, c.slug, c.status, COUNT(p.id) AS product_count FROM categories c LEFT JOIN products p ON p.category_id = c.id AND p.is_published = 1 AND p.is_archived = 0 GROUP BY c.id, c.name_ar, c.name_en, c.slug, c.status ORDER BY c.sort_order, c.id'
        )->fetchAll();
        break;

    case 'orders':
        $orders = $pdo->query(
            'SELECT o.id, o.order_reference, o.customer_name, o.customer_phone, o.status, o.total_amount, o.created_at,
                    GROUP_CONCAT(CONCAT(oi.product_name, " × ", oi.quantity,
                        IF(COALESCE(oi.color_name, "") = "", "", CONCAT(" — اللون: ", oi.color_name)),
                        " (", oi.sku, ")") ORDER BY oi.id SEPARATOR ", ") AS products
             FROM orders o LEFT JOIN order_items oi ON oi.order_id = o.id GROUP BY o.id ORDER BY o.created_at DESC'
        )->fetchAll();
        foreach ($orders as $order) {
            if ($order['status'] === 'pending') {
                $unconfirmedOrders[] = $order;
            } elseif (in_array($order['status'], ['confirmed', 'preparing', 'shipped', 'delivered', 'sold'], true)) {
                $confirmedOrders[] = $order;
            } else {
                $otherOrders[] = $order;
            }
        }
        break;

    case 'sales':
        $rows = $pdo->query(
            'SELECT o.id AS order_id, o.order_reference, oi.id AS order_item_id, oi.product_name, oi.sku,
                    CASE WHEN COALESCE(oi.product_category_slug, c.slug) = "accessories" THEN "" ELSE COALESCE(oi.size_name, "-") END AS size_name,
                    oi.color_name, CASE WHEN o.status = "sold" THEN oi.quantity ELSE GREATEST(0, COALESCE(NULLIF(oi.delivered_quantity, 0), oi.quantity) - oi.returned_quantity) END AS quantity_sold,
                    oi.subtotal AS sales_amount
             FROM order_items oi JOIN orders o ON o.id = oi.order_id
             LEFT JOIN product_variants pv ON pv.id = oi.variant_id
             LEFT JOIN products p ON p.id = pv.product_id
             LEFT JOIN categories c ON c.id = p.category_id
             WHERE o.status IN ("sold", "delivered") ORDER BY o.created_at DESC, oi.id'
        )->fetchAll();
        break;

    case 'physical-stock':
    case 'available-stock':
    case 'reserved-stock':
        $rows = $pdo->query(
            'SELECT p.name_ar, CASE WHEN cat.slug = "accessories" THEN "" ELSE COALESCE(s.name_ar, "-") END AS size_name,
                    COALESCE(c.name_ar, "-") AS color_name, COALESCE(ib.physical_stock, 0) AS physical_stock,
                    COALESCE(ib.stock_added + ib.stock_adjustment, 0) AS actual_stock_quantity,
                    COALESCE(ib.available_stock, 0) AS available_stock, COALESCE(ib.reserved_stock, 0) AS reserved_stock,
                    COALESCE(ib.stock_added, 0) AS initial_quantity, pv.sku
             FROM product_variants pv JOIN products p ON p.id = pv.product_id
             LEFT JOIN categories cat ON cat.id = p.category_id
             LEFT JOIN sizes s ON s.id = pv.size_id LEFT JOIN colors c ON c.id = pv.color_id
             LEFT JOIN inventory_balances ib ON ib.variant_id = pv.id ORDER BY p.name_ar, s.sort_order, c.sort_order'
        )->fetchAll();
        break;

    case 'rejected-orders':
        $rows = $pdo->query(
            'SELECT o.id, o.order_reference, o.customer_name, o.customer_phone, o.total_amount, o.created_at,
                    GROUP_CONCAT(CONCAT(oi.product_name, " × ", oi.quantity,
                        IF(COALESCE(oi.color_name, "") = "", "", CONCAT(" — اللون: ", oi.color_name)),
                        " (", oi.sku, ")") ORDER BY oi.id SEPARATOR ", ") AS products
             FROM orders o LEFT JOIN order_items oi ON oi.order_id = o.id
             WHERE o.status = "rejected" GROUP BY o.id ORDER BY o.created_at DESC'
        )->fetchAll();
        break;
}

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
                <h2><?= e($views[$view] ?? 'التفاصيل غير موجودة') ?></h2>
                <a class="btn btn-secondary" href="<?= e(urlFor('admin/index.php')) ?>">العودة إلى لوحة التحكم</a>
            </div>

            <?php if ($view === 'orders'): ?>
                <?php foreach (['الطلبات غير المؤكدة' => $unconfirmedOrders, 'الطلبات المؤكدة' => $confirmedOrders, 'طلبات مرفوضة أو مغلقة' => $otherOrders] as $sectionTitle => $sectionOrders): ?>
                    <h3><?= e($sectionTitle) ?> (<?= count($sectionOrders) ?>)</h3>
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th>المرجع</th><th>المنتجات</th><th>اسم العميل</th><th>رقم الهاتف</th><th>الحالة</th><th>المبلغ</th><th>الإجراءات</th></tr></thead>
                            <tbody>
                                <?php foreach ($sectionOrders as $order): ?>
                                    <tr>
                                        <td><?= e($order['order_reference']) ?></td>
                                        <td><?= e($order['products'] ?: '-') ?></td>
                                        <td><?= e($order['customer_name']) ?></td>
                                        <td><?= e($order['customer_phone']) ?></td>
                                        <td><?= e(getOrderStatusLabel($order['status'])) ?></td>
                                        <td><?= formatMoney((float) $order['total_amount']) ?></td>
                                        <td>
                                            <div class="product-actions">
                                                <a class="btn btn-secondary" href="<?= e(urlFor('admin/orders.php?edit=' . (int) $order['id'])) ?>">تعديل</a>
                                                <form method="post" action="<?= e(urlFor('admin/orders.php')) ?>" onsubmit="return confirm('هل تريد حذف هذا الطلب نهائياً؟');">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="delete_order" value="1">
                                                    <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                                    <input type="hidden" name="return_view" value="orders">
                                                    <button class="btn btn-danger" type="submit">حذف</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if ($sectionOrders === []): ?>
                                    <tr><td colspan="7">لا توجد طلبات في هذه القائمة.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endforeach; ?>

            <?php elseif ($view === 'collections'): ?>
                <div class="table-wrap"><table>
                    <thead><tr><th>المجموعة</th><th>الاسم بالإنجليزية</th><th>الرابط</th><th>الحالة</th><th>عدد المنتجات</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr><td><?= e($row['name_ar']) ?></td><td><?= e($row['name_en']) ?></td><td><?= e($row['slug']) ?></td><td><?= e($row['status']) ?></td><td><?= (int) $row['product_count'] ?></td></tr>
                        <?php endforeach; ?>
                        <?php if ($rows === []): ?><tr><td colspan="5">لا توجد مجموعات مسجلة.</td></tr><?php endif; ?>
                    </tbody>
                </table></div>

            <?php elseif ($view === 'products'): ?>
                <div class="table-wrap"><table>
                    <thead><tr><th>المنتج</th><th>الرمز/المرجع</th><th>الفئة</th><th>الكمية الأولية/المضافة</th><th>الكمية المتبقية</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr><td><?= e($row['name_ar']) ?></td><td><?= e($row['sku_codes'] ?: '-') ?></td><td><?= e($row['category_name'] ?: '-') ?></td><td class="stock-added"><?= (int) $row['initial_quantity'] ?></td><td><?= (int) $row['remaining_quantity'] ?></td></tr>
                        <?php endforeach; ?>
                        <?php if ($rows === []): ?><tr><td colspan="5">لا توجد منتجات متاحة.</td></tr><?php endif; ?>
                    </tbody>
                </table></div>

            <?php elseif ($view === 'sales'): ?>
                <div class="table-wrap"><table>
                    <thead><tr><th>المرجع</th><th>المنتج ورمزه</th><th>المقاس</th><th>اللون</th><th>الكمية المباعة</th><th>قيمة المبيعات</th><th>الإجراءات</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td><?= e($row['order_reference']) ?></td>
                                <td><?= e($row['product_name']) ?> <small><?= e($row['sku']) ?></small></td>
                                <td><?= e($row['size_name']) ?></td>
                                <td><?= e($row['color_name'] ?: '-') ?></td>
                                <td><?= (int) $row['quantity_sold'] ?></td>
                                <td><?= formatMoney((float) $row['sales_amount']) ?></td>
                                <td><div class="product-actions">
                                    <a class="btn btn-secondary" href="<?= e(urlFor('admin/orders.php?edit=' . (int) $row['order_id'])) ?>">تعديل</a>
                                    <form method="post" action="<?= e(urlFor('admin/orders.php')) ?>" onsubmit="return confirm('هل تريد حذف هذا الطلب نهائياً؟');">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="delete_order" value="1">
                                        <input type="hidden" name="order_id" value="<?= (int) $row['order_id'] ?>">
                                        <input type="hidden" name="return_view" value="sales">
                                        <button class="btn btn-danger" type="submit">حذف</button>
                                    </form>
                                </div></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($rows === []): ?><tr><td colspan="7">لا توجد منتجات مباعة بعد.</td></tr><?php endif; ?>
                    </tbody>
                </table></div>

            <?php elseif (in_array($view, ['physical-stock', 'available-stock', 'reserved-stock'], true)): ?>
                <?php
                $quantityColumn = match ($view) {
                    'physical-stock' => 'actual_stock_quantity',
                    'available-stock' => 'available_stock',
                    default => 'reserved_stock',
                };
                ?>
                <div class="table-wrap"><table>
                    <thead><tr><th>المنتج</th><th>الرمز</th><th>المقاس</th><th>اللون</th><th><?= e($views[$view]) ?></th><?php if ($view === 'physical-stock'): ?><th>الموجود حالياً</th><?php endif; ?><?php if ($view === 'reserved-stock'): ?><th>الأولي/المضاف</th><?php endif; ?></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td><?= e($row['name_ar']) ?></td>
                                <td><?= e($row['sku']) ?></td>
                                <td><?= e($row['size_name']) ?></td>
                                <td><?= e($row['color_name']) ?></td>
                                <td class="<?= in_array($view, ['reserved-stock', 'physical-stock'], true) ? ($view === 'reserved-stock' ? 'stock-reserved' : 'stock-added') : '' ?>"><?= (int) $row[$quantityColumn] ?></td>
                                <?php if ($view === 'physical-stock'): ?><td><?= (int) $row['physical_stock'] ?></td><?php endif; ?>
                                <?php if ($view === 'reserved-stock'): ?><td class="stock-added"><?= (int) $row['initial_quantity'] ?></td><?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($rows === []): ?><tr><td colspan="<?= in_array($view, ['reserved-stock', 'physical-stock'], true) ? '6' : '5' ?>">لا توجد بيانات مخزون.</td></tr><?php endif; ?>
                    </tbody>
                </table></div>

            <?php elseif ($view === 'rejected-orders'): ?>
                <div class="table-wrap"><table>
                    <thead><tr><th>المرجع</th><th>المنتجات</th><th>اسم العميل</th><th>رقم الهاتف</th><th>المبلغ</th><th>التاريخ</th><th>الإجراءات</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td><?= e($row['order_reference']) ?></td>
                                <td><?= e($row['products'] ?: '-') ?></td>
                                <td><?= e($row['customer_name']) ?></td>
                                <td><?= e($row['customer_phone']) ?></td>
                                <td><?= formatMoney((float) $row['total_amount']) ?></td>
                                <td><?= e($row['created_at']) ?></td>
                                <td><div class="product-actions">
                                    <a class="btn btn-secondary" href="<?= e(urlFor('admin/orders.php?edit=' . (int) $row['id'])) ?>">تعديل</a>
                                    <form method="post" action="<?= e(urlFor('admin/orders.php')) ?>" onsubmit="return confirm('هل تريد حذف هذا الطلب نهائياً؟');">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="delete_order" value="1">
                                        <input type="hidden" name="order_id" value="<?= (int) $row['id'] ?>">
                                        <input type="hidden" name="return_view" value="rejected-orders">
                                        <button class="btn btn-danger" type="submit">حذف</button>
                                    </form>
                                </div></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($rows === []): ?><tr><td colspan="7">لا توجد طلبات مرفوضة.</td></tr><?php endif; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </div>
    </div>
</main>
</body>
</html>
