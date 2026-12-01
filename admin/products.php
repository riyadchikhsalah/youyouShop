<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';
requireAdmin();

$categories = getCategories();
$shoeCategoryId = 0;
$accessoriesCategoryId = 0;
foreach ($categories as $category) {
    if ($category['slug'] === 'shoes') {
        $shoeCategoryId = (int) $category['id'];
    } elseif ($category['slug'] === 'accessories') {
        $accessoriesCategoryId = (int) $category['id'];
    }
}
$colorPalette = [
    ['name_ar' => 'أسود', 'hex_code' => '#171717'],
    ['name_ar' => 'أبيض', 'hex_code' => '#FFFFFF'],
    ['name_ar' => 'رمادي', 'hex_code' => '#808080'],
    ['name_ar' => 'كحلي', 'hex_code' => '#182848'],
    ['name_ar' => 'أزرق', 'hex_code' => '#2563EB'],
    ['name_ar' => 'أحمر', 'hex_code' => '#DC2626'],
    ['name_ar' => 'أخضر', 'hex_code' => '#16803C'],
    ['name_ar' => 'بني', 'hex_code' => '#795548'],
    ['name_ar' => 'بيج', 'hex_code' => '#D7CBB6'],
    ['name_ar' => 'أصفر', 'hex_code' => '#FACC15'],
    ['name_ar' => 'برتقالي', 'hex_code' => '#F97316'],
    ['name_ar' => 'وردي', 'hex_code' => '#EC4899'],
    ['name_ar' => 'بنفسجي', 'hex_code' => '#8B5CF6'],
];
$sizes = db()->query('SELECT id, name_en, code FROM sizes ORDER BY sort_order, id')->fetchAll();
$formMessage = '';
$formError = '';
$uploadedImagePaths = [];
$removedImagePaths = [];
$editId = (int) ($_GET['edit'] ?? 0);
$inventoryOnlyMode = isset($_GET['inventory_only']) || isset($_POST['inventory_only']);
$selectedSizeIds = [];
$selectedColors = [];
$removedImageIds = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();

        $action = (string) ($_POST['product_action'] ?? 'create');
        if (in_array($action, ['archive', 'restore', 'permanent_delete'], true)) {
            $productId = (int) ($_POST['product_id'] ?? 0);
            if ($productId <= 0) {
                throw new InvalidArgumentException('المنتج المحدد غير صحيح.');
            }

            $productCheck = db()->prepare('SELECT id FROM products WHERE id = :id LIMIT 1');
            $productCheck->execute([':id' => $productId]);
            if (!$productCheck->fetch()) {
                throw new InvalidArgumentException('المنتج غير موجود.');
            }

            if ($action === 'permanent_delete') {
                $imageStmt = db()->prepare('SELECT image_path FROM product_images WHERE product_id = :product_id');
                $imageStmt->execute([':product_id' => $productId]);
                $productImagePaths = $imageStmt->fetchAll(PDO::FETCH_COLUMN);

                $pdo = db();
                $pdo->beginTransaction();
                $deleteProduct = $pdo->prepare('DELETE FROM products WHERE id = :id');
                $deleteProduct->execute([':id' => $productId]);
                $pdo->commit();

                foreach ($productImagePaths as $imagePath) {
                    if (!preg_match('#^uploads/products/[A-Za-z0-9._-]+$#', (string) $imagePath)) {
                        continue;
                    }
                    $imageReference = $pdo->prepare('SELECT COUNT(*) FROM product_images WHERE image_path = :image_path');
                    $imageReference->execute([':image_path' => $imagePath]);
                    $imageFile = __DIR__ . '/../' . $imagePath;
                    if ((int) $imageReference->fetchColumn() === 0 && is_file($imageFile) && !unlink($imageFile)) {
                        error_log('Unable to remove permanently deleted product image: ' . $imagePath);
                    }
                }

                $editId = 0;
                $formMessage = 'تم حذف المنتج والمخزون نهائياً، مع الاحتفاظ بسجلات الطلبات والمشتريات السابقة.';
            } else {
                $archived = $action === 'archive' ? 1 : 0;
                $updateVisibility = db()->prepare('UPDATE products SET is_archived = :is_archived, is_published = :is_published WHERE id = :id');
                $updateVisibility->execute([
                    ':is_archived' => $archived,
                    ':is_published' => $archived === 1 ? 0 : 1,
                    ':id' => $productId,
                ]);
                $formMessage = $archived === 1
                    ? 'تم حذف المنتج من المتجر مع الاحتفاظ بسجلاته. يمكنك استعادته لاحقاً.'
                    : 'تمت استعادة المنتج إلى المتجر.';
            }
        } elseif ($action === 'create' || $action === 'update') {
        $isUpdate = $action === 'update';
        $productId = $isUpdate ? (int) ($_POST['product_id'] ?? 0) : 0;
        if ($isUpdate) {
            $editId = $productId;
        }
        $currentProduct = null;
        $existingVariants = [];

        if ($isUpdate) {
            if ($productId <= 0) {
                throw new InvalidArgumentException('المنتج المحدد غير صحيح.');
            }

            $currentStmt = db()->prepare('SELECT id, slug, is_published, is_archived FROM products WHERE id = :id LIMIT 1');
            $currentStmt->execute([':id' => $productId]);
            $currentProduct = $currentStmt->fetch();
            if (!$currentProduct) {
                throw new InvalidArgumentException('المنتج غير موجود.');
            }

            $imagesStmt = db()->prepare('SELECT id, image_path, is_primary FROM product_images WHERE product_id = :product_id ORDER BY is_primary DESC, sort_order, id');
            $imagesStmt->execute([':product_id' => $productId]);
            $existingImages = $imagesStmt->fetchAll();

            $variantStmt = db()->prepare('SELECT id, sku, size_id, status FROM product_variants WHERE product_id = :product_id ORDER BY id');
            $variantStmt->execute([':product_id' => $productId]);
            $existingVariants = $variantStmt->fetchAll();
        }

        $titleAr = trim((string) ($_POST['name_ar'] ?? ''));
        $titleEn = trim((string) ($_POST['name_en'] ?? ''));
        $categoryId = isset($_POST['category_id']) && $_POST['category_id'] !== '' ? (int) $_POST['category_id'] : null;
        $isAccessoriesCategory = $categoryId !== null && $categoryId === $accessoriesCategoryId;
        $regularPriceInput = trim((string) ($_POST['regular_price'] ?? ''));
        $salePriceInput = trim((string) ($_POST['sale_price'] ?? ''));
        $regularPrice = $regularPriceInput === '' ? 0.0 : (float) $regularPriceInput;
        $salePrice = $salePriceInput === '' ? null : (float) $salePriceInput;
        $postedColors = $_POST['product_colors'] ?? [];
        if (!is_array($postedColors)) {
            throw new InvalidArgumentException('بيانات ألوان المنتج غير صحيحة.');
        }
        $postedColorNames = $postedColors['name_ar'] ?? [];
        $postedColorHexes = $postedColors['hex_code'] ?? [];
        if (!is_array($postedColorNames) || !is_array($postedColorHexes) || count($postedColorNames) !== count($postedColorHexes) || count($postedColorNames) > 20) {
            throw new InvalidArgumentException('تحقق من ألوان المنتج المحددة.');
        }
        $seenColorHexes = [];
        foreach ($postedColorNames as $colorIndex => $postedColorName) {
            $colorName = trim((string) $postedColorName);
            $colorHex = strtoupper(trim((string) $postedColorHexes[$colorIndex]));
            if ($colorName === '' || mb_strlen($colorName) > 50 || preg_match('/\p{Arabic}/u', $colorName) !== 1 || preg_match('/^#[0-9A-F]{6}$/', $colorHex) !== 1) {
                throw new InvalidArgumentException('أدخل اسماً عربياً ورمز لون صحيحاً لكل لون.');
            }
            if (isset($seenColorHexes[$colorHex])) {
                continue;
            }
            $seenColorHexes[$colorHex] = true;
            $selectedColors[] = ['name_ar' => $colorName, 'hex_code' => $colorHex];
        }
        $imageUploads = $_FILES['image_upload'] ?? null;
        $initialStock = (int) ($_POST['initial_stock'] ?? 0);
        $minStock = (int) ($_POST['min_stock_level'] ?? 0);
        $addQuantity = 0;
        $reduceQuantity = 0;
        if ($isUpdate) {
            foreach (['add_quantity', 'reduce_quantity'] as $field) {
                $quantityInput = trim((string) ($_POST[$field] ?? ''));
                if ($quantityInput === '') {
                    continue;
                }
                $parsedQuantity = filter_var($quantityInput, FILTER_VALIDATE_INT);
                if ($parsedQuantity === false || $parsedQuantity < 1 || $parsedQuantity > 2147483647) {
                    throw new InvalidArgumentException('أدخل كمية صحيحة أكبر من صفر.');
                }
                if ($field === 'add_quantity') {
                    $addQuantity = $parsedQuantity;
                } else {
                    $reduceQuantity = $parsedQuantity;
                }
            }
            if ($addQuantity > 0 && $reduceQuantity > 0) {
                throw new InvalidArgumentException('يمكن استخدام إضافة كمية أو إنقاص كمية فقط في كل عملية حفظ.');
            }
        }

        if ($initialStock < 0 || $minStock < 0) {
            throw new InvalidArgumentException('يجب ألا تكون كميات المخزون سالبة.');
        }

        if ($titleAr === '' || $titleEn === '') {
            throw new InvalidArgumentException('يجب إدخال اسم المنتج بالعربية والإنجليزية.');
        }

        if (($regularPriceInput !== '' && (!is_numeric($regularPriceInput) || $regularPrice <= 0))
            || ($salePriceInput !== '' && (!is_numeric($salePriceInput) || $salePrice === null || $salePrice <= 0))
            || ($regularPrice <= 0 && ($salePrice === null || $salePrice <= 0))) {
            throw new InvalidArgumentException('أدخل سعراً عادياً أو سعراً حالياً صالحاً على الأقل.');
        }

        $postedSizeIds = $_POST['size_ids'] ?? [];
        if (!is_array($postedSizeIds)) {
            throw new InvalidArgumentException('يرجى اختيار مقاس واحد على الأقل.');
        }

        $selectedSizeIds = array_values(array_unique(array_filter(
            array_map('intval', $postedSizeIds),
            static fn (int $sizeId): bool => $sizeId > 0
        )));
        if (!$isAccessoriesCategory && $selectedSizeIds === []) {
            throw new InvalidArgumentException('يرجى اختيار مقاس واحد على الأقل.');
        }
        $isShoesCategory = $categoryId !== null && $categoryId === $shoeCategoryId;
        $allowedSizeIds = array_map(
            static fn (array $size): int => (int) $size['id'],
            array_values(array_filter(
                $sizes,
                static fn (array $size): bool => $isShoesCategory
                    ? preg_match('/^(35|36|37|38|39|40|41|42|43)$/', (string) $size['code']) === 1
                    : preg_match('/^\d+$/', (string) $size['code']) !== 1
            ))
        );
        if (!$isAccessoriesCategory && array_diff($selectedSizeIds, $allowedSizeIds) !== []) {
            throw new InvalidArgumentException($isShoesCategory
                ? 'اختر مقاسات الأحذية من 35 إلى 43 فقط.'
                : 'اختر المقاسات الحرفية المتاحة لهذه الفئة فقط.');
        }

        $imageTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        ];
        $validUploads = [];
        if (is_array($imageUploads) && isset($imageUploads['name']) && is_array($imageUploads['name'])) {
            $uploadCount = count($imageUploads['name']);
            if ($uploadCount > 5) {
                throw new InvalidArgumentException('يمكن رفع 5 صور كحد أقصى لكل منتج.');
            }

            for ($index = 0; $index < $uploadCount; $index++) {
                $uploadError = (int) ($imageUploads['error'][$index] ?? UPLOAD_ERR_NO_FILE);
                if ($uploadError === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                if ($uploadError !== UPLOAD_ERR_OK) {
                    if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
                        throw new InvalidArgumentException('حجم إحدى الصور يتجاوز الحد المسموح به.');
                    }
                    throw new RuntimeException('تعذر رفع إحدى الصور. يرجى المحاولة مرة أخرى.');
                }
                if (($imageUploads['size'][$index] ?? 0) > 5 * 1024 * 1024) {
                    throw new InvalidArgumentException('يجب ألا يتجاوز حجم كل صورة 5 ميغابايت.');
                }

                $temporaryPath = $imageUploads['tmp_name'][$index] ?? '';
                if (!is_string($temporaryPath) || $temporaryPath === '' || !is_uploaded_file($temporaryPath)) {
                    throw new InvalidArgumentException('تعذر التحقق من إحدى الصور المرفوعة.');
                }

                $imageMime = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
                if (!isset($imageTypes[$imageMime])) {
                    throw new InvalidArgumentException('نوع إحدى الصور غير مدعوم. استخدم JPEG أو PNG أو WebP أو GIF.');
                }
                $validUploads[] = [
                    'tmp_name' => $temporaryPath,
                    'extension' => $imageTypes[$imageMime],
                ];
            }
        }

        $pdo = db();
        if ($isUpdate) {
            $postedRemovedIds = $_POST['remove_image_ids'] ?? [];
            if (!is_array($postedRemovedIds)) {
                throw new InvalidArgumentException('بيانات الصور المحددة للحذف غير صحيحة.');
            }
            $removedImageIds = array_values(array_unique(array_filter(
                array_map('intval', $postedRemovedIds),
                static fn (int $imageId): bool => $imageId > 0
            )));
            $removedImageIds = array_map('intval', $removedImageIds);
            $existingImageIds = array_map('intval', array_column($existingImages, 'id'));
            if (array_diff($removedImageIds, $existingImageIds) !== []) {
                throw new InvalidArgumentException('إحدى الصور المحددة لا تخص هذا المنتج.');
            }
        }

        $retainedImages = $isUpdate
            ? array_values(array_filter($existingImages, static fn (array $image): bool => !in_array((int) $image['id'], $removedImageIds, true)))
            : [];
        if (count($retainedImages) + count($validUploads) > 5) {
            throw new InvalidArgumentException('يمكن أن يحتوي المنتج على 5 صور كحد أقصى. احذف صورة حالية أو اختر صوراً أقل.');
        }

        $slug = $isUpdate
            ? (string) $currentProduct['slug']
            : slugify($titleAr);
        if (!$isUpdate) {
            $baseSlug = $slug;
            $suffix = 2;
            $slugCheck = $pdo->prepare('SELECT id FROM products WHERE slug = :slug LIMIT 1');
            $slugCheck->execute([':slug' => $slug]);
            while ($slugCheck->fetchColumn() !== false) {
                $slug = $baseSlug . '-' . $suffix++;
                $slugCheck->execute([':slug' => $slug]);
            }
        }

        $pdo->beginTransaction();

        $productValues = [
            ':category_id' => $categoryId,
            ':name_ar' => $titleAr,
            ':name_en' => $titleEn,
            ':slug' => $slug,
            ':short_description_ar' => trim((string) ($_POST['short_description_ar'] ?? '')),
            ':short_description_en' => trim((string) ($_POST['short_description_en'] ?? '')),
            ':regular_price' => $regularPrice,
            ':sale_price' => $salePrice,
            ':is_published' => $isUpdate ? (int) $currentProduct['is_published'] : ($inventoryOnlyMode ? 0 : 1),
        ];
        if ($isUpdate) {
            $productStmt = $pdo->prepare(
                'UPDATE products SET category_id = :category_id, name_ar = :name_ar, name_en = :name_en, slug = :slug, short_description_ar = :short_description_ar, short_description_en = :short_description_en, regular_price = :regular_price, sale_price = :sale_price, is_published = :is_published, updated_by = :updated_by WHERE id = :id'
            );
            $productStmt->execute($productValues + [
                ':updated_by' => $_SESSION['admin_id'] ?? null,
                ':id' => $productId,
            ]);
        } else {
            $productStmt = $pdo->prepare(
                'INSERT INTO products (category_id, name_ar, name_en, slug, short_description_ar, short_description_en, regular_price, sale_price, is_published, created_by) VALUES (:category_id, :name_ar, :name_en, :slug, :short_description_ar, :short_description_en, :regular_price, :sale_price, :is_published, :created_by)'
            );
            $productStmt->execute($productValues + [':created_by' => $_SESSION['admin_id'] ?? null]);
            $productId = (int) $pdo->lastInsertId();
        }

        $pdo->prepare('DELETE FROM product_colors WHERE product_id = :product_id')->execute([':product_id' => $productId]);
        $colorInsert = $pdo->prepare(
            'INSERT INTO product_colors (product_id, name_ar, hex_code, sort_order) VALUES (:product_id, :name_ar, :hex_code, :sort_order)'
        );
        foreach ($selectedColors as $colorIndex => $color) {
            $colorInsert->execute([
                ':product_id' => $productId,
                ':name_ar' => $color['name_ar'],
                ':hex_code' => $color['hex_code'],
                ':sort_order' => $colorIndex,
            ]);
        }

        foreach ($validUploads as $upload) {
            $uploadDirectory = __DIR__ . '/../uploads/products';
            if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                throw new RuntimeException('تعذر إنشاء مجلد حفظ الصور.');
            }

            $fileName = bin2hex(random_bytes(16)) . '.' . $upload['extension'];
            $destination = $uploadDirectory . '/' . $fileName;
            if (!move_uploaded_file($upload['tmp_name'], $destination)) {
                throw new RuntimeException('تعذر حفظ الصورة المرفوعة.');
            }

            $uploadedImagePaths[] = 'uploads/products/' . $fileName;
        }

        if ($isUpdate && $removedImageIds !== []) {
            $imageDelete = $pdo->prepare('DELETE FROM product_images WHERE id = :id AND product_id = :product_id');
            foreach ($existingImages as $existingImage) {
                if (in_array((int) $existingImage['id'], $removedImageIds, true)) {
                    $imageDelete->execute([':id' => $existingImage['id'], ':product_id' => $productId]);
                    if (str_starts_with((string) $existingImage['image_path'], 'uploads/products/')) {
                        $removedImagePaths[] = (string) $existingImage['image_path'];
                    }
                }
            }
        }

        $imageUpdate = $pdo->prepare('UPDATE product_images SET is_primary = :is_primary, alt_text = :alt_text, sort_order = :sort_order WHERE id = :id AND product_id = :product_id');
        $imageInsert = $pdo->prepare('INSERT INTO product_images (product_id, image_path, is_primary, alt_text, sort_order) VALUES (:product_id, :image_path, :is_primary, :alt_text, :sort_order)');
        $sortOrder = 0;
        $hasPrimaryImage = false;
        foreach ($retainedImages as $image) {
            $isPrimary = !$hasPrimaryImage ? 1 : 0;
            $imageUpdate->execute([
                ':is_primary' => $isPrimary,
                ':alt_text' => $titleAr,
                ':sort_order' => $sortOrder++,
                ':id' => $image['id'],
                ':product_id' => $productId,
            ]);
            $hasPrimaryImage = true;
        }
        foreach ($uploadedImagePaths as $imagePath) {
            $isPrimary = !$hasPrimaryImage ? 1 : 0;
            $imageInsert->execute([
                ':product_id' => $productId,
                ':image_path' => $imagePath,
                ':is_primary' => $isPrimary,
                ':alt_text' => $titleAr,
                ':sort_order' => $sortOrder++,
            ]);
            $hasPrimaryImage = true;
        }

        $selectedSizes = [];
        if ($selectedSizeIds !== []) {
            $sizePlaceholders = implode(', ', array_fill(0, count($selectedSizeIds), '?'));
            $sizeStmt = $pdo->prepare("SELECT id, code FROM sizes WHERE id IN ($sizePlaceholders) ORDER BY sort_order, id");
            $sizeStmt->execute($selectedSizeIds);
            $selectedSizes = $sizeStmt->fetchAll();
            if (count($selectedSizes) !== count($selectedSizeIds)) {
                throw new InvalidArgumentException('أحد المقاسات المحددة غير صالح.');
            }
        }

        $variantInsert = $pdo->prepare(
            'INSERT INTO product_variants (product_id, size_id, color_id, sku, min_stock_level, status) VALUES (:product_id, :size_id, NULL, :sku, :min_stock_level, "active")'
        );
        $variantUpdate = $pdo->prepare(
            'UPDATE product_variants SET size_id = :size_id, sku = :sku, min_stock_level = :min_stock_level, status = "active" WHERE id = :id'
        );
        $usedVariantIds = [];
        if ($isAccessoriesCategory) {
            $activeVariants = $isUpdate
                ? array_values(array_filter($existingVariants, static fn (array $variant): bool => $variant['status'] === 'active'))
                : [];
            if ($activeVariants !== []) {
                $accessoryVariantUpdate = $pdo->prepare('UPDATE product_variants SET min_stock_level = :min_stock_level WHERE id = :id');
                foreach ($activeVariants as $variant) {
                    $accessoryVariantUpdate->execute([
                        ':min_stock_level' => $minStock,
                        ':id' => $variant['id'],
                    ]);
                    $usedVariantIds[] = (int) $variant['id'];
                    ensureInventoryBalance((int) $variant['id']);
                }
            } else {
                $unassignedVariant = null;
                foreach ($existingVariants as $existingVariant) {
                    if ($existingVariant['size_id'] === null && $existingVariant['status'] !== 'archived') {
                        $unassignedVariant = $existingVariant;
                        break;
                    }
                }
                if ($unassignedVariant !== null) {
                    $variantUpdate->execute([
                        ':size_id' => null,
                        ':sku' => $unassignedVariant['sku'],
                        ':min_stock_level' => $minStock,
                        ':id' => $unassignedVariant['id'],
                    ]);
                    $variantId = (int) $unassignedVariant['id'];
                    $usedVariantIds[] = $variantId;
                    ensureInventoryBalance($variantId);
                } else {
                    $variantInsert->execute([
                        ':product_id' => $productId,
                        ':size_id' => null,
                        ':sku' => 'YY-' . $productId . '-ACC',
                        ':min_stock_level' => $minStock,
                    ]);
                    $variantId = (int) $pdo->lastInsertId();
                    $usedVariantIds[] = $variantId;
                    ensureInventoryBalance($variantId);
                    if (!$isUpdate && $initialStock > 0) {
                        $stockStmt = $pdo->prepare('UPDATE inventory_balances SET physical_stock = physical_stock + :physical_quantity, stock_added = stock_added + :added_quantity WHERE variant_id = :variant_id');
                        $stockStmt->execute([
                            ':physical_quantity' => $initialStock,
                            ':added_quantity' => $initialStock,
                            ':variant_id' => $variantId,
                        ]);
                    }
                }
            }
        } else {
            $unassignedVariant = null;
            if ($isUpdate) {
            foreach ($existingVariants as $existingVariant) {
                if ($existingVariant['size_id'] === null && $unassignedVariant === null) {
                    $unassignedVariant = $existingVariant;
                }
            }
            }

            foreach ($selectedSizes as $size) {
            $matchingVariant = null;
            if ($isUpdate) {
                foreach ($existingVariants as $existingVariant) {
                    if ((int) ($existingVariant['size_id'] ?? 0) === (int) $size['id']) {
                        $matchingVariant = $existingVariant;
                        break;
                    }
                }
                if ($matchingVariant === null && $unassignedVariant !== null) {
                    $matchingVariant = $unassignedVariant;
                    $unassignedVariant = null;
                }
            }

            $sku = $matchingVariant !== null && $matchingVariant['size_id'] !== null
                ? $matchingVariant['sku']
                : 'YY-' . $productId . '-' . $size['code'];

            if ($matchingVariant !== null) {
                $variantUpdate->execute([
                    ':size_id' => $size['id'],
                    ':sku' => $sku,
                    ':min_stock_level' => $minStock,
                    ':id' => $matchingVariant['id'],
                ]);
                $variantId = (int) $matchingVariant['id'];
                $usedVariantIds[] = $variantId;
                ensureInventoryBalance($variantId);
            } else {
                $variantInsert->execute([
                    ':product_id' => $productId,
                    ':size_id' => $size['id'],
                    ':sku' => $sku,
                    ':min_stock_level' => $minStock,
                ]);
                $variantId = (int) $pdo->lastInsertId();
                ensureInventoryBalance($variantId);
                if (!$isUpdate && $initialStock > 0) {
                    $stockStmt = $pdo->prepare('UPDATE inventory_balances SET physical_stock = physical_stock + :physical_quantity, stock_added = stock_added + :added_quantity WHERE variant_id = :variant_id');
                    $stockStmt->execute([
                        ':physical_quantity' => $initialStock,
                        ':added_quantity' => $initialStock,
                        ':variant_id' => $variantId,
                    ]);
                }
            }
            }

            if ($isUpdate) {
                foreach ($existingVariants as $existingVariant) {
                    if (!in_array((int) $existingVariant['id'], $usedVariantIds, true)) {
                        $deactivateVariant = $pdo->prepare('UPDATE product_variants SET status = "inactive" WHERE id = :id');
                        $deactivateVariant->execute([':id' => $existingVariant['id']]);
                    }
                }
            }
        }

        if ($isUpdate && ($addQuantity > 0 || $reduceQuantity > 0)) {
            adjustProductAvailableQuantity(
                $pdo,
                $productId,
                $addQuantity > 0 ? $addQuantity : -$reduceQuantity,
                isset($_SESSION['admin_id']) ? (int) $_SESSION['admin_id'] : null
            );
        }

        $pdo->commit();
        $editId = $isUpdate ? $productId : 0;
        $selectedSizeIds = [];
        if (!$isUpdate) {
            $selectedColors = [];
        }
        $removedImageIds = [];
        $formMessage = $isUpdate ? 'تم تحديث المنتج بنجاح.' : 'تم حفظ المنتج بنجاح.';
        foreach ($removedImagePaths as $removedImagePath) {
            if (preg_match('#^uploads/products/[A-Za-z0-9._-]+$#', $removedImagePath)) {
                $removedFile = __DIR__ . '/../' . $removedImagePath;
            } else {
                continue;
            }
            if (is_file($removedFile) && !unlink($removedFile)) {
                error_log('Unable to remove product image file: ' . $removedImagePath);
            } else {
                continue;
            }
        }
        } else {
            throw new InvalidArgumentException('الإجراء المطلوب غير معروف.');
        }
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foreach ($uploadedImagePaths as $uploadedImagePath) {
            if (preg_match('#^uploads/products/[A-Za-z0-9._-]+$#', $uploadedImagePath)) {
                $uploadedFile = __DIR__ . '/../' . $uploadedImagePath;
                if (is_file($uploadedFile) && !unlink($uploadedFile)) {
                    error_log('Unable to clean up failed product image upload: ' . $uploadedImagePath);
                }
            }
        }
        $formError = $e->getMessage();
    }
}

$products = db()->query(
    'SELECT p.*, c.name_ar AS category_name, (SELECT COALESCE(pi.image_path, "assets/images/placeholder.png") FROM product_images pi WHERE pi.product_id = p.id AND pi.is_primary = 1 ORDER BY pi.sort_order LIMIT 1) AS image_path FROM products p LEFT JOIN categories c ON c.id = p.category_id ORDER BY p.created_at DESC'
)->fetchAll();
foreach ($products as $index => $product) {
    $products[$index]['image_path'] = normalizeAssetUrl($product['image_path'] ?? '');
}

$editingProduct = null;
$editingSizeIds = [];
$editingColors = [];
$editingImages = [];
$editingInventory = ['initial_quantity' => 0, 'available_quantity' => 0, 'reserved_quantity' => 0];
$quantityHistory = [];
if ($editId > 0) {
    $editingStmt = db()->prepare(
        'SELECT p.*, pv.min_stock_level FROM products p LEFT JOIN product_variants pv ON pv.id = (SELECT MIN(pv2.id) FROM product_variants pv2 WHERE pv2.product_id = p.id) WHERE p.id = :id LIMIT 1'
    );
    $editingStmt->execute([':id' => $editId]);
    $editingProduct = $editingStmt->fetch() ?: null;
    if ($editingProduct) {
        $inventoryStmt = db()->prepare(
            'SELECT COALESCE(SUM(ib.stock_added), 0) AS initial_quantity,
                    COALESCE(SUM(ib.available_stock), 0) AS available_quantity,
                    COALESCE(SUM(ib.reserved_stock), 0) AS reserved_quantity
             FROM product_variants pv
             LEFT JOIN inventory_balances ib ON ib.variant_id = pv.id
             WHERE pv.product_id = :product_id AND pv.status = "active"'
        );
        $inventoryStmt->execute([':product_id' => $editId]);
        $editingInventory = $inventoryStmt->fetch() ?: $editingInventory;
        $historyStmt = db()->prepare(
            'SELECT old_quantity, new_quantity, quantity_change, created_at
             FROM product_quantity_adjustments
             WHERE product_id = :product_id
             ORDER BY created_at DESC, id DESC
             LIMIT 10'
        );
        $historyStmt->execute([':product_id' => $editId]);
        $quantityHistory = $historyStmt->fetchAll();

        $editingImagesStmt = db()->prepare('SELECT id, image_path, is_primary FROM product_images WHERE product_id = :product_id ORDER BY is_primary DESC, sort_order, id');
        $editingImagesStmt->execute([':product_id' => $editId]);
        $editingImages = $editingImagesStmt->fetchAll();
        $editingSizesStmt = db()->prepare('SELECT size_id FROM product_variants WHERE product_id = :product_id AND status = "active" AND size_id IS NOT NULL');
        $editingSizesStmt->execute([':product_id' => $editId]);
        $editingSizeIds = array_map('intval', $editingSizesStmt->fetchAll(PDO::FETCH_COLUMN));
        $editingColors = getProductColors($editId);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $selectedSizeIds = $editingSizeIds;
            $selectedColors = $editingColors;
        } else {
            $postedRemovedIds = $_POST['remove_image_ids'] ?? [];
            $removedImageIds = is_array($postedRemovedIds) ? array_map('intval', $postedRemovedIds) : [];
        }
    }
    if (!$editingProduct && $formError === '') {
        $formError = 'المنتج المطلوب تعديله غير موجود.';
        $editId = 0;
    }
}

$formCategoryId = (int) ($_POST['category_id'] ?? ($editingProduct['category_id'] ?? 0));
$siteTitle = 'إدارة المنتجات | Youyou Shop';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($siteTitle) ?></title>
    <link rel="stylesheet" href="<?= e(assetUrl('css/style.css')) ?>?v=20261120093345">
</head>
<body class="admin-body">
    <?php include __DIR__ . '/../includes/admin-header.php'; ?>

    <main class="admin-main">
        <div class="container admin-shell">
            <div class="panel" id="product-form">
                <h2><?= $editingProduct ? 'تعديل المنتج' : ($inventoryOnlyMode ? 'إضافة منتج للمخزون فقط' : 'إضافة منتج جديد') ?></h2>
                <?php if ($formMessage !== ''): ?>
                    <div class="alert alert-success"><?= e($formMessage) ?></div>
                <?php endif; ?>
                <?php if ($formError !== ''): ?>
                    <div class="alert alert-error"><?= e($formError) ?></div>
                <?php endif; ?>

                <form method="post" class="admin-form" enctype="multipart/form-data">
                    <?= csrfField() ?>
                    <input type="hidden" name="product_action" value="<?= $editingProduct ? 'update' : 'create' ?>">
                    <?php if ($inventoryOnlyMode && !$editingProduct): ?>
                        <input type="hidden" name="inventory_only" value="1">
                        <p class="form-hint">سيُحفظ المنتج مخفياً عن العملاء إلى أن تختار «إظهار للعملاء» من صفحة المخزون.</p>
                    <?php endif; ?>
                    <?php if ($editingProduct): ?>
                        <input type="hidden" name="product_id" value="<?= (int) $editingProduct['id'] ?>">
                    <?php endif; ?>
                    <button class="btn btn-primary" type="submit"><?= $editingProduct ? 'حفظ التعديلات' : 'حفظ المنتج' ?></button>
                    <div class="field-grid">
                        <label>
                            <span>اسم المنتج بالعربية</span>
                            <input type="text" name="name_ar" value="<?= e((string) ($editingProduct['name_ar'] ?? '')) ?>" required>
                        </label>
                        <label>
                            <span>اسم المنتج بالإنجليزية</span>
                            <input type="text" name="name_en" value="<?= e((string) ($editingProduct['name_en'] ?? '')) ?>" required>
                        </label>
                        <label>
                            <span>الفئة</span>
                            <select name="category_id" data-shoes-category-id="<?= $shoeCategoryId ?>" data-accessories-category-id="<?= $accessoriesCategoryId ?>">
                                <option value="">بدون فئة</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?= (int) $category['id'] ?>" <?= $formCategoryId === (int) $category['id'] ? 'selected' : '' ?>><?= e($category['name_ar']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label>
                            <span>السعر العادي (DZD) - اختياري</span>
                            <input type="number" name="regular_price" min="0.01" step="0.01" value="<?= e((string) (($editingProduct['regular_price'] ?? 0) > 0 ? $editingProduct['regular_price'] : '')) ?>" placeholder="اختياري">
                        </label>
                        <label>
                            <span>السعر الحالي (DZD)</span>
                            <input type="number" name="sale_price" min="0" step="0.01" value="<?= e((string) ($editingProduct['sale_price'] ?? '')) ?>" placeholder="اختياري">
                        </label>
                        <div class="full-width size-section" data-size-section <?= $formCategoryId === $accessoriesCategoryId && $accessoriesCategoryId > 0 ? 'hidden' : '' ?>>
                            <span>المقاسات المتاحة (اختر مقاساً واحداً أو أكثر)</span>
                            <div class="size-options">
                                <?php foreach ($sizes as $size): ?>
                                    <label class="size-option" data-shoe-size="<?= preg_match('/^\d+$/', (string) $size['code']) === 1 ? '1' : '0' ?>">
                                        <input type="checkbox" name="size_ids[]" value="<?= (int) $size['id'] ?>" <?= in_array((int) $size['id'], $selectedSizeIds, true) ? 'checked' : '' ?>>
                                        <span><?= e($size['name_en']) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="full-width product-color-field" data-color-field>
                            <span>اللون (اختياري)</span>
                            <div class="product-color-chips" data-color-chips>
                                <?php foreach ($selectedColors as $color): ?>
                                    <span class="product-color-chip" data-color-chip>
                                        <i style="--swatch-color: <?= e($color['hex_code']) ?>"></i>
                                        <?= e($color['name_ar']) ?>
                                        <button type="button" aria-label="إزالة اللون <?= e($color['name_ar']) ?>" data-remove-color>×</button>
                                        <input type="hidden" name="product_colors[name_ar][]" value="<?= e($color['name_ar']) ?>" data-selected-color-name>
                                        <input type="hidden" name="product_colors[hex_code][]" value="<?= e($color['hex_code']) ?>" data-selected-color-hex>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                            <button class="btn btn-secondary color-picker-trigger" type="button" aria-expanded="false" data-color-trigger>اختر لوناً</button>
                            <div class="color-picker-panel" data-color-panel hidden>
                                <div class="color-palette">
                                    <?php foreach ($colorPalette as $color): ?>
                                        <button class="color-swatch-option" type="button" data-color-option data-color-name="<?= e($color['name_ar']) ?>" data-color-hex="<?= e($color['hex_code']) ?>">
                                            <i style="--swatch-color: <?= e($color['hex_code']) ?>"></i>
                                            <span><?= e($color['name_ar']) ?></span>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                                <div class="custom-color-fields">
                                    <label>
                                        <span>لون مخصص</span>
                                        <input type="color" value="#B9925F" data-custom-color-picker>
                                    </label>
                                    <label>
                                        <span>اسم اللون بالعربية</span>
                                        <input type="text" maxlength="50" placeholder="مثال: تركواز" data-custom-color-name>
                                    </label>
                                    <button class="btn btn-primary" type="button" data-add-custom-color>إضافة لون آخر</button>
                                </div>
                            </div>
                        </div>
                        <?php if ($editingProduct): ?>
                            <label>
                                <span>حد التنبيه</span>
                                <input type="number" name="min_stock_level" min="0" value="<?= (int) ($editingProduct['min_stock_level'] ?? 0) ?>">
                            </label>
                            <section class="full-width product-quantity-section" data-product-quantity-section data-current-available="<?= (int) $editingInventory['available_quantity'] ?>">
                                <h3>الكمية</h3>
                                <div class="product-quantity-summary">
                                    <span>الكمية الأولى: <strong><?= (int) $editingInventory['initial_quantity'] ?></strong></span>
                                    <span>الكمية المتاحة: <strong><?= (int) $editingInventory['available_quantity'] ?></strong></span>
                                    <?php if ((int) $editingInventory['reserved_quantity'] > 0): ?>
                                        <span>المحجوز: <strong><?= (int) $editingInventory['reserved_quantity'] ?></strong></span>
                                    <?php endif; ?>
                                </div>
                                <div class="product-quantity-fields">
                                    <label>
                                        <span>إضافة كمية</span>
                                        <input type="number" name="add_quantity" min="1" step="1" inputmode="numeric" value="<?= e((string) ($_POST['add_quantity'] ?? '')) ?>" data-quantity-add>
                                    </label>
                                    <label>
                                        <span>إنقاص كمية</span>
                                        <input type="number" name="reduce_quantity" min="1" step="1" inputmode="numeric" value="<?= e((string) ($_POST['reduce_quantity'] ?? '')) ?>" data-quantity-reduce>
                                    </label>
                                </div>
                                <p class="quantity-preview" data-quantity-preview aria-live="polite">
                                    الكمية المتاحة بعد الحفظ: <?= (int) $editingInventory['available_quantity'] ?>
                                </p>
                            </section>
                        <?php else: ?>
                        <label>
                            <span>المخزون الأولي لكل مقاس</span>
                            <input type="number" name="initial_stock" min="0" value="0">
                        </label>
                        <label>
                            <span>حد التنبيه</span>
                            <input type="number" name="min_stock_level" min="0" value="0">
                        </label>
                        <?php endif; ?>
                        <div class="full-width product-image-manager">
                            <span>صور المنتج (حتى 5 صور، JPEG أو PNG أو WebP أو GIF، بحد 5 ميغابايت للصورة)</span>
                            <?php if ($editingImages !== []): ?>
                                <div class="admin-image-grid">
                                    <?php foreach ($editingImages as $image): ?>
                                        <?php $imageId = (int) $image['id']; ?>
                                        <label class="admin-image-card <?= in_array($imageId, $removedImageIds, true) ? 'is-marked-for-removal' : '' ?>">
                                            <img src="<?= e(normalizeAssetUrl($image['image_path'])) ?>" alt="<?= e($editingProduct['name_ar']) ?>">
                                            <span class="admin-image-card-caption"><?= !empty($image['is_primary']) ? 'الصورة الرئيسية' : 'صورة المنتج' ?></span>
                                            <span class="admin-image-remove">
                                                <input type="checkbox" name="remove_image_ids[]" value="<?= $imageId ?>" <?= in_array($imageId, $removedImageIds, true) ? 'checked' : '' ?>>
                                                إزالة
                                            </span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <label class="image-upload-control">
                                <span><?= $editingProduct ? 'إضافة صور جديدة أو استبدال الصور المحددة للإزالة' : 'اختر صوراً من جهازك' ?></span>
                                <input type="file" name="image_upload[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple data-image-upload>
                            </label>
                            <p class="image-upload-feedback" data-image-feedback aria-live="polite"></p>
                            <div class="admin-image-grid upload-image-preview" data-image-preview></div>
                        </div>
                        <label class="full-width">
                            <span>وصف قصير بالعربية</span>
                            <textarea name="short_description_ar" rows="3"><?= e((string) ($editingProduct['short_description_ar'] ?? '')) ?></textarea>
                        </label>
                        <label class="full-width">
                            <span>وصف قصير بالإنجليزية</span>
                            <textarea name="short_description_en" rows="3"><?= e((string) ($editingProduct['short_description_en'] ?? '')) ?></textarea>
                        </label>
                    </div>
                    <button class="btn btn-primary" type="submit"><?= $editingProduct ? 'حفظ التعديلات' : 'إضافة المنتج إلى المتجر' ?></button>
                    <?php if ($editingProduct): ?>
                        <a class="btn btn-secondary" href="<?= e(urlFor('admin/products.php')) ?>">إلغاء التعديل</a>
                    <?php endif; ?>
                </form>
            </div>

            <?php if ($editingProduct): ?>
                <div class="panel product-quantity-history">
                    <h2>سجل تعديل الكمية</h2>
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th>التاريخ والوقت</th><th>الكمية السابقة</th><th>التغيير</th><th>الكمية الجديدة</th></tr></thead>
                            <tbody>
                                <?php foreach ($quantityHistory as $history): ?>
                                    <tr>
                                        <td><?= e($history['created_at']) ?></td>
                                        <td><?= (int) $history['old_quantity'] ?></td>
                                        <td class="<?= (int) $history['quantity_change'] > 0 ? 'stock-added' : 'stock-reserved' ?>">
                                            <?= (int) $history['quantity_change'] > 0 ? '+' : '' ?><?= (int) $history['quantity_change'] ?>
                                        </td>
                                        <td><?= (int) $history['new_quantity'] ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if ($quantityHistory === []): ?><tr><td colspan="4">لا توجد تعديلات على الكمية حتى الآن.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>

            <div class="panel">
                <h2>قائمة المنتجات</h2>
                <table>
                    <thead>
                        <tr>
                            <th>المنتج</th>
                            <th>الفئة</th>
                            <th>السعر</th>
                            <th>الحالة</th>
                            <th>الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($products as $product): ?>
                            <tr>
                                <td>
                                    <div style="display:flex; align-items:center; gap:12px;">
                                        <img src="<?= e(normalizeAssetUrl($product['image_path'] ?? '')) ?>" alt="<?= e($product['name_ar']) ?>" style="width:52px;height:52px;object-fit:cover;border-radius:10px;">
                                        <div>
                                            <strong><?= e($product['name_ar']) ?></strong><br>
                                        </div>
                                    </div>
                                </td>
                                <td><?= e($product['category_name'] ?: '-') ?></td>
                                <td><?= formatMoney(productCurrentPrice($product)) ?></td>
                                <td><?= (int) $product['is_archived'] === 1 ? 'محذوف من المتجر' : ((int) $product['is_published'] === 1 ? 'ظاهر للعملاء' : 'مخفي عن العملاء') ?></td>
                                <td>
                                    <div class="product-actions">
                                        <a class="btn btn-secondary" href="<?= e(urlFor('admin/products.php?edit=' . (int) $product['id'] . '#product-form')) ?>">تعديل</a>
                                        <form method="post" onsubmit="return confirm('هل تريد بالتأكيد <?= (int) $product['is_archived'] === 1 ? 'استعادة' : 'حذف' ?> هذا المنتج؟');">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                                            <input type="hidden" name="product_action" value="<?= (int) $product['is_archived'] === 1 ? 'restore' : 'archive' ?>">
                                            <button class="btn <?= (int) $product['is_archived'] === 1 ? 'btn-primary' : 'btn-danger' ?>" type="submit"><?= (int) $product['is_archived'] === 1 ? 'استعادة' : 'حذف من المتجر' ?></button>
                                        </form>
                                        <form method="post" onsubmit="return confirm('سيتم حذف المنتج ومخزونه نهائياً. ستبقى سجلات الطلبات والمشتريات محفوظة دون ارتباط بالمقاس. هل تريد المتابعة؟');">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                                            <input type="hidden" name="product_action" value="permanent_delete">
                                            <button class="btn btn-danger" type="submit">حذف نهائي</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
<script>
    const quantitySection = document.querySelector('[data-product-quantity-section]');
    if (quantitySection) {
        const addInput = quantitySection.querySelector('[data-quantity-add]');
        const reduceInput = quantitySection.querySelector('[data-quantity-reduce]');
        const preview = quantitySection.querySelector('[data-quantity-preview]');
        const currentAvailable = Number(quantitySection.dataset.currentAvailable || 0);

        const updateQuantityPreview = () => {
            const add = Math.max(0, Number.parseInt(addInput.value, 10) || 0);
            const reduce = Math.max(0, Number.parseInt(reduceInput.value, 10) || 0);
            reduceInput.disabled = add > 0;
            addInput.disabled = reduce > 0;
            const resultingAvailable = currentAvailable + add - reduce;
            preview.classList.toggle('is-error', resultingAvailable < 0);
            preview.textContent = resultingAvailable < 0
                ? 'لا يمكن إنقاص الكمية؛ إذ ستصبح أقل من صفر أو من الكمية المحجوزة.'
                : `الكمية المتاحة بعد الحفظ: ${resultingAvailable}`;
        };

        addInput.addEventListener('input', updateQuantityPreview);
        reduceInput.addEventListener('input', updateQuantityPreview);
        updateQuantityPreview();
    }
</script>
<script>
    const imageInput = document.querySelector('[data-image-upload]');
    const imagePreview = document.querySelector('[data-image-preview]');
    const imageFeedback = document.querySelector('[data-image-feedback]');
    const existingImageCards = Array.from(document.querySelectorAll('.admin-image-card:not(.upload-image-card)'));
    const removedImageCheckboxes = Array.from(document.querySelectorAll('input[name="remove_image_ids[]"]'));
    const previewObjectUrls = [];
    const categorySelect = document.querySelector('[data-shoes-category-id]');
    const sizeOptions = Array.from(document.querySelectorAll('.size-option'));
    const sizeSection = document.querySelector('[data-size-section]');

    function updateAvailableSizes() {
        const isShoes = categorySelect.value === categorySelect.dataset.shoesCategoryId;
        const isAccessories = categorySelect.dataset.accessoriesCategoryId !== '0'
            && categorySelect.value === categorySelect.dataset.accessoriesCategoryId;
        sizeSection.hidden = isAccessories;
        sizeOptions.forEach((option) => {
            const isNumericSize = option.dataset.shoeSize === '1';
            const visible = !isAccessories && isShoes === isNumericSize;
            option.hidden = !visible;
            if (!visible) {
                option.querySelector('input').checked = false;
            }
        });
    }

    function renderImagePreview() {
        previewObjectUrls.forEach((objectUrl) => URL.revokeObjectURL(objectUrl));
        previewObjectUrls.length = 0;
        imagePreview.replaceChildren();
        imageFeedback.classList.remove('is-error');
        const remainingSlots = 5 - existingImageCards.filter((card) => {
            const checkbox = card.querySelector('input[name="remove_image_ids[]"]');
            return !checkbox || !checkbox.checked;
        }).length;
        const files = Array.from(imageInput.files || []);

        if (files.length > remainingSlots) {
            imageInput.value = '';
            imageFeedback.textContent = `يمكن إضافة ${Math.max(remainingSlots, 0)} صورة فقط بناءً على الصور الحالية.`;
            imageFeedback.classList.add('is-error');
            return;
        }

        imageFeedback.textContent = files.length
            ? `تم اختيار ${files.length} من ${Math.max(remainingSlots, 0)} صور متاحة.`
            : `يمكن إضافة ${Math.max(remainingSlots, 0)} صور.`;

        files.forEach((file) => {
            const card = document.createElement('figure');
            card.className = 'admin-image-card upload-image-card';
            const image = document.createElement('img');
            image.alt = file.name;
            const objectUrl = URL.createObjectURL(file);
            previewObjectUrls.push(objectUrl);
            image.src = objectUrl;
            const caption = document.createElement('figcaption');
            caption.className = 'admin-image-card-caption';
            caption.textContent = file.name;
            card.append(image, caption);
            imagePreview.append(card);
        });
    }

    imageInput.addEventListener('change', renderImagePreview);
    categorySelect.addEventListener('change', updateAvailableSizes);
    removedImageCheckboxes.forEach((checkbox) => {
        checkbox.addEventListener('change', () => {
            checkbox.closest('.admin-image-card').classList.toggle('is-marked-for-removal', checkbox.checked);
            renderImagePreview();
        });
    });
    updateAvailableSizes();
    renderImagePreview();

    const colorPanel = document.querySelector('[data-color-panel]');
    const colorTrigger = document.querySelector('[data-color-trigger]');
    const colorChips = document.querySelector('[data-color-chips]');
    const customColorPicker = document.querySelector('[data-custom-color-picker]');
    const customColorName = document.querySelector('[data-custom-color-name]');

    function addProductColor(name, hex) {
        const normalizedHex = hex.toUpperCase();
        if (Array.from(colorChips.querySelectorAll('[data-selected-color-hex]'))
            .some((input) => input.value.toUpperCase() === normalizedHex)) {
            return;
        }

        const chip = document.createElement('span');
        chip.className = 'product-color-chip';
        chip.dataset.colorChip = '';
        const swatch = document.createElement('i');
        swatch.style.setProperty('--swatch-color', normalizedHex);
        const label = document.createTextNode(`${name} `);
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.textContent = '×';
        remove.setAttribute('aria-label', `إزالة اللون ${name}`);
        remove.addEventListener('click', () => chip.remove());
        const nameInput = document.createElement('input');
        nameInput.type = 'hidden';
        nameInput.name = 'product_colors[name_ar][]';
        nameInput.value = name;
        nameInput.dataset.selectedColorName = '';
        const hexInput = document.createElement('input');
        hexInput.type = 'hidden';
        hexInput.name = 'product_colors[hex_code][]';
        hexInput.value = normalizedHex;
        hexInput.dataset.selectedColorHex = '';
        chip.append(swatch, label, remove, nameInput, hexInput);
        colorChips.append(chip);
    }

    colorTrigger.addEventListener('click', () => {
        colorPanel.hidden = !colorPanel.hidden;
        colorTrigger.setAttribute('aria-expanded', String(!colorPanel.hidden));
    });
    colorPanel.querySelectorAll('[data-color-option]').forEach((option) => {
        option.addEventListener('click', () => addProductColor(option.dataset.colorName, option.dataset.colorHex));
    });
    colorChips.querySelectorAll('[data-remove-color]').forEach((button) => {
        button.addEventListener('click', () => button.closest('[data-color-chip]').remove());
    });
    colorPanel.querySelector('[data-add-custom-color]').addEventListener('click', () => {
        const name = customColorName.value.trim();
        if (!name) {
            customColorName.setCustomValidity('أدخل اسم اللون بالعربية.');
            customColorName.reportValidity();
            return;
        }
        customColorName.setCustomValidity('');
        addProductColor(name, customColorPicker.value);
        customColorName.value = '';
    });
</script>
</body>
</html>
