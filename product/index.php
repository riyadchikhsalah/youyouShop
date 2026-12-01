<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

$slug = trim((string) ($_GET['slug'] ?? ''));
$product = getProductBySlug($slug);
if (!$product) {
    http_response_code(404);
    echo '<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="UTF-8"><title>المنتج غير موجود</title></head><body><h1>المنتج غير موجود</h1></body></html>';
    exit;
}

$images = getProductImages((int) $product['id']);
$variants = getProductVariants((int) $product['id']);
$productColors = getProductColors((int) $product['id']);
$isAccessories = $product['category_slug'] === 'accessories';
$productAvailableStock = array_sum(array_map(
    static fn (array $variant): int => (int) ($variant['available_stock'] ?? 0),
    $variants
));
$allowedShoeSizes = ['35', '36', '37', '38', '39', '40', '41', '42', '43'];
$sizeVariants = array_values(array_filter(
    $variants,
    static function (array $variant) use ($product, $allowedShoeSizes): bool {
        if (empty($variant['size_id'])) {
            return false;
        }
        $sizeName = (string) ($variant['size_name_ar'] ?: $variant['size_name_en']);
        return $product['category_slug'] === 'shoes'
            ? in_array($sizeName, $allowedShoeSizes, true)
            : preg_match('/^\d+$/', $sizeName) !== 1;
    }
));
$canOrderProduct = $isAccessories ? $variants !== [] : $sizeVariants !== [];
$related = getRelatedProducts((int) $product['id'], 4);
$siteTitle = $product['name_ar'] . ' | Youyou Shop';

include __DIR__ . '/../includes/header.php';
?>

<main class="container page-shell">
    <section class="product-detail">
        <div class="gallery-panel">
            <div class="product-gallery-frame">
                <div class="main-image-wrap">
                    <img id="product-main-image" src="<?= e(normalizeAssetUrl($images[0]['image_path'] ?? '')) ?>" alt="<?= e($product['name_ar']) ?>">
                </div>
            </div>
            <?php if (count($images) > 1): ?>
                <div class="thumbs-grid">
                    <?php foreach ($images as $image): ?>
                        <button class="gallery-thumb <?= !empty($image['is_primary']) ? 'is-active' : '' ?>" type="button" data-image-src="<?= e(normalizeAssetUrl($image['image_path'] ?? '')) ?>" data-image-alt="<?= e((string) ($image['alt_text'] ?: $product['name_ar'])) ?>" aria-label="عرض صورة أخرى">
                            <img src="<?= e(normalizeAssetUrl($image['image_path'] ?? '')) ?>" alt="">
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="product-info">
            <span class="eyebrow">Youyou Shop</span>
            <h1><?= e($product['name_ar']) ?></h1>
            <div class="product-price-row">
                <span class="price"><?= formatMoney(productCurrentPrice($product)) ?></span>
                <?php if ((float) ($product['regular_price'] ?? 0) > productCurrentPrice($product)): ?>
                    <span class="old-price"><?= formatMoney((float) $product['regular_price']) ?></span>
                <?php endif; ?>
            </div>
            <p class="product-description"><?= e($product['short_description_ar'] ?? $product['description_ar'] ?? 'منتج فاخر من متجر Youyou Shop.') ?></p>

            <div class="product-meta">
                <span><strong>التوفر:</strong> <?= e($productAvailableStock > 0 ? 'متوفر في المخزن' : 'غير متوفر فورياً') ?></span>
                <span><strong>الشحن:</strong> خلال 24 إلى 72 ساعة</span>
            </div>

            <?php if (!$canOrderProduct): ?>
                <div class="alert alert-error"><?= $isAccessories ? 'هذا المنتج غير متاح للطلب حالياً. يرجى التواصل معنا أو المحاولة لاحقاً.' : 'لم يتم تحديد مقاسات صالحة لهذا المنتج بعد. يرجى التواصل معنا أو المحاولة لاحقاً.' ?></div>
            <?php else: ?>
                <form action="<?= e(urlFor('checkout.php')) ?>" method="post" class="order-form product-order-form" data-product-order-form>
                    <?= csrfField() ?>
                    <input type="hidden" name="order_mode" value="single">
                    <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                    <?php if ($isAccessories): ?>
                        <input type="hidden" name="variant_id" value="0">
                    <?php endif; ?>
                    <div class="field-grid">
                        <?php if (!$isAccessories): ?>
                            <label>
                                <span>اختر المقاس</span>
                                <select name="variant_id" required data-cart-variant>
                                    <option value="">اختر المقاس</option>
                                    <?php foreach ($sizeVariants as $variant): ?>
                                        <?php $sizeName = (string) ($variant['size_name_ar'] ?: $variant['size_name_en']); ?>
                                        <option value="<?= (int) $variant['id'] ?>" data-size-name="<?= e($sizeName) ?>"><?= e($sizeName) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        <?php endif; ?>
                        <?php if ($productColors !== []): ?>
                            <fieldset class="product-color-picker full-width">
                                <legend>اللون</legend>
                                <div class="product-color-choices">
                                    <?php foreach ($productColors as $color): ?>
                                        <label class="product-color-choice">
                                            <input type="radio" name="product_color_id" value="<?= (int) $color['id'] ?>" required data-product-color>
                                            <i style="--swatch-color: <?= e($color['hex_code']) ?>"></i>
                                            <span><?= e($color['name_ar']) ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </fieldset>
                        <?php endif; ?>
                        <label>
                            <span>الكمية</span>
                            <input type="number" name="quantity" value="1" min="1" max="10" required data-cart-quantity>
                        </label>
                        <label>
                            <span>الاسم الكامل</span>
                            <input type="text" name="full_name" required>
                        </label>
                        <label>
                            <span>رقم الهاتف</span>
                            <input type="tel" name="phone" required>
                        </label>
                        <label>
                            <span>الولاية</span>
                            <input type="text" name="wilaya" required>
                        </label>
                        <label>
                            <span>البلدية</span>
                            <input type="text" name="commune" required>
                        </label>
                        <label class="full-width">
                            <span>العنوان الكامل</span>
                            <textarea name="address" rows="3"></textarea>
                        </label>
                    </div>
                    <div class="product-order-actions">
                        <button class="btn btn-primary large" type="submit">شراء هذا المنتج</button>
                        <button class="btn btn-secondary large" type="button" data-add-to-cart>إضافة إلى طلبياتك</button>
                    </div>
                    <p class="cart-message" data-product-cart-message aria-live="polite"></p>
                </form>
            <?php endif; ?>
        </div>
    </section>

    <section class="details-grid container">
        <div class="info-block">
            <h3>وصف المنتج</h3>
            <p><?= e($product['description_ar'] ?? 'منتج أنيق وفاخر مناسب للارتداء اليومي والمناسبات الرسمية.') ?></p>
        </div>
    </section>

    <section class="section container">
        <div class="section-head">
            <span class="eyebrow">منتجات ذات صلة</span>
            <h2>قد تعجبك هذه القطع</h2>
        </div>
        <?php if (empty($related)): ?>
            <div class="empty-state">
                <h3>لا توجد منتجات ذات صلة</h3>
                <p>اكتشف القطع المختارة في الصفحة الرئيسية لتستكمل التسوق.</p>
            </div>
        <?php else: ?>
            <div class="product-grid">
                <?php foreach ($related as $item): ?>
                    <article class="product-card">
                        <div class="product-thumb">
                            <img src="<?= e(normalizeAssetUrl($item['image_path'] ?? '')) ?>" alt="<?= e($item['name_ar']) ?>">
                        </div>
                        <div class="product-body">
                            <h3><?= e($item['name_ar']) ?></h3>
                            <div class="product-price-row">
                                <span class="price"><?= formatMoney(productCurrentPrice($item)) ?></span>
                            </div>
                            <a href="<?= e(productUrl($item['slug'])) ?>" class="btn btn-primary full">عرض المنتج</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</main>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('.gallery-thumb').forEach((thumb) => {
            thumb.addEventListener('click', () => {
                const mainImage = document.getElementById('product-main-image');
                mainImage.src = thumb.dataset.imageSrc;
                mainImage.alt = thumb.dataset.imageAlt;
                document.querySelectorAll('.gallery-thumb').forEach((item) => item.classList.remove('is-active'));
                thumb.classList.add('is-active');
            });
        });

        const orderForm = document.querySelector('[data-product-order-form]');
        const addButton = document.querySelector('[data-add-to-cart]');
        if (!orderForm || !addButton || !window.YouyouOrderList) {
            return;
        }

        addButton.addEventListener('click', () => {
            const variantSelect = orderForm.querySelector('[data-cart-variant]');
            const isAccessories = <?= $isAccessories ? 'true' : 'false' ?>;
            const selectedOption = variantSelect ? variantSelect.selectedOptions[0] : null;
            const productColor = orderForm.querySelector('input[name="product_color_id"]:checked');
            const quantity = Math.min(10, Math.max(1, Number(orderForm.querySelector('[data-cart-quantity]').value) || 1));
            const message = document.querySelector('[data-product-cart-message]');
            if (!isAccessories && !variantSelect.value) {
                variantSelect.reportValidity();
                return;
            }
            if (orderForm.querySelector('[data-product-color]') && !productColor) {
                orderForm.querySelector('[data-product-color]').reportValidity();
                return;
            }

            try {
                const items = window.YouyouOrderList.read();
                const variantId = isAccessories ? 0 : Number(variantSelect.value);
                const productId = isAccessories ? <?= (int) $product['id'] ?> : 0;
                const colorId = productColor ? Number(productColor.value) : 0;
                const colorName = productColor ? productColor.closest('.product-color-choice').querySelector('span').textContent : '';
                const existing = items.find((item) => Number(item.variant_id || 0) === variantId
                    && Number(item.product_id || 0) === productId
                    && Number(item.color_id || 0) === colorId);
                if (existing) {
                    if (Number(existing.quantity) + quantity > 10) {
                        message.textContent = 'لا يمكن إضافة أكثر من 10 قطع من اللون والمقاس نفسيهما.';
                        message.classList.add('is-error');
                        return;
                    }
                    existing.quantity = Number(existing.quantity) + quantity;
                } else {
                    if (items.length >= 25) {
                        message.textContent = 'يمكن إضافة 25 صنفاً كحد أقصى إلى طلبياتك.';
                        message.classList.add('is-error');
                        return;
                    }
                    items.push({
                        variant_id: variantId,
                        product_id: productId,
                        color_id: colorId,
                        color: colorName,
                        quantity,
                        name: <?= json_encode($product['name_ar'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                        size: selectedOption ? selectedOption.dataset.sizeName : '',
                        price: <?= json_encode(productCurrentPrice($product)) ?>,
                        image: <?= json_encode(normalizeAssetUrl($images[0]['image_path'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                    });
                }
                window.YouyouOrderList.save(items);
                message.textContent = 'تمت إضافة المنتج إلى طلبياتك.';
                message.classList.remove('is-error');
            } catch (error) {
                message.textContent = 'تعذر حفظ المنتج في قائمة طلبياتك. يرجى تفعيل التخزين المحلي والمحاولة مرة أخرى.';
                message.classList.add('is-error');
            }
        });
    });
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
