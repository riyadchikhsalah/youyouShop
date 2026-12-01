<?php

declare(strict_types=1);

require_once __DIR__ . '/config/functions.php';

$reference = trim((string) ($_GET['reference'] ?? ''));
$siteTitle = 'تم إرسال الطلب | Youyou Shop';
include __DIR__ . '/includes/header.php';
?>

<main class="container page-shell">
    <section class="success-box">
        <h1>تم تسجيل طلبك بنجاح</h1>
        <p>شكرًا لك على ثقتك في Youyou Shop.</p>
        <p>رقم الطلب: <strong><?= e($reference !== '' ? $reference : '---') ?></strong></p>
        <p>سيتم التواصل معك لتأكيد الطلب وتحديد موعد التوصيل.</p>
        <a class="btn btn-primary" href="<?= e(urlFor()) ?>">العودة للرئيسية</a>
    </section>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
