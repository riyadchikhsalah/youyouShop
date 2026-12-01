<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';
requireAdmin();

$statusMessage = '';
$statusError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['inventory_action'])) {
    $pdo = db();
    try {
        verifyCsrf();
        $action = (string) $_POST['inventory_action'];
        $variantId = filter_var($_POST['variant_id'] ?? null, FILTER_VALIDATE_INT);
        if ($variantId === false || $variantId === null || $variantId <= 0) {
            throw new InvalidArgumentException('المنتج المحدد غير صحيح.');
        }

        $pdo->beginTransaction();
        $variantStmt = $pdo->prepare('SELECT pv.id, pv.product_id, p.is_archived FROM product_variants pv JOIN products p ON p.id = pv.product_id WHERE pv.id = :id AND pv.status = "active" FOR UPDATE');
        $variantStmt->execute([':id' => $variantId]);
        $variant = $variantStmt->fetch();
        if (!$variant) {
            throw new InvalidArgumentException('المنتج أو المقاس غير موجود أو غير نشط.');
        }

        if ($action === 'show_to_customers') {
            if ((int) $variant['is_archived'] === 1) {
                throw new InvalidArgumentException('استعد المنتج من صفحة المنتجات قبل إظهاره للعملاء.');
            }
            $pdo->prepare('UPDATE products SET is_published = 1 WHERE id = :product_id')->execute([':product_id' => $variant['product_id']]);
            $pdo->commit();
            $statusMessage = 'أصبح المنتج ظاهراً للعملاء.';
        } elseif ($action === 'update_stock') {
        $newPhysicalStock = filter_var($_POST['physical_stock'] ?? null, FILTER_VALIDATE_INT);
        if ($newPhysicalStock === false || $newPhysicalStock === null || $newPhysicalStock < 0 || $newPhysicalStock > 2147483647) {
            throw new InvalidArgumentException('أدخل كمية مخزون صحيحة غير سالبة.');
        }
        $balanceInsert = $pdo->prepare(
            'INSERT INTO inventory_balances (variant_id, physical_stock, reserved_stock, damaged_stock, stock_added) VALUES (:variant_id, 0, 0, 0, 0) ON DUPLICATE KEY UPDATE variant_id = variant_id'
        );
        $balanceInsert->execute([':variant_id' => $variantId]);
        $balanceStmt = $pdo->prepare(
            'SELECT physical_stock, reserved_stock, damaged_stock FROM inventory_balances WHERE variant_id = :variant_id FOR UPDATE'
        );
        $balanceStmt->execute([':variant_id' => $variantId]);
        $balance = $balanceStmt->fetch();
        if (!$balance) {
            throw new RuntimeException('تعذر قراءة رصيد المخزون.');
        }

        $physicalBefore = (int) $balance['physical_stock'];
        $reservedStock = (int) $balance['reserved_stock'];
        $damagedStock = (int) $balance['damaged_stock'];
        if ($newPhysicalStock < $reservedStock + $damagedStock) {
            throw new InvalidArgumentException('لا يمكن أن يقل المخزون الفعلي عن الكمية المحجوزة والتالفة.');
        }

        if ($newPhysicalStock !== $physicalBefore) {
            $quantityAdded = max(0, $newPhysicalStock - $physicalBefore);
            $balanceUpdate = $pdo->prepare(
                'UPDATE inventory_balances SET physical_stock = :physical_stock, stock_added = stock_added + :quantity_added WHERE variant_id = :variant_id'
            );
            $balanceUpdate->execute([':physical_stock' => $newPhysicalStock, ':quantity_added' => $quantityAdded, ':variant_id' => $variantId]);
            $movement = $pdo->prepare(
                'INSERT INTO inventory_movements (variant_id, movement_type, quantity_in, quantity_out, physical_stock_before, physical_stock_after, reserved_stock_before, reserved_stock_after, damaged_stock_before, damaged_stock_after, reason, reference_type, reference_id, created_by) VALUES (:variant_id, "stock_adjustment", :quantity_in, :quantity_out, :physical_before, :physical_after, :reserved_before, :reserved_after, :damaged_before, :damaged_after, :reason, "inventory", :reference_id, :created_by)'
            );
            $movement->execute([
                ':variant_id' => $variantId,
                ':quantity_in' => max(0, $newPhysicalStock - $physicalBefore),
                ':quantity_out' => max(0, $physicalBefore - $newPhysicalStock),
                ':physical_before' => $physicalBefore,
                ':physical_after' => $newPhysicalStock,
                ':reserved_before' => $reservedStock,
                ':reserved_after' => $reservedStock,
                ':damaged_before' => $damagedStock,
                ':damaged_after' => $damagedStock,
                ':reason' => 'تعديل يدوي للمخزون من لوحة التحكم',
                ':reference_id' => $variantId,
                ':created_by' => $_SESSION['admin_id'] ?? null,
            ]);
        }

        $pdo->commit();
        $statusMessage = 'تم تحديث المخزون وتسجيل الحركة بنجاح.';
        } else {
            throw new InvalidArgumentException('الإجراء المطلوب غير معروف.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $statusError = $e->getMessage();
    }
}

$inventory = db()->query(
    'SELECT pv.id, pv.sku, p.id AS product_id, p.name_ar, p.is_published, p.is_archived,
        CASE WHEN cat.slug = "accessories" THEN "" ELSE COALESCE(s.name_ar, "-") END AS size_name,
        c.name_ar AS color_name, ib.physical_stock, ib.reserved_stock,
        ib.damaged_stock, ib.available_stock, ib.stock_added,
        (SELECT COALESCE(SUM(product_balance.available_stock), 0)
         FROM product_variants product_variant
         LEFT JOIN inventory_balances product_balance ON product_balance.variant_id = product_variant.id
         WHERE product_variant.product_id = p.id AND product_variant.status = "active") AS product_available_stock
     FROM product_variants pv
     LEFT JOIN products p ON p.id = pv.product_id
     LEFT JOIN categories cat ON cat.id = p.category_id
     LEFT JOIN sizes s ON s.id = pv.size_id
     LEFT JOIN colors c ON c.id = pv.color_id
     LEFT JOIN inventory_balances ib ON ib.variant_id = pv.id
     WHERE pv.status = "active"
     ORDER BY p.created_at DESC'
)->fetchAll();
$siteTitle = 'إدارة المخزون | Youyou Shop';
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
                    <h2>إدارة المخزون</h2>
                    <a class="btn btn-primary" href="<?= e(urlFor('admin/products.php?inventory_only=1#product-form')) ?>">إضافة منتج للمخزون فقط</a>
                </div>
                <?php if ($statusMessage !== ''): ?>
                    <div class="alert alert-success"><?= e($statusMessage) ?></div>
                <?php endif; ?>
                <?php if ($statusError !== ''): ?>
                    <div class="alert alert-error"><?= e($statusError) ?></div>
                <?php endif; ?>
                <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>المنتج</th>
                            <th>رمز المنتج</th>
                            <th>المقاس</th>
                            <th>اللون</th>
                            <th>الأولي/المضاف</th>
                            <th>المخزون الفعلي</th>
                            <th>المحجوز</th>
                            <th>التالف</th>
                            <th>المتاح</th>
                            <th>إجراء</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($inventory as $item): ?>
                            <tr>
                                <td><?= e($item['name_ar']) ?></td>
                                <td><?= e($item['sku']) ?></td>
                                <td><?= e($item['size_name']) ?></td>
                                <td><?= e($item['color_name'] ?: '-') ?></td>
                                <td class="stock-added"><?= (int) ($item['stock_added'] ?? 0) ?></td>
                                <td><?= (int) ($item['physical_stock'] ?? 0) ?></td>
                                <td><?= (int) ($item['reserved_stock'] ?? 0) ?></td>
                                <td><?= (int) ($item['damaged_stock'] ?? 0) ?></td>
                                <td>
                                    <?= (int) ($item['available_stock'] ?? 0) ?>
                                    <?php if ($item['product_id'] !== null && (int) ($item['product_available_stock'] ?? 0) <= 0): ?><strong class="out-of-stock-label">انتهى</strong><?php endif; ?>
                                </td>
                                <td>
                                    <div class="product-actions">
                                    <form method="post" class="inventory-edit-form">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="inventory_action" value="update_stock">
                                        <input type="hidden" name="variant_id" value="<?= (int) $item['id'] ?>">
                                        <input type="number" name="physical_stock" min="<?= (int) ($item['reserved_stock'] ?? 0) + (int) ($item['damaged_stock'] ?? 0) ?>" value="<?= (int) ($item['physical_stock'] ?? 0) ?>" required aria-label="المخزون الفعلي">
                                        <button class="btn btn-primary" type="submit">حفظ</button>
                                    </form>
                                    <?php if ((int) $item['is_published'] === 0 && (int) $item['is_archived'] === 0): ?>
                                        <form method="post">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="inventory_action" value="show_to_customers">
                                            <input type="hidden" name="variant_id" value="<?= (int) $item['id'] ?>">
                                            <button class="btn btn-secondary" type="submit">إظهار للعملاء</button>
                                        </form>
                                    <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($inventory === []): ?>
                            <tr><td colspan="10">لا توجد متغيرات منتجات نشطة لإدارة مخزونها.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
