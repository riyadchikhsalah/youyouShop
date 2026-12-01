<?php

declare(strict_types=1);

require_once __DIR__ . '/config/functions.php';

$errors = [];
$successReference = '';
$submittedMode = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();

        $submittedMode = (string) ($_POST['order_mode'] ?? 'single');
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $wilaya = trim((string) ($_POST['wilaya'] ?? ''));
        $commune = trim((string) ($_POST['commune'] ?? ''));
        $address = trim((string) ($_POST['address'] ?? ''));

        if ($fullName === '' || $phone === '' || $wilaya === '' || $commune === '') {
            throw new InvalidArgumentException('يرجى ملء جميع الحقول المطلوبة.');
        }

        $requestedItems = [];
        if ($submittedMode === 'cart') {
            $cartJson = (string) ($_POST['order_items'] ?? '');
            try {
                $decodedCart = json_decode($cartJson, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new InvalidArgumentException('تعذر قراءة قائمة الطلبيات. يرجى تحديث القائمة والمحاولة مرة أخرى.');
            }
            if (!is_array($decodedCart) || $decodedCart === [] || count($decodedCart) > 25) {
                throw new InvalidArgumentException('قائمة الطلبيات فارغة أو تحتوي على عدد كبير من المنتجات.');
            }
            foreach ($decodedCart as $item) {
                if (!is_array($item)) {
                    throw new InvalidArgumentException('بيانات أحد المنتجات في قائمة الطلبيات غير صحيحة.');
                }
                $variantId = (int) ($item['variant_id'] ?? 0);
                $productId = (int) ($item['product_id'] ?? 0);
                $colorId = (int) ($item['color_id'] ?? 0);
                $quantity = (int) ($item['quantity'] ?? 0);
                if (($variantId <= 0 && $productId <= 0) || $quantity < 1 || $quantity > 10) {
                    throw new InvalidArgumentException('تحقق من المنتج والكمية لكل صنف في قائمة الطلبيات.');
                }
                $key = ($productId > 0 ? 'p' . $productId : 'v' . $variantId) . '-c' . $colorId;
                if (!isset($requestedItems[$key])) {
                    $requestedItems[$key] = [
                        'variant_id' => $variantId,
                        'product_id' => $productId,
                        'color_id' => $colorId,
                        'quantity' => 0,
                    ];
                }
                $requestedItems[$key]['quantity'] += $quantity;
                if ($requestedItems[$key]['quantity'] > 10) {
                    throw new InvalidArgumentException('لا يمكن طلب أكثر من 10 قطع من اللون والمقاس نفسيهما.');
                }
            }
        } elseif ($submittedMode === 'single') {
            $productId = (int) ($_POST['product_id'] ?? 0);
            $variantId = (int) ($_POST['variant_id'] ?? $_POST['size_id'] ?? $_POST['color_id'] ?? 0);
            $colorId = (int) ($_POST['product_color_id'] ?? 0);
            $quantity = (int) ($_POST['quantity'] ?? 0);
            if ($productId <= 0 || $quantity < 1 || $quantity > 10) {
                throw new InvalidArgumentException('يرجى اختيار المنتج والكمية بشكل صحيح.');
            }
            $requestedItems['single'] = [
                'variant_id' => $variantId,
                'product_id' => $productId,
                'color_id' => $colorId,
                'quantity' => $quantity,
            ];
        } else {
            throw new InvalidArgumentException('طريقة إرسال الطلب غير صحيحة.');
        }

        $pdo = db();
        $pdo->beginTransaction();

        $productLookup = $pdo->prepare(
            'SELECT p.id, p.name_ar, p.sale_price, p.regular_price, cat.slug AS category_slug
             FROM products p LEFT JOIN categories cat ON cat.id = p.category_id
             WHERE p.id = :product_id AND p.is_published = 1 AND p.is_archived = 0 FOR UPDATE'
        );
        $variantLookup = $pdo->prepare(
            'SELECT pv.id AS variant_id, pv.product_id, pv.sku, pv.size_id, s.name_ar AS size_name_ar, s.name_en AS size_name_en,
                    p.name_ar, p.sale_price, p.regular_price, cat.slug AS category_slug, ib.available_stock, ib.reserved_stock
             FROM product_variants pv JOIN products p ON p.id = pv.product_id
             LEFT JOIN categories cat ON cat.id = p.category_id LEFT JOIN sizes s ON s.id = pv.size_id
             LEFT JOIN inventory_balances ib ON ib.variant_id = pv.id
             WHERE pv.id = :variant_id AND pv.status = "active" AND p.is_published = 1 AND p.is_archived = 0 FOR UPDATE'
        );
        $accessoryVariantsLookup = $pdo->prepare(
            'SELECT pv.id AS variant_id, pv.product_id, pv.sku, pv.size_id, s.name_ar AS size_name_ar, s.name_en AS size_name_en,
                    ib.available_stock, ib.reserved_stock
             FROM product_variants pv LEFT JOIN sizes s ON s.id = pv.size_id
             LEFT JOIN inventory_balances ib ON ib.variant_id = pv.id
             WHERE pv.product_id = :product_id AND pv.status = "active"
             ORDER BY pv.id FOR UPDATE'
        );
        $productColorCount = $pdo->prepare('SELECT COUNT(*) FROM product_colors WHERE product_id = :product_id');
        $productColorLookup = $pdo->prepare('SELECT name_ar FROM product_colors WHERE product_id = :product_id AND id = :color_id LIMIT 1');
        $validatedItems = [];
        $subtotal = 0.0;
        foreach ($requestedItems as $requestedItem) {
            $quantity = (int) $requestedItem['quantity'];
            $variantId = (int) $requestedItem['variant_id'];
            $requestedProductId = (int) $requestedItem['product_id'];
            $colorId = (int) $requestedItem['color_id'];

            if ($requestedProductId > 0) {
                $productLookup->execute([':product_id' => $requestedProductId]);
                $product = $productLookup->fetch();
                if (!$product) {
                    throw new InvalidArgumentException('أحد المنتجات لم يعد متاحاً في المتجر.');
                }
            } elseif ($variantId > 0) {
                $variantLookup->execute([':variant_id' => $variantId]);
                $variant = $variantLookup->fetch();
                if (!$variant) {
                    throw new InvalidArgumentException('أحد المنتجات لم يعد متاحاً في المتجر.');
                }
                $productLookup->execute([':product_id' => $variant['product_id']]);
                $product = $productLookup->fetch();
            } else {
                throw new InvalidArgumentException('المنتج المحدد غير صحيح.');
            }

            if ($submittedMode === 'single' && (int) $product['id'] !== $productId) {
                throw new InvalidArgumentException('المنتج المحدد لا يطابق صفحة الطلب.');
            }
            $productColorCount->execute([':product_id' => $product['id']]);
            $hasProductColors = (int) $productColorCount->fetchColumn() > 0;
            $selectedColorName = '';
            if ($hasProductColors) {
                $productColorLookup->execute([':product_id' => $product['id'], ':color_id' => $colorId]);
                $selectedColorName = (string) ($productColorLookup->fetchColumn() ?: '');
                if ($selectedColorName === '') {
                    throw new InvalidArgumentException('يرجى اختيار لون صالح لكل منتج ملون.');
                }
            } elseif ($colorId > 0) {
                throw new InvalidArgumentException('اللون المحدد لا يخص هذا المنتج.');
            }

            $unitPrice = productCurrentPrice($product);
            if ($unitPrice <= 0) {
                throw new RuntimeException('سعر أحد المنتجات غير مضبوط. يرجى التواصل مع المتجر.');
            }

            if ($product['category_slug'] === 'accessories') {
                $accessoryVariantsLookup->execute([':product_id' => $product['id']]);
                $accessoryVariants = $accessoryVariantsLookup->fetchAll();
                $totalAvailable = array_sum(array_map(
                    static fn (array $row): int => max(0, (int) ($row['available_stock'] ?? 0)),
                    $accessoryVariants
                ));
                if ($totalAvailable < $quantity) {
                    throw new InvalidArgumentException('الكمية المطلوبة غير متاحة لهذا المنتج.');
                }
                $remaining = $quantity;
                foreach ($accessoryVariants as $accessoryVariant) {
                    $allocation = min($remaining, max(0, (int) ($accessoryVariant['available_stock'] ?? 0)));
                    if ($allocation === 0) {
                        continue;
                    }
                    $item = $product + $accessoryVariant;
                    $item['quantity'] = $allocation;
                    $item['unit_price'] = $unitPrice;
                    $item['subtotal'] = $unitPrice * $allocation;
                    $item['previous_reserved'] = (int) ($accessoryVariant['reserved_stock'] ?? 0);
                    $item['size_name_ar'] = '';
                    $item['size_name_en'] = '';
                    $item['order_color_name'] = $selectedColorName;
                    $validatedItems[] = $item;
                    $subtotal += $item['subtotal'];
                    $remaining -= $allocation;
                    if ($remaining === 0) {
                        break;
                    }
                }
            } else {
                if ($variantId <= 0) {
                    throw new InvalidArgumentException('يرجى اختيار المقاس المطلوب.');
                }
                $variantLookup->execute([':variant_id' => $variantId]);
                $item = $variantLookup->fetch();
                if (!$item || (int) $item['product_id'] !== (int) $product['id']) {
                    throw new InvalidArgumentException('المقاس المحدد لا يخص هذا المنتج.');
                }
                $sizeName = (string) ($item['size_name_ar'] ?: $item['size_name_en']);
                if ($item['category_slug'] === 'shoes') {
                    if (!in_array($sizeName, ['35', '36', '37', '38', '39', '40', '41', '42', '43'], true)) {
                        throw new InvalidArgumentException('مقاس الحذاء غير صالح. اختر مقاساً من 35 إلى 43.');
                    }
                } elseif (preg_match('/^\d+$/', $sizeName) === 1) {
                    throw new InvalidArgumentException('هذا المقاس الرقمي مخصص للأحذية فقط.');
                }
                if ((int) ($item['available_stock'] ?? 0) < $quantity) {
                    throw new InvalidArgumentException('الكمية المطلوبة غير متاحة للمقاس المحدد.');
                }
                $item['quantity'] = $quantity;
                $item['unit_price'] = $unitPrice;
                $item['subtotal'] = $unitPrice * $quantity;
                $item['previous_reserved'] = (int) ($item['reserved_stock'] ?? 0);
                $item['order_color_name'] = $selectedColorName;
                $validatedItems[] = $item;
                $subtotal += $item['subtotal'];
            }
        }

        $reference = 'YY-' . date('YmdHis') . '-' . random_int(100, 999);

        $customerStmt = $pdo->prepare('INSERT INTO customers (full_name, phone, email, status) VALUES (:full_name, :phone, :email, "active")');
        $customerStmt->execute([':full_name' => $fullName, ':phone' => $phone, ':email' => '']);
        $customerId = (int) $pdo->lastInsertId();

        $addressStmt = $pdo->prepare('INSERT INTO customer_addresses (customer_id, wilaya, commune, street_address, is_default) VALUES (:customer_id, :wilaya, :commune, :address, 1)');
        $addressStmt->execute([':customer_id' => $customerId, ':wilaya' => $wilaya, ':commune' => $commune, ':address' => $address]);

        $orderStmt = $pdo->prepare('INSERT INTO orders (order_reference, customer_id, customer_name, customer_phone, wilaya, commune, delivery_address, payment_method, shipping_fee, subtotal, total_amount, status) VALUES (:reference, :customer_id, :full_name, :phone, :wilaya, :commune, :address, "cod", 0.00, :subtotal, :total_amount, "pending")');
        $orderStmt->execute([
            ':reference' => $reference,
            ':customer_id' => $customerId,
            ':full_name' => $fullName,
            ':phone' => $phone,
            ':wilaya' => $wilaya,
            ':commune' => $commune,
            ':address' => $address,
            ':subtotal' => $subtotal,
            ':total_amount' => $subtotal,
        ]);
        $orderId = (int) $pdo->lastInsertId();

        $orderItemStmt = $pdo->prepare('INSERT INTO order_items (order_id, variant_id, product_name, product_category_slug, size_name, color_name, sku, quantity, unit_price, discount_amount, subtotal, reserved_quantity) VALUES (:order_id, :variant_id, :product_name, :product_category_slug, :size_name, :color_name, :sku, :quantity, :unit_price, 0.00, :subtotal, :reserved_quantity)');
        $balanceStmt = $pdo->prepare('UPDATE inventory_balances SET reserved_stock = reserved_stock + :reserve_quantity WHERE variant_id = :variant_id AND available_stock >= :required_quantity');
        $movementStmt = $pdo->prepare('INSERT INTO inventory_movements (variant_id, movement_type, quantity_in, quantity_out, physical_stock_before, physical_stock_after, reserved_stock_before, reserved_stock_after, reason, reference_type, reference_id, created_by) SELECT variant_id, "reservation", 0, 0, physical_stock, physical_stock, reserved_stock, reserved_stock + :quantity, :reason, "order", :order_id, NULL FROM inventory_balances WHERE variant_id = :variant_id');

        foreach ($validatedItems as $item) {
            $variantId = (int) $item['variant_id'];
            $quantity = (int) $item['quantity'];
            $orderItemStmt->execute([
                ':order_id' => $orderId,
                ':variant_id' => $variantId,
                ':product_name' => $item['name_ar'],
                ':product_category_slug' => $item['category_slug'],
                ':size_name' => $item['category_slug'] === 'accessories' ? null : ($item['size_name_ar'] ?: $item['size_name_en']),
                ':color_name' => $item['order_color_name'],
                ':sku' => $item['sku'],
                ':quantity' => $quantity,
                ':reserved_quantity' => $quantity,
                ':unit_price' => $item['unit_price'],
                ':subtotal' => $item['subtotal'],
            ]);
            $balanceStmt->execute([
                ':reserve_quantity' => $quantity,
                ':variant_id' => $variantId,
                ':required_quantity' => $quantity,
            ]);
            if ($balanceStmt->rowCount() !== 1) {
                throw new InvalidArgumentException('تغير المخزون أثناء إتمام الطلب. يرجى المحاولة مرة أخرى.');
            }
            $movementStmt->execute([
                ':quantity' => $quantity,
                ':reason' => 'حجز للطلب ' . $reference,
                ':order_id' => $orderId,
                ':variant_id' => $variantId,
            ]);
        }

        $statusHistory = $pdo->prepare('INSERT INTO order_status_history (order_id, previous_status, new_status, notes, changed_by) VALUES (:order_id, NULL, "pending", "تم إنشاء الطلب بنجاح", NULL)');
        $statusHistory->execute([':order_id' => $orderId]);

        $pdo->commit();
        $successReference = $reference;
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $errors[] = $e->getMessage();
    }
}

$siteTitle = 'طلبياتك | Youyou Shop';
include __DIR__ . '/includes/header.php';
?>

<main class="container page-shell">
    <section class="checkout-box order-list-box">
        <h1>طلبياتك</h1>
        <?php if ($successReference !== ''): ?>
            <div class="alert alert-success">تم تسجيل الطلب بنجاح. رقم الطلب: <strong><?= e($successReference) ?></strong></div>
            <p><a href="<?= e(urlFor('order-success.php?reference=' . urlencode($successReference))) ?>" class="btn btn-primary">عرض تأكيد الطلب</a></p>
        <?php else: ?>
            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <?php foreach ($errors as $error): ?>
                        <p><?= e($error) ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="cart-items" data-cart-list aria-live="polite"></div>
            <p class="cart-message" data-cart-message>جارٍ تحميل قائمة الطلبيات...</p>
            <form method="post" class="checkout-form" data-cart-form hidden>
                <?= csrfField() ?>
                <input type="hidden" name="order_mode" value="cart">
                <input type="hidden" name="order_items" value="[]" data-order-items>
                <div class="field-grid">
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
                        <textarea name="address" rows="4"></textarea>
                    </label>
                </div>
                <div class="delivery-summary">
                    <p>الدفع: الدفع عند الاستلام</p>
                    <p>التوصيل داخل الجزائر</p>
                    <p class="cart-total" data-cart-total></p>
                </div>
                <button class="btn btn-primary large" type="submit">تأكيد الطلبات</button>
            </form>
        <?php endif; ?>
    </section>
</main>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const cartList = document.querySelector('[data-cart-list]');
        const cartMessage = document.querySelector('[data-cart-message]');
        const cartForm = document.querySelector('[data-cart-form]');
        const cartPayload = document.querySelector('[data-order-items]');
        const cartTotal = document.querySelector('[data-cart-total]');
        const savedOrder = <?= $successReference !== '' && $submittedMode === 'cart' ? 'true' : 'false' ?>;
        const formatMoneyElement = (amount) => {
            const element = document.createElement('bdi');
            element.dir = 'ltr';
            element.className = 'money';
            element.textContent = `${new Intl.NumberFormat('en-US', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2,
            }).format(amount)} DZD`;
            return element;
        };

    function renderCart() {
        if (!cartList || !cartMessage || !cartForm) {
            if (savedOrder && window.YouyouOrderList && window.YouyouOrderList.read().length > 0) {
                window.YouyouOrderList.save([]);
            }
            return;
        }

        try {
            const items = window.YouyouOrderList.read();
            cartList.replaceChildren();
            if (items.length === 0) {
                cartMessage.textContent = 'قائمة طلبياتك فارغة. تصفّح المنتجات واختر ما يناسبك.';
                cartForm.hidden = true;
                cartPayload.value = '[]';
                cartTotal.textContent = '';
                return;
            }

            cartMessage.textContent = 'راجع المنتجات والكميات، ثم أدخل بياناتك لتأكيد الطلب مرة واحدة.';
            cartForm.hidden = false;
            let total = 0;
            items.forEach((item, index) => {
                const row = document.createElement('article');
                row.className = 'cart-item';
                const content = document.createElement('div');
                content.className = 'cart-item-info';
                const name = document.createElement('strong');
                name.textContent = item.name || 'منتج';
                const price = document.createElement('span');
                price.append(formatMoneyElement(Number(item.price || 0)));
                content.append(name);
                if (item.size) {
                    const size = document.createElement('span');
                    size.textContent = `المقاس: ${item.size}`;
                    content.append(size);
                }
                if (item.color) {
                    const color = document.createElement('span');
                    color.textContent = `اللون: ${item.color}`;
                    content.append(color);
                }
                content.append(price);

                const quantity = document.createElement('input');
                quantity.type = 'number';
                quantity.min = '1';
                quantity.max = '10';
                quantity.value = String(Math.min(10, Math.max(1, Number(item.quantity || 1))));
                quantity.setAttribute('aria-label', `كمية ${item.name || 'المنتج'}`);
                quantity.addEventListener('change', () => {
                    items[index].quantity = Math.min(10, Math.max(1, Number(quantity.value) || 1));
                    window.YouyouOrderList.save(items);
                    renderCart();
                });

                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'btn btn-secondary';
                remove.textContent = 'إزالة';
                remove.addEventListener('click', () => {
                    items.splice(index, 1);
                    window.YouyouOrderList.save(items);
                    renderCart();
                });
                row.append(content, quantity, remove);
                cartList.append(row);
                total += Number(item.price || 0) * Number(item.quantity || 1);
            });
            cartPayload.value = JSON.stringify(items.map((item) => ({
                variant_id: Number(item.variant_id),
                product_id: Number(item.product_id || 0),
                color_id: Number(item.color_id || 0),
                quantity: Number(item.quantity),
            })));
            cartTotal.replaceChildren(document.createTextNode('الإجمالي: '), formatMoneyElement(total));
        } catch (error) {
            cartMessage.textContent = 'تعذر قراءة قائمة الطلبيات المحفوظة في هذا المتصفح.';
            cartMessage.classList.add('is-error');
            cartForm.hidden = true;
        }
    }

    if (cartForm) {
        cartForm.addEventListener('submit', (event) => {
            const items = window.YouyouOrderList.read();
            if (items.length === 0) {
                event.preventDefault();
                renderCart();
                return;
            }
            cartPayload.value = JSON.stringify(items.map((item) => ({
                variant_id: Number(item.variant_id),
                product_id: Number(item.product_id || 0),
                color_id: Number(item.color_id || 0),
                quantity: Number(item.quantity),
            })));
        });
    }
        window.addEventListener('youyou-cart-updated', renderCart);
        renderCart();
    });
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
