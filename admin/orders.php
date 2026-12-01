<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';
requireAdmin();

$statusMessage = '';
$statusError = '';

if (isset($_GET['deleted'])) {
    $statusMessage = 'تم حذف الطلب بنجاح.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['update_order_outcome']) || isset($_POST['delete_order']) || isset($_POST['update_order']))) {
    try {
        verifyCsrf();
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $pdo = db();
        $pdo->beginTransaction();
        if ($orderId <= 0) {
            throw new InvalidArgumentException('بيانات الطلب غير صحيحة.');
        }

        if (isset($_POST['delete_order'])) {
            deleteOrder($pdo, $orderId, isset($_SESSION['admin_id']) ? (int) $_SESSION['admin_id'] : null);
            $pdo->commit();
            $returnView = (string) ($_POST['return_view'] ?? '');
            if (in_array($returnView, ['orders', 'sales', 'rejected-orders'], true)) {
                redirect('admin/dashboard-details.php?view=' . rawurlencode($returnView));
            }
            redirect('admin/orders.php?deleted=1');
        } elseif (isset($_POST['update_order'])) {
            $orderLock = $pdo->prepare('SELECT status, shipping_fee FROM orders WHERE id = :id FOR UPDATE');
            $orderLock->execute([':id' => $orderId]);
            $orderForUpdate = $orderLock->fetch();
            if (!$orderForUpdate) {
                throw new InvalidArgumentException('الطلب غير موجود.');
            }
            $customerName = trim((string) ($_POST['customer_name'] ?? ''));
            $customerPhone = trim((string) ($_POST['customer_phone'] ?? ''));
            $wilaya = trim((string) ($_POST['wilaya'] ?? ''));
            $commune = trim((string) ($_POST['commune'] ?? ''));
            $address = trim((string) ($_POST['delivery_address'] ?? ''));
            $amountInput = trim((string) ($_POST['total_amount'] ?? ''));
            $notes = trim((string) ($_POST['notes'] ?? ''));
            if ($customerName === '' || $customerPhone === '' || $wilaya === '' || $commune === '' || $address === '') {
                throw new InvalidArgumentException('تحقق من بيانات العميل والمبلغ.');
            }

            if ($orderForUpdate['status'] === 'sold') {
                $postedItems = $_POST['items'] ?? [];
                $itemStmt = $pdo->prepare('SELECT id, variant_id, quantity, unit_price, discount_amount, returned_quantity FROM order_items WHERE order_id = :order_id FOR UPDATE');
                $itemStmt->execute([':order_id' => $orderId]);
                $orderItems = $itemStmt->fetchAll();
                if ($orderItems === [] || count($postedItems) !== count($orderItems)) {
                    throw new InvalidArgumentException('بيانات أصناف المبيعات غير مكتملة.');
                }

                $balanceStmt = $pdo->prepare('SELECT physical_stock, reserved_stock FROM inventory_balances WHERE variant_id = :variant_id FOR UPDATE');
                $balanceUpdate = $pdo->prepare('UPDATE inventory_balances SET physical_stock = :physical_stock WHERE variant_id = :variant_id');
                $movementStmt = $pdo->prepare('INSERT INTO inventory_movements (variant_id, movement_type, quantity_in, quantity_out, physical_stock_before, physical_stock_after, reserved_stock_before, reserved_stock_after, reason, reference_type, reference_id, created_by) VALUES (:variant_id, :movement_type, :quantity_in, :quantity_out, :physical_before, :physical_after, :reserved_before, :reserved_after, :reason, "order", :order_id, :created_by)');
                $itemUpdate = $pdo->prepare('UPDATE order_items SET quantity = :quantity, unit_price = :unit_price, subtotal = :subtotal, shipped_quantity = :shipped_quantity, delivered_quantity = :delivered_quantity WHERE id = :id AND order_id = :order_id');
                $calculatedSubtotal = 0.0;
                foreach ($orderItems as $item) {
                    $itemId = (int) $item['id'];
                    if (!isset($postedItems[$itemId])) {
                        throw new InvalidArgumentException('بيانات أحد أصناف المبيعات غير موجودة.');
                    }
                    $newQuantity = filter_var($postedItems[$itemId]['quantity'] ?? null, FILTER_VALIDATE_INT);
                    $priceInput = trim((string) ($postedItems[$itemId]['unit_price'] ?? ''));
                    if ($newQuantity === false || $newQuantity === null || $newQuantity < (int) $item['returned_quantity'] || !is_numeric($priceInput) || (float) $priceInput < 0) {
                        throw new InvalidArgumentException('أدخل كمية وسعر وحدة صالحين لصنف المبيعات.');
                    }
                    $newPrice = (float) $priceInput;
                    $newSubtotal = max(0, $newQuantity * $newPrice - (float) ($item['discount_amount'] ?? 0));
                    $quantityDelta = (int) $item['quantity'] - $newQuantity;
                    if ($item['variant_id'] !== null && $quantityDelta !== 0) {
                        $variantId = (int) $item['variant_id'];
                        $balanceStmt->execute([':variant_id' => $variantId]);
                        $balance = $balanceStmt->fetch();
                        if (!$balance) {
                            throw new RuntimeException('تعذر العثور على مخزون أحد أصناف المبيعات.');
                        }
                        $physicalBefore = (int) $balance['physical_stock'];
                        $physicalAfter = $physicalBefore + $quantityDelta;
                        if ($physicalAfter < 0) {
                            throw new InvalidArgumentException('المخزون غير كافٍ لزيادة كمية المبيعات.');
                        }
                        $balanceUpdate->execute([':physical_stock' => $physicalAfter, ':variant_id' => $variantId]);
                        $quantityIn = max(0, $quantityDelta);
                        $quantityOut = max(0, -$quantityDelta);
                        $movementStmt->execute([
                            ':variant_id' => $variantId,
                            ':movement_type' => $quantityIn > 0 ? 'customer_return_resalable' : 'shipment',
                            ':quantity_in' => $quantityIn,
                            ':quantity_out' => $quantityOut,
                            ':physical_before' => $physicalBefore,
                            ':physical_after' => $physicalAfter,
                            ':reserved_before' => (int) $balance['reserved_stock'],
                            ':reserved_after' => (int) $balance['reserved_stock'],
                            ':reason' => 'تعديل كمية مبيعات الطلب ' . $orderId,
                            ':order_id' => $orderId,
                            ':created_by' => $_SESSION['admin_id'] ?? null,
                        ]);
                    }
                    $itemUpdate->execute([
                        ':quantity' => $newQuantity,
                        ':unit_price' => $newPrice,
                        ':subtotal' => $newSubtotal,
                        ':shipped_quantity' => $newQuantity,
                        ':delivered_quantity' => $newQuantity,
                        ':id' => $itemId,
                        ':order_id' => $orderId,
                    ]);
                    $calculatedSubtotal += $newSubtotal;
                }
                $amount = $calculatedSubtotal + (float) $orderForUpdate['shipping_fee'];
            } else {
                if (!is_numeric($amountInput) || (float) $amountInput < (float) $orderForUpdate['shipping_fee']) {
                    throw new InvalidArgumentException('أدخل مبلغاً صالحاً لا يقل عن رسوم التوصيل.');
                }
                $amount = (float) $amountInput;
            }
            $update = $pdo->prepare('UPDATE orders SET customer_name = :customer_name, customer_phone = :customer_phone, wilaya = :wilaya, commune = :commune, delivery_address = :delivery_address, subtotal = :subtotal, total_amount = :total_amount, notes = :notes WHERE id = :id');
            $update->execute([
                ':customer_name' => $customerName,
                ':customer_phone' => $customerPhone,
                ':wilaya' => $wilaya,
                ':commune' => $commune,
                ':delivery_address' => $address,
                ':subtotal' => $amount - (float) $orderForUpdate['shipping_fee'],
                ':total_amount' => $amount,
                ':notes' => $notes,
                ':id' => $orderId,
            ]);
            $pdo->commit();
            $statusMessage = 'تم حفظ تعديلات الطلب.';
        } else {
            $outcome = (string) ($_POST['outcome'] ?? '');
            if (!in_array($outcome, ['sold', 'rejected'], true)) {
                throw new InvalidArgumentException('بيانات الطلب غير صحيحة.');
            }
            updateOrderOutcome($pdo, $orderId, $outcome, isset($_SESSION['admin_id']) ? (int) $_SESSION['admin_id'] : null);
            $pdo->commit();
            $statusMessage = $outcome === 'sold'
                ? 'تم تسجيل الطلب كمباع وتحديث المخزون.'
                : 'تم تسجيل الطلب كمرفوض وتحرير المخزون المحجوز.';
        }
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $statusError = $e->getMessage();
    }
}

$editId = (int) ($_GET['edit'] ?? 0);
$editingOrder = null;
$editingItems = [];
if ($editId > 0) {
    $editStmt = db()->prepare('SELECT * FROM orders WHERE id = :id LIMIT 1');
    $editStmt->execute([':id' => $editId]);
    $editingOrder = $editStmt->fetch() ?: null;
    if ($editingOrder) {
        $itemsStmt = db()->prepare(
            'SELECT oi.id, oi.product_name, oi.sku,
                    CASE WHEN COALESCE(oi.product_category_slug, c.slug) = "accessories" THEN "" ELSE COALESCE(oi.size_name, "-") END AS size_name,
                    oi.color_name, oi.quantity, oi.unit_price, oi.subtotal
             FROM order_items oi
             LEFT JOIN product_variants pv ON pv.id = oi.variant_id
             LEFT JOIN products p ON p.id = pv.product_id
             LEFT JOIN categories c ON c.id = p.category_id
             WHERE oi.order_id = :order_id ORDER BY oi.id'
        );
        $itemsStmt->execute([':order_id' => $editId]);
        $editingItems = $itemsStmt->fetchAll();
    } elseif ($statusError === '') {
        $statusError = 'الطلب المطلوب تعديله غير موجود.';
    }
}
$orders = db()->query(
    'SELECT o.*, c.full_name,
        (SELECT GROUP_CONCAT(CONCAT(oi.product_name, " × ", oi.quantity,
            IF(COALESCE(oi.color_name, "") = "", "", CONCAT(" — اللون: ", oi.color_name)))
            ORDER BY oi.id SEPARATOR ", ")
         FROM order_items oi WHERE oi.order_id = o.id) AS order_products
     FROM orders o LEFT JOIN customers c ON c.id = o.customer_id ORDER BY o.created_at DESC'
)->fetchAll();
$siteTitle = 'إدارة الطلبات | Youyou Shop';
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
                <h2>إدارة الطلبات</h2>
                <?php if ($statusMessage !== ''): ?>
                    <div class="alert alert-success"><?= e($statusMessage) ?></div>
                <?php endif; ?>
                <?php if ($statusError !== ''): ?>
                    <div class="alert alert-error"><?= e($statusError) ?></div>
                <?php endif; ?>
                <?php if ($editingOrder): ?>
                    <section class="order-edit-panel">
                        <h3>تعديل الطلب <?= e($editingOrder['order_reference']) ?></h3>
                        <form method="post" class="admin-form">
                            <?= csrfField() ?>
                            <input type="hidden" name="update_order" value="1">
                            <input type="hidden" name="order_id" value="<?= (int) $editingOrder['id'] ?>">
                            <div class="field-grid">
                                <label><span>اسم العميل</span><input name="customer_name" value="<?= e($editingOrder['customer_name']) ?>" required></label>
                                <label><span>رقم الهاتف</span><input name="customer_phone" value="<?= e($editingOrder['customer_phone']) ?>" required></label>
                                <label><span>الولاية</span><input name="wilaya" value="<?= e($editingOrder['wilaya']) ?>" required></label>
                                <label><span>البلدية</span><input name="commune" value="<?= e($editingOrder['commune']) ?>" required></label>
                                <?php if ($editingOrder['status'] !== 'sold'): ?>
                                    <label><span>المبلغ الإجمالي (DZD)</span><input type="number" name="total_amount" min="0" step="0.01" value="<?= e((string) $editingOrder['total_amount']) ?>" required></label>
                                <?php else: ?>
                                    <p class="full-width"><strong>المبلغ الحالي:</strong> <?= formatMoney((float) $editingOrder['total_amount']) ?> — عدّل كمية أو سعر الصنف أدناه لتحديث المبيعات.</p>
                                <?php endif; ?>
                                <label class="full-width"><span>عنوان التوصيل</span><textarea name="delivery_address" rows="2" required><?= e($editingOrder['delivery_address']) ?></textarea></label>
                                <label class="full-width"><span>ملاحظات</span><textarea name="notes" rows="2"><?= e((string) ($editingOrder['notes'] ?? '')) ?></textarea></label>
                            </div>
                            <button class="btn btn-primary" type="submit">حفظ التعديلات</button>
                            <a class="btn btn-secondary" href="<?= e(urlFor('admin/orders.php')) ?>">إلغاء</a>
                        <?php if ($editingItems !== []): ?>
                            <h4>منتجات الطلب<?= $editingOrder['status'] === 'sold' ? ' — يمكن تعديل الكمية وسعر الوحدة' : '' ?></h4>
                            <div class="table-wrap"><table>
                                <thead><tr><th>المنتج</th><th>الرمز</th><th>المقاس</th><th>اللون</th><th>الكمية</th><th>سعر الوحدة</th><th>الإجمالي</th></tr></thead>
                                <tbody>
                                    <?php foreach ($editingItems as $item): ?>
                                        <tr>
                                            <td><?= e($item['product_name']) ?></td><td><?= e($item['sku']) ?></td><td><?= e($item['size_name']) ?></td><td><?= e($item['color_name'] ?: '-') ?></td>
                                            <?php if ($editingOrder['status'] === 'sold'): ?>
                                                <td><input type="number" min="0" name="items[<?= (int) $item['id'] ?>][quantity]" value="<?= (int) $item['quantity'] ?>" required></td>
                                                <td><input type="number" min="0" step="0.01" name="items[<?= (int) $item['id'] ?>][unit_price]" value="<?= e((string) $item['unit_price']) ?>" required></td>
                                            <?php else: ?>
                                                <td><?= (int) $item['quantity'] ?></td><td><?= formatMoney((float) $item['unit_price']) ?></td>
                                            <?php endif; ?>
                                            <td><?= formatMoney((float) $item['subtotal']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table></div>
                        <?php endif; ?>
                        </form>
                    </section>
                <?php endif; ?>
                <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>المرجع</th>
                            <th>المنتج والكمية</th>
                            <th>اسم العميل</th>
                            <th>رقم الهاتف</th>
                            <th>الحالة</th>
                            <th>المبلغ</th>
                            <th>النتيجة</th>
                            <th>إجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $order): ?>
                            <tr>
                                <td><?= e($order['order_reference']) ?></td>
                                <td><?= e((string) ($order['order_products'] ?: '-')) ?></td>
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
                                <td>
                                    <div class="product-actions">
                                        <a class="btn btn-secondary" href="<?= e(urlFor('admin/orders.php?edit=' . (int) $order['id'])) ?>">تعديل</a>
                                        <form method="post" onsubmit="return confirm('سيتم حذف الطلب نهائياً. هل تريد المتابعة؟');">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="delete_order" value="1">
                                            <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                            <button class="btn btn-danger" type="submit">حذف</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($orders === []): ?>
                            <tr><td colspan="8">لا توجد طلبات مسجلة.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
