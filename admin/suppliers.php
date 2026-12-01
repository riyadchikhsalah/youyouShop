<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';
requireAdmin();

$pdo = db();
$statusMessage = '';
$statusError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $action = (string) ($_POST['supplier_action'] ?? '');
        $supplierId = (int) ($_POST['supplier_id'] ?? 0);
        $pdo->beginTransaction();
        if ($action === 'delete') {
            $delete = $pdo->prepare('DELETE FROM suppliers WHERE id = :id');
            $delete->execute([':id' => $supplierId]);
            if ($delete->rowCount() !== 1) {
                throw new InvalidArgumentException('المورد غير موجود.');
            }
            $pdo->commit();
            redirect('admin/suppliers.php?deleted=1');
        }

        if (!in_array($action, ['create', 'update'], true)) {
            throw new InvalidArgumentException('الإجراء المطلوب غير معروف.');
        }
        $name = trim((string) ($_POST['name'] ?? ''));
        $contactName = trim((string) ($_POST['contact_name'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $address = trim((string) ($_POST['address'] ?? ''));
        $city = trim((string) ($_POST['city'] ?? ''));
        $country = trim((string) ($_POST['country'] ?? 'Algeria'));
        $taxNumber = trim((string) ($_POST['tax_number'] ?? ''));
        $status = (string) ($_POST['status'] ?? 'active');
        if ($name === '' || !in_array($status, ['active', 'inactive'], true) || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            throw new InvalidArgumentException('أدخل اسم المورد وبريداً إلكترونياً صالحاً وحالة صحيحة.');
        }
        $values = [
            ':name' => $name,
            ':contact_name' => $contactName,
            ':phone' => $phone,
            ':email' => $email,
            ':address' => $address,
            ':city' => $city,
            ':country' => $country !== '' ? $country : 'Algeria',
            ':tax_number' => $taxNumber,
            ':status' => $status,
        ];
        if ($action === 'create') {
            $stmt = $pdo->prepare('INSERT INTO suppliers (name, contact_name, phone, email, address, city, country, tax_number, status) VALUES (:name, :contact_name, :phone, :email, :address, :city, :country, :tax_number, :status)');
            $stmt->execute($values);
        } else {
            if ($supplierId <= 0) {
                throw new InvalidArgumentException('المورد المحدد غير صحيح.');
            }
            $stmt = $pdo->prepare('UPDATE suppliers SET name = :name, contact_name = :contact_name, phone = :phone, email = :email, address = :address, city = :city, country = :country, tax_number = :tax_number, status = :status WHERE id = :id');
            $stmt->execute($values + [':id' => $supplierId]);
        }
        $pdo->commit();
        $statusMessage = $action === 'create' ? 'تمت إضافة المورد.' : 'تم تحديث بيانات المورد.';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $statusError = $e->getMessage();
    }
}

if (isset($_GET['deleted'])) {
    $statusMessage = 'تم حذف المورد نهائياً، مع الاحتفاظ بالمشتريات وربطها دون مورد.';
}
$editId = (int) ($_GET['edit'] ?? 0);
$editing = null;
if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM suppliers WHERE id = :id');
    $stmt->execute([':id' => $editId]);
    $editing = $stmt->fetch() ?: null;
}
$suppliers = $pdo->query('SELECT s.*, COUNT(p.id) AS purchases_count FROM suppliers s LEFT JOIN purchases p ON p.supplier_id = s.id GROUP BY s.id ORDER BY s.name')->fetchAll();
$siteTitle = 'الموردون | Youyou Shop';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title><?= e($siteTitle) ?></title><link rel="stylesheet" href="<?= e(assetUrl('css/style.css')) ?>?v=20261120084635"></head>
<body class="admin-body">
    <?php include __DIR__ . '/../includes/admin-header.php'; ?>
    <main class="admin-main"><div class="container admin-shell">
        <?php if ($statusMessage !== ''): ?><div class="alert alert-success"><?= e($statusMessage) ?></div><?php endif; ?>
        <?php if ($statusError !== ''): ?><div class="alert alert-error"><?= e($statusError) ?></div><?php endif; ?>
        <div class="panel"><h2><?= $editing ? 'تعديل المورد' : 'إضافة مورد' ?></h2>
            <form method="post" class="admin-form"><?= csrfField() ?>
                <input type="hidden" name="supplier_action" value="<?= $editing ? 'update' : 'create' ?>">
                <?php if ($editing): ?><input type="hidden" name="supplier_id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
                <div class="field-grid">
                    <label><span>اسم المورد</span><input name="name" value="<?= e((string) ($editing['name'] ?? '')) ?>" required></label>
                    <label><span>اسم جهة الاتصال</span><input name="contact_name" value="<?= e((string) ($editing['contact_name'] ?? '')) ?>"></label>
                    <label><span>الهاتف</span><input name="phone" value="<?= e((string) ($editing['phone'] ?? '')) ?>"></label>
                    <label><span>البريد الإلكتروني</span><input type="email" name="email" value="<?= e((string) ($editing['email'] ?? '')) ?>"></label>
                    <label><span>المدينة</span><input name="city" value="<?= e((string) ($editing['city'] ?? '')) ?>"></label>
                    <label><span>الدولة</span><input name="country" value="<?= e((string) ($editing['country'] ?? 'Algeria')) ?>"></label>
                    <label><span>الرقم الضريبي</span><input name="tax_number" value="<?= e((string) ($editing['tax_number'] ?? '')) ?>"></label>
                    <label><span>الحالة</span><select name="status"><option value="active" <?= ($editing['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>نشط</option><option value="inactive" <?= ($editing['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>غير نشط</option></select></label>
                    <label class="full-width"><span>العنوان</span><textarea name="address" rows="2"><?= e((string) ($editing['address'] ?? '')) ?></textarea></label>
                </div>
                <button class="btn btn-primary" type="submit"><?= $editing ? 'حفظ التعديلات' : 'إضافة المورد' ?></button>
                <?php if ($editing): ?><a class="btn btn-secondary" href="<?= e(urlFor('admin/suppliers.php')) ?>">إلغاء</a><?php endif; ?>
            </form>
        </div>
        <div class="panel"><h2>قائمة الموردين</h2><div class="table-wrap"><table>
            <thead><tr><th>المورد</th><th>جهة الاتصال</th><th>الهاتف</th><th>البريد</th><th>المشتريات</th><th>الحالة</th><th>الإجراءات</th></tr></thead>
            <tbody><?php foreach ($suppliers as $supplier): ?><tr>
                <td><?= e($supplier['name']) ?></td><td><?= e($supplier['contact_name'] ?: '-') ?></td><td><?= e($supplier['phone'] ?: '-') ?></td><td><?= e($supplier['email'] ?: '-') ?></td><td><?= (int) $supplier['purchases_count'] ?></td><td><?= $supplier['status'] === 'active' ? 'نشط' : 'غير نشط' ?></td>
                <td><div class="product-actions"><a class="btn btn-secondary" href="<?= e(urlFor('admin/suppliers.php?edit=' . (int) $supplier['id'])) ?>">تعديل</a>
                    <form method="post" onsubmit="return confirm('سيتم حذف المورد، وستبقى المشتريات محفوظة دون مورد. متابعة؟');"><?= csrfField() ?><input type="hidden" name="supplier_action" value="delete"><input type="hidden" name="supplier_id" value="<?= (int) $supplier['id'] ?>"><button class="btn btn-danger" type="submit">حذف نهائي</button></form>
                </div></td>
            </tr><?php endforeach; ?><?php if ($suppliers === []): ?><tr><td colspan="7">لا يوجد موردون مسجلون.</td></tr><?php endif; ?></tbody>
        </table></div></div>
    </div></main>
</body>
</html>
