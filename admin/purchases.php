<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';
requireAdmin();

$pdo = db();
$statusMessage = '';
$statusError = '';
$validStatuses = ['draft', 'ordered', 'partially_received', 'received', 'cancelled'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $action = (string) ($_POST['purchase_action'] ?? '');
        $purchaseId = (int) ($_POST['purchase_id'] ?? 0);
        $pdo->beginTransaction();

        if ($action === 'delete') {
            if ($purchaseId <= 0) {
                throw new InvalidArgumentException('المشتريات المحددة غير صحيحة.');
            }
            $receiptStmt = $pdo->prepare('SELECT id FROM purchase_receipts WHERE purchase_id = :id');
            $receiptStmt->execute([':id' => $purchaseId]);
            $receiptIds = $receiptStmt->fetchAll(PDO::FETCH_COLUMN);
            if ($receiptIds !== []) {
                $placeholders = implode(',', array_fill(0, count($receiptIds), '?'));
                $pdo->prepare("DELETE FROM purchase_receipts WHERE id IN ($placeholders)")->execute($receiptIds);
            }
            $pdo->prepare('DELETE FROM purchase_items WHERE purchase_id = :id')->execute([':id' => $purchaseId]);
            $delete = $pdo->prepare('DELETE FROM purchases WHERE id = :id');
            $delete->execute([':id' => $purchaseId]);
            if ($delete->rowCount() !== 1) {
                throw new InvalidArgumentException('المشتريات غير موجودة.');
            }
            $pdo->commit();
            redirect('admin/purchases.php?deleted=1');
        }

        if (!in_array($action, ['create', 'update'], true)) {
            throw new InvalidArgumentException('الإجراء المطلوب غير معروف.');
        }
        $reference = trim((string) ($_POST['purchase_reference'] ?? ''));
        $supplierId = (int) ($_POST['supplier_id'] ?? 0);
        $purchaseDate = str_replace('T', ' ', trim((string) ($_POST['purchase_date'] ?? '')));
        $expectedDate = str_replace('T', ' ', trim((string) ($_POST['expected_delivery_date'] ?? '')));
        $status = (string) ($_POST['status'] ?? 'draft');
        $notes = trim((string) ($_POST['notes'] ?? ''));
        if ($reference === '' || $purchaseDate === '' || !in_array($status, $validStatuses, true)) {
            throw new InvalidArgumentException('أدخل مرجعاً وتاريخاً وحالة صحيحة للمشتريات.');
        }
        if ($supplierId > 0) {
            $supplierCheck = $pdo->prepare('SELECT id FROM suppliers WHERE id = :id');
            $supplierCheck->execute([':id' => $supplierId]);
            if (!$supplierCheck->fetchColumn()) {
                throw new InvalidArgumentException('المورد المحدد غير موجود.');
            }
        }
        $supplierValue = $supplierId > 0 ? $supplierId : null;
        if ($action === 'create') {
            $insert = $pdo->prepare('INSERT INTO purchases (supplier_id, purchase_reference, purchase_date, expected_delivery_date, status, notes, created_by) VALUES (:supplier_id, :reference, :purchase_date, :expected_date, :status, :notes, :created_by)');
            $insert->execute([
                ':supplier_id' => $supplierValue,
                ':reference' => $reference,
                ':purchase_date' => $purchaseDate,
                ':expected_date' => $expectedDate !== '' ? $expectedDate : null,
                ':status' => $status,
                ':notes' => $notes,
                ':created_by' => $_SESSION['admin_id'] ?? null,
            ]);
            $purchaseId = (int) $pdo->lastInsertId();
        } else {
            if ($purchaseId <= 0) {
                throw new InvalidArgumentException('المشتريات المحددة غير صحيحة.');
            }
            $update = $pdo->prepare('UPDATE purchases SET supplier_id = :supplier_id, purchase_reference = :reference, purchase_date = :purchase_date, expected_delivery_date = :expected_date, status = :status, notes = :notes WHERE id = :id');
            $update->execute([
                ':supplier_id' => $supplierValue,
                ':reference' => $reference,
                ':purchase_date' => $purchaseDate,
                ':expected_date' => $expectedDate !== '' ? $expectedDate : null,
                ':status' => $status,
                ':notes' => $notes,
                ':id' => $purchaseId,
            ]);
        }

        $existingItems = [];
        $itemLookup = $pdo->prepare('SELECT id, variant_id, quantity_received FROM purchase_items WHERE purchase_id = :purchase_id');
        $itemLookup->execute([':purchase_id' => $purchaseId]);
        $variantIds = [];
        foreach ($itemLookup->fetchAll() as $item) {
            $existingItems[(int) $item['id']] = $item;
            if ($item['variant_id'] !== null) {
                $variantIds[(int) $item['variant_id']] = true;
            }
        }
        $itemUpdate = $pdo->prepare('UPDATE purchase_items SET quantity_ordered = :quantity, unit_cost = :cost, total_cost = :total WHERE id = :id AND purchase_id = :purchase_id');
        foreach (($_POST['items'] ?? []) as $itemId => $values) {
            $itemId = (int) $itemId;
            if (!isset($existingItems[$itemId])) {
                throw new InvalidArgumentException('أحد أصناف المشتريات غير صحيح.');
            }
            $quantity = filter_var($values['quantity'] ?? null, FILTER_VALIDATE_INT);
            $cost = trim((string) ($values['unit_cost'] ?? ''));
            if ($quantity === false || $quantity === null || $quantity < (int) $existingItems[$itemId]['quantity_received'] || !is_numeric($cost) || (float) $cost < 0) {
                throw new InvalidArgumentException('أدخل كمية وتكلفة صحيحتين لصنف المشتريات.');
            }
            $itemUpdate->execute([
                ':quantity' => $quantity,
                ':cost' => (float) $cost,
                ':total' => $quantity * (float) $cost,
                ':id' => $itemId,
                ':purchase_id' => $purchaseId,
            ]);
        }

        $newItems = $_POST['new_items'] ?? [];
        foreach ($newItems as $newItem) {
            $variantId = (int) ($newItem['variant_id'] ?? 0);
            if ($variantId <= 0) {
                continue;
            }
            $quantity = filter_var($newItem['quantity'] ?? null, FILTER_VALIDATE_INT);
            $cost = trim((string) ($newItem['unit_cost'] ?? ''));
            if ($quantity === false || $quantity === null || $quantity <= 0 || !is_numeric($cost) || (float) $cost < 0) {
                throw new InvalidArgumentException('أدخل كمية وتكلفة صحيحتين للصنف الجديد.');
            }
            if (isset($variantIds[$variantId])) {
                throw new InvalidArgumentException('لا تكرر المقاس نفسه؛ عدّل الكمية في صف واحد.');
            }
            $variantIds[$variantId] = true;
            $variantCheck = $pdo->prepare('SELECT id FROM product_variants WHERE id = :id');
            $variantCheck->execute([':id' => $variantId]);
            if (!$variantCheck->fetchColumn()) {
                throw new InvalidArgumentException('أحد متغيرات المنتج غير موجود.');
            }
            $itemInsert = $pdo->prepare('INSERT INTO purchase_items (purchase_id, variant_id, quantity_ordered, unit_cost, total_cost) VALUES (:purchase_id, :variant_id, :quantity, :cost, :total)');
            $itemInsert->execute([
                ':purchase_id' => $purchaseId,
                ':variant_id' => $variantId,
                ':quantity' => $quantity,
                ':cost' => (float) $cost,
                ':total' => $quantity * (float) $cost,
            ]);
        }

        $pdo->commit();
        $statusMessage = $action === 'create' ? 'تمت إضافة المشتريات.' : 'تم تحديث المشتريات.';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $statusError = $e->getMessage();
    }
}

if (isset($_GET['deleted'])) {
    $statusMessage = 'تم حذف المشتريات نهائياً.';
}
$editId = (int) ($_GET['edit'] ?? 0);
$editing = null;
$editingItems = [];
if ($editId > 0) {
    $editStmt = $pdo->prepare('SELECT * FROM purchases WHERE id = :id');
    $editStmt->execute([':id' => $editId]);
    $editing = $editStmt->fetch() ?: null;
    if ($editing) {
        $itemsStmt = $pdo->prepare(
            'SELECT pi.*, COALESCE(p.name_ar, "منتج محذوف") AS name_ar, COALESCE(pv.sku, pi.variant_id) AS sku,
                    CASE WHEN cat.slug = "accessories" THEN "" ELSE COALESCE(s.name_ar, "") END AS size_name, c.name_ar AS color_name
             FROM purchase_items pi LEFT JOIN product_variants pv ON pv.id = pi.variant_id
             LEFT JOIN products p ON p.id = pv.product_id LEFT JOIN categories cat ON cat.id = p.category_id
             LEFT JOIN sizes s ON s.id = pv.size_id LEFT JOIN colors c ON c.id = pv.color_id
             WHERE pi.purchase_id = :id ORDER BY pi.id'
        );
        $itemsStmt->execute([':id' => $editId]);
        $editingItems = $itemsStmt->fetchAll();
    }
}
$suppliers = $pdo->query('SELECT id, name FROM suppliers ORDER BY name')->fetchAll();
$variants = $pdo->query(
    'SELECT pv.id, pv.sku, p.name_ar, CASE WHEN cat.slug = "accessories" THEN "" ELSE COALESCE(s.name_ar, "") END AS size_name,
            c.name_ar AS color_name
     FROM product_variants pv JOIN products p ON p.id = pv.product_id
     LEFT JOIN categories cat ON cat.id = p.category_id
     LEFT JOIN sizes s ON s.id = pv.size_id LEFT JOIN colors c ON c.id = pv.color_id
     ORDER BY p.name_ar, s.sort_order, c.sort_order'
)->fetchAll();
$purchases = $pdo->query('SELECT p.*, s.name AS supplier_name, (SELECT COUNT(*) FROM purchase_items pi WHERE pi.purchase_id = p.id) AS item_count FROM purchases p LEFT JOIN suppliers s ON s.id = p.supplier_id ORDER BY p.purchase_date DESC, p.id DESC')->fetchAll();
$siteTitle = 'إدارة المشتريات | Youyou Shop';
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
    <main class="admin-main"><div class="container admin-shell">
        <?php if ($statusMessage !== ''): ?><div class="alert alert-success"><?= e($statusMessage) ?></div><?php endif; ?>
        <?php if ($statusError !== ''): ?><div class="alert alert-error"><?= e($statusError) ?></div><?php endif; ?>
        <div class="panel">
            <h2><?= $editing ? 'تعديل المشتريات' : 'إضافة مشتريات' ?></h2>
            <form method="post" class="admin-form">
                <?= csrfField() ?>
                <input type="hidden" name="purchase_action" value="<?= $editing ? 'update' : 'create' ?>">
                <?php if ($editing): ?><input type="hidden" name="purchase_id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
                <div class="field-grid">
                    <label><span>مرجع المشتريات</span><input name="purchase_reference" value="<?= e((string) ($editing['purchase_reference'] ?? '')) ?>" required></label>
                    <label><span>المورد</span><select name="supplier_id"><option value="0">بدون مورد</option><?php foreach ($suppliers as $supplier): ?><option value="<?= (int) $supplier['id'] ?>" <?= (int) ($editing['supplier_id'] ?? 0) === (int) $supplier['id'] ? 'selected' : '' ?>><?= e($supplier['name']) ?></option><?php endforeach; ?></select></label>
                    <label><span>تاريخ الشراء</span><input type="datetime-local" name="purchase_date" value="<?= e(isset($editing['purchase_date']) ? date('Y-m-d\TH:i', strtotime($editing['purchase_date'])) : date('Y-m-d\TH:i')) ?>" required></label>
                    <label><span>التسليم المتوقع</span><input type="datetime-local" name="expected_delivery_date" value="<?= e(!empty($editing['expected_delivery_date']) ? date('Y-m-d\TH:i', strtotime($editing['expected_delivery_date'])) : '') ?>"></label>
                    <label><span>الحالة</span><select name="status"><?php foreach ($validStatuses as $value): ?><option value="<?= e($value) ?>" <?= ($editing['status'] ?? 'draft') === $value ? 'selected' : '' ?>><?= e($value) ?></option><?php endforeach; ?></select></label>
                    <label class="full-width"><span>ملاحظات</span><textarea name="notes" rows="2"><?= e((string) ($editing['notes'] ?? '')) ?></textarea></label>
                </div>
                <h3>الأصناف</h3>
                <?php foreach ($editingItems as $item): ?>
                    <div class="field-grid purchase-item-row">
                        <label><span>الصنف</span><input value="<?= e(trim($item['name_ar'] . ' ' . $item['size_name'] . ' ' . $item['color_name'] . ' (' . $item['sku'] . ')')) ?>" disabled></label>
                        <label><span>الكمية المطلوبة</span><input type="number" min="0" name="items[<?= (int) $item['id'] ?>][quantity]" value="<?= (int) $item['quantity_ordered'] ?>"></label>
                        <label><span>تكلفة الوحدة</span><input type="number" min="0" step="0.01" name="items[<?= (int) $item['id'] ?>][unit_cost]" value="<?= e((string) $item['unit_cost']) ?>"></label>
                    </div>
                <?php endforeach; ?>
                <?php for ($row = 0; $row < 3; $row++): ?>
                    <div class="field-grid purchase-item-row">
                        <label><span>إضافة صنف</span><select name="new_items[<?= $row ?>][variant_id]"><option value="0">اختر المنتج</option><?php foreach ($variants as $variant): ?><option value="<?= (int) $variant['id'] ?>"><?= e(trim($variant['name_ar'] . ' ' . $variant['size_name'] . ' ' . $variant['color_name'] . ' (' . $variant['sku'] . ')')) ?></option><?php endforeach; ?></select></label>
                        <label><span>الكمية</span><input type="number" min="1" name="new_items[<?= $row ?>][quantity]"></label>
                        <label><span>تكلفة الوحدة</span><input type="number" min="0" step="0.01" name="new_items[<?= $row ?>][unit_cost]"></label>
                    </div>
                <?php endfor; ?>
                <button class="btn btn-primary" type="submit"><?= $editing ? 'حفظ تعديلات المشتريات' : 'إضافة المشتريات' ?></button>
                <?php if ($editing): ?><a class="btn btn-secondary" href="<?= e(urlFor('admin/purchases.php')) ?>">إلغاء</a><?php endif; ?>
            </form>
        </div>
        <div class="panel"><h2>قائمة المشتريات</h2><div class="table-wrap"><table>
            <thead><tr><th>المرجع</th><th>المورد</th><th>التاريخ</th><th>الحالة</th><th>الأصناف</th><th>الإجراءات</th></tr></thead>
            <tbody><?php foreach ($purchases as $purchase): ?><tr>
                <td><?= e($purchase['purchase_reference']) ?></td><td><?= e($purchase['supplier_name'] ?: '-') ?></td><td><?= e($purchase['purchase_date']) ?></td><td><?= e($purchase['status']) ?></td><td><?= (int) $purchase['item_count'] ?></td>
                <td><div class="product-actions"><a class="btn btn-secondary" href="<?= e(urlFor('admin/purchases.php?edit=' . (int) $purchase['id'])) ?>">تعديل</a>
                    <form method="post" onsubmit="return confirm('سيتم حذف المشتريات وسجلات استلامها نهائياً، مع بقاء حركات المخزون. متابعة؟');"><?= csrfField() ?><input type="hidden" name="purchase_action" value="delete"><input type="hidden" name="purchase_id" value="<?= (int) $purchase['id'] ?>"><button class="btn btn-danger" type="submit">حذف نهائي</button></form>
                </div></td>
            </tr><?php endforeach; ?><?php if ($purchases === []): ?><tr><td colspan="6">لا توجد مشتريات مسجلة.</td></tr><?php endif; ?></tbody>
        </table></div></div>
    </div></main>
</body>
</html>
