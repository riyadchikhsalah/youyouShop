<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';
requireAdmin();

$pdo = db();
$statusMessage = '';
$statusError = '';
$generatedMonthlyReports = generateMissingMonthlyReports();
if ($generatedMonthlyReports > 0) {
    $statusMessage = 'تم إنشاء ' . $generatedMonthlyReports . ' تقرير شهري تلقائياً.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $action = (string) ($_POST['report_action'] ?? '');
        $reportId = (int) ($_POST['report_id'] ?? 0);
        $pdo->beginTransaction();
        if ($action === 'delete') {
            $delete = $pdo->prepare('DELETE FROM manual_reports WHERE id = :id');
            $delete->execute([':id' => $reportId]);
            if ($delete->rowCount() !== 1) {
                throw new InvalidArgumentException('التقرير غير موجود.');
            }
            $pdo->commit();
            redirect('admin/reports.php?deleted=1');
        }
        if (!in_array($action, ['create', 'update'], true)) {
            throw new InvalidArgumentException('الإجراء المطلوب غير معروف.');
        }
        $title = trim((string) ($_POST['title'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $reportDate = trim((string) ($_POST['report_date'] ?? ''));
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $reportDate);
        if ($title === '' || !$date || $date->format('Y-m-d') !== $reportDate) {
            throw new InvalidArgumentException('أدخل عنواناً وتاريخاً صالحين للتقرير.');
        }
        if ($action === 'create') {
            $stmt = $pdo->prepare('INSERT INTO manual_reports (title, description, report_date, created_by) VALUES (:title, :description, :report_date, :created_by)');
            $stmt->execute([
                ':title' => $title,
                ':description' => $description,
                ':report_date' => $reportDate,
                ':created_by' => $_SESSION['admin_id'] ?? null,
            ]);
        } else {
            if ($reportId <= 0) {
                throw new InvalidArgumentException('التقرير المحدد غير صحيح.');
            }
            $stmt = $pdo->prepare('UPDATE manual_reports SET title = :title, description = :description, report_date = :report_date WHERE id = :id');
            $stmt->execute([
                ':title' => $title,
                ':description' => $description,
                ':report_date' => $reportDate,
                ':id' => $reportId,
            ]);
        }
        $pdo->commit();
        $statusMessage = $action === 'create' ? 'تمت إضافة التقرير.' : 'تم تحديث التقرير.';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $statusError = $e->getMessage();
    }
}

if (isset($_GET['deleted'])) {
    $statusMessage = 'تم حذف التقرير نهائياً.';
}
$editId = (int) ($_GET['edit'] ?? 0);
$editing = null;
if ($editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM manual_reports WHERE id = :id');
    $stmt->execute([':id' => $editId]);
    $editing = $stmt->fetch() ?: null;
}
$reports = $pdo->query('SELECT * FROM manual_reports ORDER BY report_date DESC, id DESC')->fetchAll();
$siteTitle = 'التقارير | Youyou Shop';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title><?= e($siteTitle) ?></title><link rel="stylesheet" href="<?= e(assetUrl('css/style.css')) ?>?v=20261120084635"></head>
<body class="admin-body">
    <?php include __DIR__ . '/../includes/admin-header.php'; ?>
    <main class="admin-main"><div class="container admin-shell">
        <?php if ($statusMessage !== ''): ?><div class="alert alert-success"><?= e($statusMessage) ?></div><?php endif; ?>
        <?php if ($statusError !== ''): ?><div class="alert alert-error"><?= e($statusError) ?></div><?php endif; ?>
        <div class="panel"><h2><?= $editing ? 'تعديل التقرير' : 'إضافة تقرير يدوي' ?></h2>
            <form method="post" class="admin-form"><?= csrfField() ?>
                <input type="hidden" name="report_action" value="<?= $editing ? 'update' : 'create' ?>">
                <?php if ($editing): ?><input type="hidden" name="report_id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
                <div class="field-grid">
                    <label><span>عنوان التقرير</span><input name="title" value="<?= e((string) ($editing['title'] ?? '')) ?>" required></label>
                    <label><span>تاريخ التقرير</span><input type="date" name="report_date" value="<?= e((string) ($editing['report_date'] ?? date('Y-m-d'))) ?>" required></label>
                    <label class="full-width"><span>التفاصيل</span><textarea name="description" rows="5"><?= e((string) ($editing['description'] ?? '')) ?></textarea></label>
                </div>
                <button class="btn btn-primary" type="submit"><?= $editing ? 'حفظ تعديلات التقرير' : 'إضافة التقرير' ?></button>
                <?php if ($editing): ?><a class="btn btn-secondary" href="<?= e(urlFor('admin/reports.php')) ?>">إلغاء</a><?php endif; ?>
            </form>
        </div>
        <div class="panel"><h2>التقارير اليدوية والشهرية</h2><div class="table-wrap"><table>
            <thead><tr><th>النوع</th><th>التاريخ</th><th>عنوان التقرير</th><th>التفاصيل</th><th>الإجراءات</th></tr></thead>
            <tbody><?php foreach ($reports as $report): ?><tr>
                <td><?= $report['report_type'] === 'monthly' ? 'شهري تلقائي' : 'يدوي' ?></td>
                <td><?= e($report['report_date']) ?></td><td><?= e($report['title']) ?></td><td><?= nl2br(e((string) ($report['description'] ?? ''))) ?></td>
                <td><div class="product-actions"><a class="btn btn-secondary" href="<?= e(urlFor('admin/reports.php?edit=' . (int) $report['id'])) ?>">تعديل</a>
                    <form method="post" onsubmit="return confirm('هل تريد حذف هذا التقرير نهائياً؟');"><?= csrfField() ?><input type="hidden" name="report_action" value="delete"><input type="hidden" name="report_id" value="<?= (int) $report['id'] ?>"><button class="btn btn-danger" type="submit">حذف نهائي</button></form>
                </div></td>
                    </tr><?php endforeach; ?><?php if ($reports === []): ?><tr><td colspan="5">لا توجد تقارير حالياً.</td></tr><?php endif; ?></tbody>
        </table></div></div>
    </div></main>
</body>
</html>
