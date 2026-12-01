<?php

declare(strict_types=1);

require_once __DIR__ . '/config/functions.php';

$newProducts = getLatestProducts(8);
$categories = getCategories();
$storeProductCount = getStoreProductCount();
$siteTitle = 'Youyou Shop | متجر رجالي أنيق';

include __DIR__ . '/includes/header.php';
?>

<main>
    <section class="hero">
        <div class="container hero-inner">
            <div class="hero-copy">
                <span class="eyebrow">ملابس رجالية</span>
                <h1>أسلوب فاخر يناسب يومك بكل ثقة.</h1>
                <p>اكتشف أحدث صيحات الملابس الرجالية من القمصان والجاكيتات والملابس اليومية والإكسسوارات المميزة، مع تصميم أنيق يليق برفاهيتك اليومية.</p>
                <div class="hero-actions">
                    <a class="btn btn-primary" href="#products">تسوق الآن</a>
                    <a class="btn btn-secondary" href="#products">منتجاتنا</a>
                </div>
                <div class="hero-stats">
                    <div>
                        <strong><?= $storeProductCount ?></strong>
                        <span>قطع فاخرة</span>
                    </div>
                    <div>
                        <strong>24/7</strong>
                        <span>خدمة متواصلة</span>
                    </div>
                </div>
            </div>
            <div class="hero-visual" aria-label="عرض ملابس رجالية">
                <div class="hero-card card-a"></div>
                <div class="hero-card card-b"></div>
            </div>
        </div>
    </section>

    <section class="section" id="categories">
        <div class="container">
            <div class="section-head">
                <span class="eyebrow">الأقسام</span>
                <h2>اكتشف مجموعتنا</h2>
            </div>
            <?php if (empty($categories)): ?>
                <div class="empty-state">
                    <h3>لا توجد أقسام متاحة حالياً</h3>
                    <p>سيتم إضافة الأقسام الجديدة فور إنشائها من لوحة التحكم.</p>
                </div>
            <?php else: ?>
                <div class="category-grid">
                    <?php foreach ($categories as $category): ?>
                        <a class="category-card" href="<?= e(urlFor('category/' . rawurlencode($category['slug']))) ?>" aria-label="<?= e('عرض منتجات ' . $category['name_ar']) ?>">
                            <span class="category-icon">Y</span>
                            <h3><?= e($category['name_ar']) ?></h3>
                            <p><?= e($category['slug']) ?></p>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="section" id="products">
        <div class="container">
            <div class="section-head">
                <span class="eyebrow">منتجاتنا</span>
                <h2>منتجاتنا</h2>
            </div>
            <?php if (empty($newProducts)): ?>
                <div class="empty-state">
                    <h3>لا توجد منتجات حالياً</h3>
                    <p>ستظهر المنتجات هنا فور إضافتها إلى المتجر.</p>
                </div>
            <?php else: ?>
                <div class="product-grid">
                    <?php foreach ($newProducts as $product): ?>
                        <article class="product-card">
                            <div class="product-thumb">
                                <img src="<?= e(normalizeAssetUrl($product['image_path'] ?? '')) ?>" alt="<?= e($product['name_ar']) ?>">
                                <?php if ((float) ($product['regular_price'] ?? 0) > productCurrentPrice($product)): ?>
                                    <span class="badge">خصم</span>
                                <?php endif; ?>
                            </div>
                            <div class="product-body">
                                <h3><?= e($product['name_ar']) ?></h3>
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

    <section class="promo-banner">
        <div class="container promo-box">
            <div>
                <span class="eyebrow light">تسوق ذكي</span>
                <h2>خصومات حصرية على ملابس الموسم</h2>
            </div>
            <a class="btn btn-light" href="#products">تصفّح الآن</a>
        </div>
    </section>

    <section class="section trust-section">
        <div class="container trust-grid">
            <div class="trust-card">
                <strong>توصيل سريع</strong>
                <span>خدمة توصيل موثوقة داخل المدن الكبرى</span>
            </div>
            <div class="trust-card">
                <strong>دفع عند الاستلام</strong>
                <span>طريقة دفع آمنة ومريحة لعملائنا</span>
            </div>
            <div class="trust-card">
                <strong>ضمان الجودة</strong>
                <span>اختيار دقيق للمواد والقطع المصنوعة بعناية</span>
            </div>
        </div>
    </section>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
