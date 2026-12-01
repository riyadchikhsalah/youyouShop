<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function formatMoney(float $amount): string
{
    return '<bdi class="money" dir="ltr">' . number_format($amount, 2, '.', ',') . ' DZD</bdi>';
}

function normalizeArabicSearchTerm(string $value): string
{
    $value = mb_strtolower(trim($value), 'UTF-8');
    return strtr($value, [
        'أ' => 'ا',
        'إ' => 'ا',
        'آ' => 'ا',
        'ٱ' => 'ا',
        'ة' => 'ه',
        'ى' => 'ي',
    ]);
}

function arabicSearchSqlExpression(string $column): string
{
    $expression = 'LOWER(' . $column . ')';
    foreach (['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي'] as $from => $to) {
        $expression = 'REPLACE(' . $expression . ', ' . db()->quote($from) . ', ' . db()->quote($to) . ')';
    }
    return $expression;
}

function siteBasePath(): string
{
    $documentRoot = str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? '');
    $projectRoot = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');

    if ($documentRoot === '' || $projectRoot === '') {
        return '';
    }

    $documentRoot = rtrim($documentRoot, '/');
    $projectRoot = rtrim($projectRoot, '/');

    if (str_starts_with($projectRoot, $documentRoot)) {
        $relative = substr($projectRoot, strlen($documentRoot));
        return trim($relative, '/');
    }

    return '';
}

function urlFor(string $path = ''): string
{
    $base = siteBasePath();
    $cleanPath = trim($path, '/');

    if ($cleanPath === '') {
        return $base === '' ? '/' : '/' . $base;
    }

    return $base === '' ? '/' . $cleanPath : '/' . $base . '/' . $cleanPath;
}

function assetUrl(string $path): string
{
    return urlFor('assets/' . ltrim($path, '/'));
}

function productUrl(string $slug): string
{
    return urlFor('product/' . trim($slug, '/'));
}

function fallbackProductImage(): string
{
    return 'https://images.unsplash.com/photo-1521572267360-ee0c2909d518?auto=format&fit=crop&w=900&q=80';
}

function normalizeAssetUrl(?string $path): string
{
    $value = trim((string) ($path ?? ''));

    if ($value === '') {
        return fallbackProductImage();
    }

    if (preg_match('#^(https?:)?//#i', $value)) {
        return $value;
    }

    if (str_contains($value, '://')) {
        return $value;
    }

    $basePath = siteBasePath();
    $basePrefix = $basePath === '' ? '' : '/' . trim($basePath, '/');
    if ($basePrefix !== '' && ($value === $basePrefix || str_starts_with($value, $basePrefix . '/'))) {
        return $value;
    }

    $value = ltrim($value, '/');
    if ($value === '') {
        return fallbackProductImage();
    }

    return urlFor($value);
}

function redirect(string $path): void
{
    $target = $path;
    if (!preg_match('#^(https?:)?//#', $path)) {
        $target = urlFor($path);
    }

    header('Location: ' . $target);
    exit;
}

function csrfToken(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrfToken()) . '">';
}

function slugify(string $value): string
{
    $value = trim(strtolower($value));
    $value = preg_replace('/[^\p{Arabic}a-z0-9\s-]+/u', '', $value);
    $value = preg_replace('/[\s_-]+/', '-', $value);
    $value = trim((string) $value, '-');

    return $value !== '' ? $value : 'item';
}

function verifyCsrf(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $expected = $_SESSION['csrf_token'] ?? '';
    $actual = $_POST['csrf'] ?? '';

    if (!hash_equals($expected, (string) $actual)) {
        throw new InvalidArgumentException('Session token invalide.');
    }
}

function getOrderStatusOptions(): array
{
    return [
        'pending' => 'قيد الانتظار',
        'confirmed' => 'مؤكد',
        'preparing' => 'قيد التحضير',
        'shipped' => 'تم الشحن',
        'delivered' => 'تم التوصيل',
        'sold' => 'بيعت',
        'rejected' => 'رفضت',
        'cancelled' => 'ملغي',
        'returned' => 'مرتجع',
    ];
}

function ensureInventoryBalance(int $variantId): void
{
    $stmt = db()->prepare(
        'INSERT INTO inventory_balances (variant_id, physical_stock, reserved_stock, damaged_stock) VALUES (:variant_id, 0, 0, 0) ON DUPLICATE KEY UPDATE variant_id = variant_id'
    );
    $stmt->execute([':variant_id' => $variantId]);
}

function getCategories(): array
{
    return db()->query('SELECT * FROM categories WHERE status = "active" ORDER BY sort_order, id DESC')->fetchAll();
}

function getCategoryBySlug(string $slug): ?array
{
    $stmt = db()->prepare('SELECT * FROM categories WHERE slug = :slug AND status = "active" LIMIT 1');
    $stmt->execute([':slug' => $slug]);
    $category = $stmt->fetch();
    return $category ?: null;
}

function getStoreProductCount(): int
{
    return (int) db()->query('SELECT COUNT(*) FROM products WHERE is_published = 1 AND is_archived = 0')->fetchColumn();
}

function getProductsByCategory(int $categoryId): array
{
    $stmt = db()->prepare(
        'SELECT p.*, (SELECT COALESCE(pi.image_path, "assets/images/placeholder.png") FROM product_images pi WHERE pi.product_id = p.id AND pi.is_primary = 1 ORDER BY pi.sort_order LIMIT 1) AS image_path FROM products p WHERE p.category_id = :category_id AND p.is_published = 1 AND p.is_archived = 0 ORDER BY p.created_at DESC'
    );
    $stmt->bindValue(':category_id', $categoryId, PDO::PARAM_INT);
    $stmt->execute();
    $products = $stmt->fetchAll();
    foreach ($products as $index => $product) {
        $products[$index]['image_path'] = normalizeAssetUrl($product['image_path'] ?? '');
    }
    return $products;
}

function productCurrentPrice(array $product): float
{
    $salePrice = (float) ($product['sale_price'] ?? 0);
    return $salePrice > 0 ? $salePrice : (float) ($product['regular_price'] ?? 0);
}

function getLatestProducts(int $limit = 8): array
{
    $stmt = db()->prepare(
        'SELECT p.*, (SELECT COALESCE(pi.image_path, "assets/images/placeholder.png") FROM product_images pi WHERE pi.product_id = p.id AND pi.is_primary = 1 ORDER BY pi.sort_order LIMIT 1) AS image_path FROM products p WHERE p.is_published = 1 AND p.is_archived = 0 ORDER BY p.created_at DESC LIMIT :limit'
    );
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    $products = $stmt->fetchAll();
    foreach ($products as $index => $product) {
        $products[$index]['image_path'] = normalizeAssetUrl($product['image_path'] ?? '');
    }
    return $products;
}

function generateMissingMonthlyReports(?DateTimeImmutable $now = null): int
{
    $pdo = db();
    $firstOrder = $pdo->query('SELECT MIN(created_at) FROM orders')->fetchColumn();
    $now ??= new DateTimeImmutable('now');
    $lastCompletedMonth = $now->modify('first day of this month')->modify('-1 month');
    $month = $firstOrder
        ? (new DateTimeImmutable((string) $firstOrder))->modify('first day of this month')->setTime(0, 0)
        : $lastCompletedMonth;
    $generated = 0;

    while ($month <= $lastCompletedMonth) {
        $monthStart = $month->format('Y-m-01');
        $nextMonth = $month->modify('+1 month')->format('Y-m-01');
        $monthKey = $month->format('Y-m');
        $pdo->beginTransaction();
        try {
            $claim = $pdo->prepare('INSERT IGNORE INTO monthly_report_runs (report_month) VALUES (:report_month)');
            $claim->execute([':report_month' => $monthStart]);
            if ($claim->rowCount() === 1) {
                $existingReport = $pdo->prepare('SELECT id FROM manual_reports WHERE report_month = :report_month LIMIT 1');
                $existingReport->execute([':report_month' => $monthStart]);
                if (!$existingReport->fetchColumn()) {
                    $summaryStmt = $pdo->prepare(
                        'SELECT
                            COALESCE(SUM(CASE WHEN status = "sold" THEN total_amount ELSE 0 END), 0) AS sales_total,
                            SUM(status = "confirmed") AS confirmed_count,
                            SUM(status = "sold") AS sold_count,
                            SUM(status = "rejected") AS rejected_count
                         FROM orders WHERE created_at >= :month_start AND created_at < :next_month'
                    );
                    $summaryStmt->execute([':month_start' => $monthStart, ':next_month' => $nextMonth]);
                    $summary = $summaryStmt->fetch();
                    $productsStmt = $pdo->prepare(
                        'SELECT oi.product_name, SUM(oi.quantity) AS quantity_sold
                         FROM order_items oi JOIN orders o ON o.id = oi.order_id
                         WHERE o.status = "sold" AND o.created_at >= :month_start AND o.created_at < :next_month
                         GROUP BY oi.product_name ORDER BY oi.product_name'
                    );
                    $productsStmt->execute([':month_start' => $monthStart, ':next_month' => $nextMonth]);
                    $productLines = [];
                    foreach ($productsStmt->fetchAll() as $product) {
                        $productLines[] = $product['product_name'] . ': ' . (int) $product['quantity_sold'];
                    }
                    $description = implode("\n", [
                        'إجمالي المبيعات: ' . "\u{2066}" . number_format((float) $summary['sales_total'], 2, '.', ',') . ' DZD' . "\u{2069}",
                        'الطلبات المؤكدة: ' . (int) $summary['confirmed_count'],
                        'الطلبات المباعة: ' . (int) $summary['sold_count'],
                        'الطلبات المرفوضة: ' . (int) $summary['rejected_count'],
                        'المنتجات المباعة (الكمية):',
                        $productLines !== [] ? implode("\n", $productLines) : 'لا توجد منتجات مباعة.',
                    ]);
                    $reportDate = $month->modify('last day of this month')->format('Y-m-d');
                    $report = $pdo->prepare(
                        'INSERT INTO manual_reports (title, description, report_date, report_type, report_month)
                         VALUES (:title, :description, :report_date, "monthly", :report_month)'
                    );
                    $report->execute([
                        ':title' => 'التقرير الشهري ' . $monthKey,
                        ':description' => $description,
                        ':report_date' => $reportDate,
                        ':report_month' => $monthStart,
                    ]);
                    $generated++;
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        $month = $month->modify('+1 month');
    }

    return $generated;
}

function getOutOfStockProducts(): array
{
    return db()->query(
        'SELECT p.id, p.name_ar, COALESCE(SUM(ib.available_stock), 0) AS available_stock
         FROM products p
         JOIN product_variants pv ON pv.product_id = p.id AND pv.status = "active"
         LEFT JOIN inventory_balances ib ON ib.variant_id = pv.id
         WHERE p.is_archived = 0
         GROUP BY p.id, p.name_ar
         HAVING COALESCE(SUM(ib.available_stock), 0) <= 0
         ORDER BY p.name_ar'
    )->fetchAll();
}

function getUnreadStockNotificationCount(): int
{
    return (int) db()->query('SELECT COUNT(*) FROM stock_notifications WHERE read_at IS NULL')->fetchColumn();
}

function getStockNotifications(): array
{
    return db()->query('SELECT id, product_name, created_at, read_at FROM stock_notifications ORDER BY created_at DESC, id DESC')->fetchAll();
}

function markStockNotificationRead(int $notificationId): void
{
    $stmt = db()->prepare('UPDATE stock_notifications SET read_at = CURRENT_TIMESTAMP WHERE id = :id AND read_at IS NULL');
    $stmt->execute([':id' => $notificationId]);
}

function markAllStockNotificationsRead(): void
{
    db()->exec('UPDATE stock_notifications SET read_at = CURRENT_TIMESTAMP WHERE read_at IS NULL');
}

function getProductBySlug(string $slug): ?array
{
    $stmt = db()->prepare('SELECT p.*, c.slug AS category_slug FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE p.slug = :slug AND p.is_published = 1 AND p.is_archived = 0 LIMIT 1');
    $stmt->execute([':slug' => $slug]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function getProductImages(int $productId): array
{
    $stmt = db()->prepare('SELECT * FROM product_images WHERE product_id = :productId ORDER BY sort_order, id ASC');
    $stmt->execute([':productId' => $productId]);
    $images = $stmt->fetchAll();
    foreach ($images as $index => $image) {
        $images[$index]['image_path'] = normalizeAssetUrl($image['image_path'] ?? '');
    }
    return $images;
}

function getProductVariants(int $productId): array
{
    $stmt = db()->prepare(
        'SELECT pv.*, s.name_ar AS size_name_ar, s.name_en AS size_name_en, c.name_ar AS color_name_ar, c.name_en AS color_name_en, c.hex_code, ib.available_stock, ib.physical_stock, ib.reserved_stock FROM product_variants pv LEFT JOIN sizes s ON s.id = pv.size_id LEFT JOIN colors c ON c.id = pv.color_id LEFT JOIN inventory_balances ib ON ib.variant_id = pv.id WHERE pv.product_id = :productId AND pv.status = "active" ORDER BY s.sort_order, c.sort_order, pv.id ASC'
    );
    $stmt->execute([':productId' => $productId]);
    return $stmt->fetchAll();
}

function getProductColors(int $productId): array
{
    $stmt = db()->prepare(
        'SELECT id, name_ar, hex_code FROM product_colors WHERE product_id = :product_id ORDER BY sort_order, id'
    );
    $stmt->execute([':product_id' => $productId]);
    return $stmt->fetchAll();
}

function getVariantById(int $variantId): ?array
{
    $stmt = db()->prepare(
        'SELECT pv.*, s.name_ar AS size_name_ar, s.name_en AS size_name_en, c.name_ar AS color_name_ar, c.name_en AS color_name_en, c.hex_code, ib.available_stock, ib.physical_stock, ib.reserved_stock FROM product_variants pv LEFT JOIN sizes s ON s.id = pv.size_id LEFT JOIN colors c ON c.id = pv.color_id LEFT JOIN inventory_balances ib ON ib.variant_id = pv.id WHERE pv.id = :variantId AND pv.status = "active" LIMIT 1'
    );
    $stmt->execute([':variantId' => $variantId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function getRelatedProducts(int $productId, int $limit = 4): array
{
    $stmt = db()->prepare(
        'SELECT p.*, (SELECT COALESCE(pi.image_path, "assets/images/placeholder.png") FROM product_images pi WHERE pi.product_id = p.id AND pi.is_primary = 1 ORDER BY pi.sort_order LIMIT 1) AS image_path FROM products p WHERE p.id != :productId AND p.is_published = 1 AND p.is_archived = 0 ORDER BY p.created_at DESC LIMIT :limit'
    );
    $stmt->bindValue(':productId', $productId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    $products = $stmt->fetchAll();
    foreach ($products as $index => $product) {
        $products[$index]['image_path'] = normalizeAssetUrl($product['image_path'] ?? '');
    }
    return $products;
}

function isAdminLoggedIn(): bool
{
    return !empty($_SESSION['admin_id']);
}

function requireAdmin(): void
{
    if (!isAdminLoggedIn()) {
        redirect('admin/login.php');
    }
}

function getOrderStatusLabel(string $status): string
{
    $map = [
        'pending' => 'في الانتظار',
        'confirmed' => 'مؤكد',
        'preparing' => 'قيد التحضير',
        'shipped' => 'تم الشحن',
        'delivered' => 'تم التوصيل',
        'sold' => 'بيعت',
        'rejected' => 'رفضت',
        'cancelled' => 'ملغي',
        'returned' => 'مرتجع',
    ];

    return $map[$status] ?? ucfirst($status);
}

function getDashboardStats(): array
{
    $pdo = db();
    return [
        'products' => (int) $pdo->query('SELECT COUNT(*) FROM products WHERE is_published = 1 AND is_archived = 0')->fetchColumn(),
        'categories' => (int) $pdo->query('SELECT COUNT(*) FROM categories WHERE status = "active"')->fetchColumn(),
        'orders' => (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn(),
        'new_orders' => (int) $pdo->query('SELECT COUNT(*) FROM orders WHERE status = "pending"')->fetchColumn(),
        'confirmed_orders' => (int) $pdo->query('SELECT COUNT(*) FROM orders WHERE status = "confirmed"')->fetchColumn(),
        'preparing_orders' => (int) $pdo->query('SELECT COUNT(*) FROM orders WHERE status = "preparing"')->fetchColumn(),
        'shipped_orders' => (int) $pdo->query('SELECT COUNT(*) FROM orders WHERE status = "shipped"')->fetchColumn(),
        'delivered_orders' => (int) $pdo->query('SELECT COUNT(*) FROM orders WHERE status = "delivered"')->fetchColumn(),
        'cancelled_orders' => (int) $pdo->query('SELECT COUNT(*) FROM orders WHERE status = "cancelled"')->fetchColumn(),
        'returned_orders' => (int) $pdo->query('SELECT COUNT(*) FROM orders WHERE status = "returned"')->fetchColumn(),
        'physical_stock' => (int) $pdo->query('SELECT COALESCE(SUM(stock_added + stock_adjustment), 0) FROM inventory_balances')->fetchColumn(),
        'reserved_stock' => (int) $pdo->query('SELECT COALESCE(SUM(reserved_stock), 0) FROM inventory_balances')->fetchColumn(),
        'available_stock' => (int) $pdo->query('SELECT COALESCE(SUM(available_stock), 0) FROM inventory_balances')->fetchColumn(),
        'rejected_orders' => (int) $pdo->query('SELECT COUNT(*) FROM orders WHERE status = "rejected"')->fetchColumn(),
        'sales_total' => (float) $pdo->query('SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE status IN ("sold", "delivered")')->fetchColumn(),
        'purchase_total' => (float) $pdo->query('SELECT COALESCE(SUM(unit_cost * quantity_ordered), 0) FROM purchase_items')->fetchColumn(),
    ];
}

function adjustProductAvailableQuantity(PDO $pdo, int $productId, int $quantityChange, ?int $adminId): void
{
    if ($productId <= 0 || $quantityChange === 0 || abs($quantityChange) > 2147483647) {
        throw new InvalidArgumentException('أدخل كمية موجبة وصحيحة للإضافة أو الإنقاص.');
    }

    $productStmt = $pdo->prepare('SELECT id, name_ar FROM products WHERE id = :id FOR UPDATE');
    $productStmt->execute([':id' => $productId]);
    $product = $productStmt->fetch();
    if (!$product) {
        throw new InvalidArgumentException('المنتج غير موجود.');
    }

    $balanceStmt = $pdo->prepare(
        'SELECT pv.id AS variant_id, ib.physical_stock, ib.reserved_stock, ib.damaged_stock,
                ib.available_stock, ib.stock_adjustment
         FROM product_variants pv
         JOIN inventory_balances ib ON ib.variant_id = pv.id
         WHERE pv.product_id = :product_id AND pv.status = "active"
         ORDER BY pv.id
         FOR UPDATE'
    );
    $balanceStmt->execute([':product_id' => $productId]);
    $balances = $balanceStmt->fetchAll();
    if ($balances === []) {
        throw new InvalidArgumentException('لا توجد مقاسات نشطة لهذا المنتج لإدارة كميته.');
    }

    $oldQuantity = array_sum(array_map(static fn (array $balance): int => (int) $balance['available_stock'], $balances));
    if ($quantityChange < 0 && -$quantityChange > $oldQuantity) {
        throw new InvalidArgumentException('لا يمكن إنقاص هذه الكمية؛ إذ سيصبح المتاح أقل من صفر أو من الكمية المحجوزة.');
    }

    $balanceUpdate = $pdo->prepare(
        'UPDATE inventory_balances
         SET physical_stock = :physical_stock, stock_adjustment = stock_adjustment + :adjustment
         WHERE variant_id = :variant_id'
    );
    $movementInsert = $pdo->prepare(
        'INSERT INTO inventory_movements
            (variant_id, movement_type, quantity_in, quantity_out, physical_stock_before, physical_stock_after,
             reserved_stock_before, reserved_stock_after, damaged_stock_before, damaged_stock_after,
             reason, reference_type, reference_id, created_by)
         VALUES
            (:variant_id, "stock_adjustment", :quantity_in, :quantity_out, :physical_before, :physical_after,
             :reserved_before, :reserved_after, :damaged_before, :damaged_after,
             :reason, "product", :reference_id, :created_by)'
    );

    $remaining = abs($quantityChange);
    $baseAddition = $quantityChange > 0 ? intdiv($quantityChange, count($balances)) : 0;
    $additionRemainder = $quantityChange > 0 ? $quantityChange % count($balances) : 0;
    foreach ($balances as $index => $balance) {
        $physicalBefore = (int) $balance['physical_stock'];
        $reserved = (int) $balance['reserved_stock'];
        $damaged = (int) $balance['damaged_stock'];
        $adjustmentBefore = (int) $balance['stock_adjustment'];
        if ($quantityChange > 0) {
            $variantChange = $baseAddition + ($index < $additionRemainder ? 1 : 0);
        } else {
            $quantityToRemove = min((int) $balance['available_stock'], $remaining);
            $variantChange = -$quantityToRemove;
            $remaining -= $quantityToRemove;
        }
        if ($variantChange === 0) {
            continue;
        }

        $physicalAfter = $physicalBefore + $variantChange;
        $adjustmentAfter = $adjustmentBefore + $variantChange;
        if ($physicalAfter > 2147483647 || $adjustmentAfter > 2147483647 || $adjustmentAfter < -2147483648) {
            throw new InvalidArgumentException('الكمية الناتجة تتجاوز الحد المسموح به للمخزون.');
        }
        $balanceUpdate->execute([
            ':physical_stock' => $physicalAfter,
            ':adjustment' => $variantChange,
            ':variant_id' => $balance['variant_id'],
        ]);
        $movementInsert->execute([
            ':variant_id' => $balance['variant_id'],
            ':quantity_in' => max(0, $variantChange),
            ':quantity_out' => max(0, -$variantChange),
            ':physical_before' => $physicalBefore,
            ':physical_after' => $physicalAfter,
            ':reserved_before' => $reserved,
            ':reserved_after' => $reserved,
            ':damaged_before' => $damaged,
            ':damaged_after' => $damaged,
            ':reason' => 'تعديل كمية المنتج من صفحة تعديل المنتج',
            ':reference_id' => $productId,
            ':created_by' => $adminId,
        ]);
    }

    $newQuantity = $oldQuantity + $quantityChange;
    $historyInsert = $pdo->prepare(
        'INSERT INTO product_quantity_adjustments
            (product_id, product_name, old_quantity, new_quantity, quantity_change, created_by)
         VALUES (:product_id, :product_name, :old_quantity, :new_quantity, :quantity_change, :created_by)'
    );
    $historyInsert->execute([
        ':product_id' => $productId,
        ':product_name' => $product['name_ar'],
        ':old_quantity' => $oldQuantity,
        ':new_quantity' => $newQuantity,
        ':quantity_change' => $quantityChange,
        ':created_by' => $adminId,
    ]);
}

function deleteOrder(PDO $pdo, int $orderId, ?int $adminId): void
{
    $orderStmt = $pdo->prepare('SELECT id, order_reference FROM orders WHERE id = :id FOR UPDATE');
    $orderStmt->execute([':id' => $orderId]);
    $order = $orderStmt->fetch();
    if (!$order) {
        throw new InvalidArgumentException('الطلب غير موجود.');
    }

    $itemsStmt = $pdo->prepare('SELECT id, variant_id, reserved_quantity FROM order_items WHERE order_id = :order_id FOR UPDATE');
    $itemsStmt->execute([':order_id' => $orderId]);
    $items = $itemsStmt->fetchAll();
    $balanceStmt = $pdo->prepare('SELECT physical_stock, reserved_stock FROM inventory_balances WHERE variant_id = :variant_id FOR UPDATE');
    $balanceUpdate = $pdo->prepare('UPDATE inventory_balances SET reserved_stock = :reserved_after WHERE variant_id = :variant_id');
    $movementStmt = $pdo->prepare(
        'INSERT INTO inventory_movements (variant_id, movement_type, quantity_in, quantity_out, physical_stock_before, physical_stock_after, reserved_stock_before, reserved_stock_after, reason, reference_type, reference_id, created_by) VALUES (:variant_id, "reservation_release", 0, 0, :physical_before, :physical_after, :reserved_before, :reserved_after, :reason, "order", :order_id, :created_by)'
    );

    foreach ($items as $item) {
        $variantId = $item['variant_id'] === null ? 0 : (int) $item['variant_id'];
        $reservedToRelease = (int) $item['reserved_quantity'];
        if ($variantId <= 0 || $reservedToRelease <= 0) {
            continue;
        }

        $balanceStmt->execute([':variant_id' => $variantId]);
        $balance = $balanceStmt->fetch();
        if (!$balance) {
            throw new RuntimeException('تعذر العثور على رصيد مخزون أحد منتجات الطلب.');
        }
        $physical = (int) $balance['physical_stock'];
        $reservedBefore = (int) $balance['reserved_stock'];
        $reservedAfter = $reservedBefore - min($reservedToRelease, $reservedBefore);
        if ($reservedAfter === $reservedBefore) {
            continue;
        }

        $balanceUpdate->execute([':reserved_after' => $reservedAfter, ':variant_id' => $variantId]);
        $movementStmt->execute([
            ':variant_id' => $variantId,
            ':physical_before' => $physical,
            ':physical_after' => $physical,
            ':reserved_before' => $reservedBefore,
            ':reserved_after' => $reservedAfter,
            ':reason' => 'تحرير حجز الطلب المحذوف ' . $order['order_reference'],
            ':order_id' => $orderId,
            ':created_by' => $adminId,
        ]);
    }

    $pdo->prepare('DELETE FROM returns WHERE order_id = :order_id')->execute([':order_id' => $orderId]);
    $pdo->prepare('DELETE FROM order_items WHERE order_id = :order_id')->execute([':order_id' => $orderId]);
    $pdo->prepare('DELETE FROM orders WHERE id = :order_id')->execute([':order_id' => $orderId]);
}

function updateOrderOutcome(PDO $pdo, int $orderId, string $outcome, ?int $adminId): void
{
    if (!in_array($outcome, ['sold', 'rejected'], true)) {
        throw new InvalidArgumentException('حالة الطلب غير صالحة.');
    }

    $orderStmt = $pdo->prepare('SELECT id, status, order_reference FROM orders WHERE id = :id FOR UPDATE');
    $orderStmt->execute([':id' => $orderId]);
    $order = $orderStmt->fetch();
    if (!$order) {
        throw new InvalidArgumentException('الطلب غير موجود.');
    }
    if (in_array($order['status'], ['sold', 'rejected', 'delivered', 'cancelled', 'returned'], true)) {
        throw new InvalidArgumentException('تم حسم هذا الطلب مسبقاً ولا يمكن تغيير نتيجته.');
    }

    $itemsStmt = $pdo->prepare('SELECT id, variant_id, quantity, reserved_quantity, shipped_quantity, delivered_quantity FROM order_items WHERE order_id = :order_id FOR UPDATE');
    $itemsStmt->execute([':order_id' => $orderId]);
    $items = $itemsStmt->fetchAll();
    if ($items === []) {
        throw new RuntimeException('لا يحتوي الطلب على منتجات قابلة للمعالجة.');
    }

    $balanceStmt = $pdo->prepare('SELECT physical_stock, reserved_stock FROM inventory_balances WHERE variant_id = :variant_id FOR UPDATE');
    $updateBalance = $pdo->prepare(
        'UPDATE inventory_balances SET physical_stock = :physical_after, reserved_stock = :reserved_after WHERE variant_id = :variant_id'
    );
    $movementStmt = $pdo->prepare(
        'INSERT INTO inventory_movements (variant_id, movement_type, quantity_in, quantity_out, physical_stock_before, physical_stock_after, reserved_stock_before, reserved_stock_after, reason, reference_type, reference_id, created_by) VALUES (:variant_id, :movement_type, :quantity_in, :quantity_out, :physical_before, :physical_after, :reserved_before, :reserved_after, :reason, "order", :order_id, :created_by)'
    );
    $itemUpdate = $pdo->prepare(
        'UPDATE order_items SET shipped_quantity = :shipped_quantity, delivered_quantity = :delivered_quantity, reserved_quantity = 0 WHERE id = :id'
    );

    foreach ($items as $item) {
        $variantId = $item['variant_id'] === null ? 0 : (int) $item['variant_id'];
        $quantity = (int) $item['quantity'];
        $alreadyShipped = min($quantity, (int) $item['shipped_quantity']);
        $remainingQuantity = $quantity - $alreadyShipped;

        if ($variantId > 0) {
            $balanceStmt->execute([':variant_id' => $variantId]);
            $balance = $balanceStmt->fetch();
            if (!$balance) {
                throw new RuntimeException('تعذر العثور على رصيد مخزون أحد منتجات الطلب.');
            }

            $physicalBefore = (int) $balance['physical_stock'];
            $reservedBefore = (int) $balance['reserved_stock'];
            $physicalAfter = $physicalBefore;
            $reservedAfter = $reservedBefore;
            $quantityIn = 0;
            $quantityOut = 0;
            $movementType = 'reservation_release';
            $reason = 'تحرير حجز الطلب ' . $order['order_reference'] . ' بعد رفضه';

            if ($outcome === 'sold') {
                if ($physicalBefore < $remainingQuantity) {
                    throw new InvalidArgumentException('المخزون الفعلي غير كافٍ لتأكيد بيع جميع منتجات هذا الطلب.');
                }
                $quantityOut = $remainingQuantity;
                $physicalAfter -= $quantityOut;
                $reservedToRelease = min((int) $item['reserved_quantity'], $remainingQuantity, $reservedBefore);
                $reservedAfter -= $reservedToRelease;
                $movementType = 'shipment';
                $reason = 'تسليم الطلب ' . $order['order_reference'];
            } else {
                $reservedToRelease = min((int) $item['reserved_quantity'], $remainingQuantity, $reservedBefore);
                $reservedAfter -= $reservedToRelease;
                if ($alreadyShipped > 0) {
                    $quantityIn = $alreadyShipped;
                    $physicalAfter += $quantityIn;
                    $movementType = 'customer_return_resalable';
                    $reason = 'إعادة مخزون الطلب المرفوض ' . $order['order_reference'];
                }
            }

            if ($physicalAfter !== $physicalBefore || $reservedAfter !== $reservedBefore) {
                $updateBalance->execute([
                    ':physical_after' => $physicalAfter,
                    ':reserved_after' => $reservedAfter,
                    ':variant_id' => $variantId,
                ]);
                $movementStmt->execute([
                    ':variant_id' => $variantId,
                    ':movement_type' => $movementType,
                    ':quantity_in' => $quantityIn,
                    ':quantity_out' => $quantityOut,
                    ':physical_before' => $physicalBefore,
                    ':physical_after' => $physicalAfter,
                    ':reserved_before' => $reservedBefore,
                    ':reserved_after' => $reservedAfter,
                    ':reason' => $reason,
                    ':order_id' => $orderId,
                    ':created_by' => $adminId,
                ]);
            }
        }

        $itemUpdate->execute([
            ':shipped_quantity' => $outcome === 'sold' ? $quantity : $alreadyShipped,
            ':delivered_quantity' => $outcome === 'sold' ? $quantity : (int) $item['delivered_quantity'],
            ':id' => $item['id'],
        ]);
    }

    $reservationStatus = $outcome === 'sold' ? 'consumed' : 'released';
    $reservationUpdate = $pdo->prepare(
        'UPDATE order_reservations SET status = :status, released_at = IF(:released_status = "released", CURRENT_TIMESTAMP, released_at) WHERE order_id = :order_id AND status = "active"'
    );
    $reservationUpdate->execute([
        ':status' => $reservationStatus,
        ':released_status' => $reservationStatus,
        ':order_id' => $orderId,
    ]);

    $statusUpdate = $pdo->prepare('UPDATE orders SET status = :status WHERE id = :id');
    $statusUpdate->execute([':status' => $outcome, ':id' => $orderId]);

    $history = $pdo->prepare(
        'INSERT INTO order_status_history (order_id, previous_status, new_status, notes, changed_by) VALUES (:order_id, :previous_status, :new_status, :notes, :changed_by)'
    );
    $history->execute([
        ':order_id' => $orderId,
        ':previous_status' => $order['status'],
        ':new_status' => $outcome,
        ':notes' => $outcome === 'sold' ? 'تم تأكيد استلام العميل للطلب.' : 'رفض العميل استلام الطلب وتم تحرير المخزون المحجوز.',
        ':changed_by' => $adminId,
    ]);
}
