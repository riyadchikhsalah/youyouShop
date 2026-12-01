<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

$slug = trim((string) ($_GET['slug'] ?? ''));
$category = $slug !== '' ? getCategoryBySlug($slug) : null;

if ($category === null) {
    http_response_code(404);
    $siteTitle = 'القسم غير موجود | Youyou Shop';
    include __DIR__ . '/../includes/header.php';
    ?>
    <main class="page-shell">
        <div class="container">
            <div class="empty-state">
                <h1>القسم غير موجود</h1>
                <p>قد يكون هذا القسم غير متاح حالياً.</p>
                <a class="btn btn-primary" href="<?= e(urlFor()) ?>">العودة إلى الرئيسية</a>
            </div>
        </div>
    </main>
    <?php
    include __DIR__ . '/../includes/footer.php';
    exit;
}

$products = getProductsByCategory((int) $category['id']);
$siteTitle = $category['name_ar'] . ' | Youyou Shop';

include __DIR__ . '/../includes/header.php';
?>

<main class="page-shell">
    <section class="section">
        <div class="container">
            <div class="section-head">
                <div>
                    <span class="eyebrow">القسم</span>
                    <h1><?= e($category['name_ar']) ?></h1>
                </div>
                <a class="btn btn-secondary" href="<?= e(urlFor()) ?>">العودة إلى الرئيسية</a>
            </div>

            <?php if ($products === []): ?>
                <div class="empty-state">
                    <h2>لا توجد منتجات في هذا القسم حالياً</h2>
                    <p>ستظهر منتجات هذا القسم هنا فور إضافتها إلى المتجر.</p>
                </div>
            <?php else: ?>
                <div class="product-grid">
                    <?php foreach ($products as $product): ?>
                        <article class="product-card">
                            <div class="product-thumb">
                                <img src="<?= e($product['image_path']) ?>" alt="<?= e($product['name_ar']) ?>">
                                <?php if ((float) ($product['regular_price'] ?? 0) > productCurrentPrice($product)): ?>
                                    <span class="badge">خصم</span>
                                <?php endif; ?>
                            </div>
                            <div class="product-body">
                                <h2><?= e($product['name_ar']) ?></h2>
                                <p><?= e(mb_substr($product['short_description_ar'] ?? $product['description_ar'] ?? 'منتج فاخر من Youyou Shop', 0, 90, 'UTF-8')) ?>...</p>
                                <div class="product-price-row">
                                    <span class="price"><?= formatMoney(productCurrentPrice($product)) ?></span>
                                    <?php if ((float) ($product['regular_price'] ?? 0) > productCurrentPrice($product)): ?>
                                        <span class="old-price"><?= formatMoney((float) $product['regular_price']) ?></span>
                                    <?php endif; ?>
                                </div>
                                <a href="<?= e(productUrl($product['slug'])) ?>" class="btn btn-primary full">عرض المنتج</a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
</main>

<?php include __DIR__ . '/../includes/footer.php'; ?>
