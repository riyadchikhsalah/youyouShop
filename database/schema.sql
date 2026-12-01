-- Youyou Shop
-- MySQL 8.3 schema for a complete men's fashion e-commerce and inventory platform.
-- Character set and storage settings are configured for Arabic + RTL storefront usage.

CREATE DATABASE IF NOT EXISTS youyou_shop CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE youyou_shop;

-- -----------------------------------------------------------------------------
-- USERS AND AUTHORIZATION
-- -----------------------------------------------------------------------------
CREATE TABLE users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(150) NOT NULL,
    username VARCHAR(80) NOT NULL,
    email VARCHAR(150) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('super_admin', 'admin', 'manager', 'employee', 'viewer') NOT NULL DEFAULT 'admin',
    status ENUM('active', 'inactive', 'suspended') NOT NULL DEFAULT 'active',
    last_login_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- PRODUCT CATALOG
-- -----------------------------------------------------------------------------
CREATE TABLE categories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    parent_id BIGINT UNSIGNED NULL,
    name_ar VARCHAR(100) NOT NULL,
    name_en VARCHAR(100) NOT NULL,
    slug VARCHAR(120) NOT NULL,
    status ENUM('active', 'hidden', 'archived') NOT NULL DEFAULT 'active',
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_categories_slug (slug),
    KEY idx_categories_parent_id (parent_id),
    CONSTRAINT fk_categories_parent FOREIGN KEY (parent_id) REFERENCES categories (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE products (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_id BIGINT UNSIGNED NULL,
    name_ar VARCHAR(255) NOT NULL,
    name_en VARCHAR(255) NOT NULL,
    slug VARCHAR(255) NOT NULL,
    short_description_ar TEXT NULL,
    short_description_en TEXT NULL,
    description_ar LONGTEXT NULL,
    description_en LONGTEXT NULL,
    fabric_info_ar TEXT NULL,
    fabric_info_en TEXT NULL,
    benefits_ar TEXT NULL,
    benefits_en TEXT NULL,
    regular_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    sale_price DECIMAL(12,2) NULL,
    is_featured TINYINT(1) NOT NULL DEFAULT 0,
    is_published TINYINT(1) NOT NULL DEFAULT 1,
    is_archived TINYINT(1) NOT NULL DEFAULT 0,
    seo_title VARCHAR(160) NULL,
    meta_description VARCHAR(255) NULL,
    created_by BIGINT UNSIGNED NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_products_slug (slug),
    KEY idx_products_category_id (category_id),
    KEY idx_products_created_at (created_at),
    CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_products_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_products_updated_by FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_images (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id BIGINT UNSIGNED NOT NULL,
    image_path VARCHAR(500) NOT NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    alt_text VARCHAR(255) NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_product_images_product_id (product_id),
    CONSTRAINT fk_product_images_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sizes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name_ar VARCHAR(50) NOT NULL,
    name_en VARCHAR(50) NOT NULL,
    code VARCHAR(20) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sizes_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE colors (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name_ar VARCHAR(50) NOT NULL,
    name_en VARCHAR(50) NOT NULL,
    hex_code CHAR(7) NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_colors_hex_code (hex_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_colors (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id BIGINT UNSIGNED NOT NULL,
    name_ar VARCHAR(50) NOT NULL,
    hex_code CHAR(7) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_product_colors_product_hex (product_id, hex_code),
    CONSTRAINT fk_product_colors_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_variants (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id BIGINT UNSIGNED NOT NULL,
    size_id BIGINT UNSIGNED NULL,
    color_id BIGINT UNSIGNED NULL,
    sku VARCHAR(100) NOT NULL,
    barcode VARCHAR(100) NULL,
    min_stock_level INT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('active', 'inactive', 'archived') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_product_variants_sku (sku),
    UNIQUE KEY uq_product_variants_product_size_color (product_id, size_id, color_id),
    KEY idx_product_variants_product_id (product_id),
    KEY idx_product_variants_size_id (size_id),
    KEY idx_product_variants_color_id (color_id),
    CONSTRAINT fk_product_variants_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_product_variants_size FOREIGN KEY (size_id) REFERENCES sizes (id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_product_variants_color FOREIGN KEY (color_id) REFERENCES colors (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- INVENTORY MANAGEMENT
-- -----------------------------------------------------------------------------
CREATE TABLE inventory_balances (
    variant_id BIGINT UNSIGNED NOT NULL,
    physical_stock INT NOT NULL DEFAULT 0,
    reserved_stock INT NOT NULL DEFAULT 0,
    damaged_stock INT NOT NULL DEFAULT 0,
    stock_added INT UNSIGNED NOT NULL DEFAULT 0,
    stock_adjustment INT NOT NULL DEFAULT 0,
    available_stock INT GENERATED ALWAYS AS (physical_stock - reserved_stock - damaged_stock) STORED,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (variant_id),
    CONSTRAINT fk_inventory_balances_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inventory_movements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    variant_id BIGINT UNSIGNED NULL,
    movement_type ENUM(
        'purchase_receipt',
        'purchase_return',
        'reservation',
        'reservation_release',
        'shipment',
        'customer_return_resalable',
        'customer_return_damaged',
        'stock_adjustment',
        'damaged_stock',
        'lost_stock',
        'manual_reduction',
        'initial_stock'
    ) NOT NULL,
    quantity_in INT UNSIGNED NOT NULL DEFAULT 0,
    quantity_out INT UNSIGNED NOT NULL DEFAULT 0,
    physical_stock_before INT NOT NULL DEFAULT 0,
    physical_stock_after INT NOT NULL DEFAULT 0,
    reserved_stock_before INT NOT NULL DEFAULT 0,
    reserved_stock_after INT NOT NULL DEFAULT 0,
    damaged_stock_before INT NOT NULL DEFAULT 0,
    damaged_stock_after INT NOT NULL DEFAULT 0,
    reason VARCHAR(255) NULL,
    reference_type ENUM('purchase', 'purchase_receipt', 'order', 'return', 'adjustment', 'manual', 'supplier_return', 'inventory') NULL,
    reference_id BIGINT UNSIGNED NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_inventory_movements_variant (variant_id, created_at),
    KEY idx_inventory_movements_reference (reference_type, reference_id),
    KEY idx_inventory_movements_created_by (created_by),
    CONSTRAINT fk_inventory_movements_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_inventory_movements_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inventory_cost_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    variant_id BIGINT UNSIGNED NULL,
    source_type ENUM('purchase', 'purchase_receipt', 'stock_adjustment', 'return') NOT NULL,
    source_id BIGINT UNSIGNED NULL,
    quantity_received INT UNSIGNED NOT NULL DEFAULT 0,
    unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_cost DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    weighted_average_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_inventory_cost_history_variant (variant_id, created_at),
    CONSTRAINT fk_inventory_cost_history_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- SUPPLIERS AND PURCHASES
-- -----------------------------------------------------------------------------
CREATE TABLE suppliers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(200) NOT NULL,
    contact_name VARCHAR(150) NULL,
    phone VARCHAR(30) NULL,
    email VARCHAR(150) NULL,
    address TEXT NULL,
    city VARCHAR(120) NULL,
    country VARCHAR(120) NOT NULL DEFAULT 'Algeria',
    tax_number VARCHAR(100) NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_suppliers_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchases (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    supplier_id BIGINT UNSIGNED NULL,
    purchase_reference VARCHAR(80) NOT NULL,
    invoice_number VARCHAR(80) NULL,
    purchase_date DATETIME NOT NULL,
    expected_delivery_date DATETIME NULL,
    status ENUM('draft', 'ordered', 'partially_received', 'received', 'cancelled') NOT NULL DEFAULT 'draft',
    notes TEXT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_purchases_reference (purchase_reference),
    KEY idx_purchases_supplier (supplier_id),
    KEY idx_purchases_date (purchase_date),
    CONSTRAINT fk_purchases_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_purchases_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchase_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    purchase_id BIGINT UNSIGNED NOT NULL,
    variant_id BIGINT UNSIGNED NULL,
    quantity_ordered INT UNSIGNED NOT NULL DEFAULT 0,
    quantity_received INT UNSIGNED NOT NULL DEFAULT 0,
    unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_cost DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    notes TEXT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_purchase_items_unique (purchase_id, variant_id),
    KEY idx_purchase_items_purchase (purchase_id),
    KEY idx_purchase_items_variant (variant_id),
    CONSTRAINT fk_purchase_items_purchase FOREIGN KEY (purchase_id) REFERENCES purchases (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_purchase_items_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchase_receipts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    purchase_id BIGINT UNSIGNED NOT NULL,
    receipt_reference VARCHAR(80) NOT NULL,
    received_at DATETIME NOT NULL,
    status ENUM('pending', 'confirmed', 'cancelled') NOT NULL DEFAULT 'pending',
    notes TEXT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_purchase_receipts_reference (receipt_reference),
    KEY idx_purchase_receipts_purchase (purchase_id),
    CONSTRAINT fk_purchase_receipts_purchase FOREIGN KEY (purchase_id) REFERENCES purchases (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_purchase_receipts_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchase_receipt_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    receipt_id BIGINT UNSIGNED NOT NULL,
    purchase_item_id BIGINT UNSIGNED NOT NULL,
    variant_id BIGINT UNSIGNED NULL,
    quantity_received INT UNSIGNED NOT NULL DEFAULT 0,
    unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_cost DECIMAL(18,2) NOT NULL DEFAULT 0.00,
    inventory_movement_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_purchase_receipt_items_receipt (receipt_id),
    KEY idx_purchase_receipt_items_variant (variant_id),
    CONSTRAINT fk_purchase_receipt_items_receipt FOREIGN KEY (receipt_id) REFERENCES purchase_receipts (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_purchase_receipt_items_purchase_item FOREIGN KEY (purchase_item_id) REFERENCES purchase_items (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_purchase_receipt_items_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_purchase_receipt_items_movement FOREIGN KEY (inventory_movement_id) REFERENCES inventory_movements (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- CUSTOMERS AND ORDERS
-- -----------------------------------------------------------------------------
CREATE TABLE customers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name VARCHAR(150) NOT NULL,
    phone VARCHAR(30) NOT NULL,
    email VARCHAR(150) NULL,
    status ENUM('active', 'inactive', 'blocked') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_customers_phone (phone),
    KEY idx_customers_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customer_addresses (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id BIGINT UNSIGNED NOT NULL,
    wilaya VARCHAR(100) NOT NULL,
    commune VARCHAR(100) NOT NULL,
    street_address TEXT NOT NULL,
    postal_code VARCHAR(20) NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_customer_addresses_customer (customer_id),
    CONSTRAINT fk_customer_addresses_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE orders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_reference VARCHAR(80) NOT NULL,
    customer_id BIGINT UNSIGNED NULL,
    customer_name VARCHAR(150) NOT NULL,
    customer_phone VARCHAR(30) NOT NULL,
    wilaya VARCHAR(100) NOT NULL,
    commune VARCHAR(100) NOT NULL,
    delivery_address TEXT NOT NULL,
    payment_method ENUM('cod', 'bank_transfer', 'card') NOT NULL DEFAULT 'cod',
    shipping_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    subtotal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    status ENUM('pending', 'confirmed', 'preparing', 'shipped', 'delivered', 'sold', 'rejected', 'cancelled', 'returned') NOT NULL DEFAULT 'pending',
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_orders_reference (order_reference),
    KEY idx_orders_customer (customer_id),
    KEY idx_orders_status_created_at (status, created_at),
    CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    variant_id BIGINT UNSIGNED NULL,
    product_name VARCHAR(255) NOT NULL,
    product_category_slug VARCHAR(120) NULL,
    size_name VARCHAR(50) NULL,
    color_name VARCHAR(50) NULL,
    sku VARCHAR(100) NOT NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    subtotal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    reserved_quantity INT UNSIGNED NOT NULL DEFAULT 0,
    shipped_quantity INT UNSIGNED NOT NULL DEFAULT 0,
    delivered_quantity INT UNSIGNED NOT NULL DEFAULT 0,
    returned_quantity INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_order_items_order (order_id),
    KEY idx_order_items_variant (variant_id),
    CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_order_items_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_status_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    previous_status ENUM('pending', 'confirmed', 'preparing', 'shipped', 'delivered', 'sold', 'rejected', 'cancelled', 'returned') NULL,
    new_status ENUM('pending', 'confirmed', 'preparing', 'shipped', 'delivered', 'sold', 'rejected', 'cancelled', 'returned') NOT NULL,
    notes TEXT NULL,
    changed_by BIGINT UNSIGNED NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_order_status_history_order (order_id, changed_at),
    CONSTRAINT fk_order_status_history_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_order_status_history_user FOREIGN KEY (changed_by) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_reservations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    variant_id BIGINT UNSIGNED NULL,
    quantity_reserved INT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('active', 'released', 'consumed', 'cancelled') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    released_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    KEY idx_order_reservations_order (order_id),
    KEY idx_order_reservations_variant (variant_id),
    CONSTRAINT fk_order_reservations_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_order_reservations_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- RETURNS
-- -----------------------------------------------------------------------------
CREATE TABLE returns (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    return_reference VARCHAR(80) NOT NULL,
    return_date DATETIME NOT NULL,
    reason VARCHAR(255) NOT NULL,
    status ENUM('pending', 'approved', 'rejected', 'completed') NOT NULL DEFAULT 'pending',
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_returns_reference (return_reference),
    KEY idx_returns_order (order_id),
    CONSTRAINT fk_returns_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_returns_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE return_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    return_id BIGINT UNSIGNED NOT NULL,
    order_item_id BIGINT UNSIGNED NOT NULL,
    variant_id BIGINT UNSIGNED NULL,
    quantity INT UNSIGNED NOT NULL DEFAULT 0,
    condition_type ENUM('resalable', 'damaged', 'needs_inspection') NOT NULL,
    approved_for_resale_qty INT UNSIGNED NOT NULL DEFAULT 0,
    damaged_qty INT UNSIGNED NOT NULL DEFAULT 0,
    notes TEXT NULL,
    PRIMARY KEY (id),
    KEY idx_return_items_return (return_id),
    KEY idx_return_items_order_item (order_item_id),
    KEY idx_return_items_variant (variant_id),
    CONSTRAINT fk_return_items_return FOREIGN KEY (return_id) REFERENCES returns (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_return_items_order_item FOREIGN KEY (order_item_id) REFERENCES order_items (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_return_items_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE manual_reports (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(200) NOT NULL,
    description TEXT NULL,
    report_date DATE NOT NULL,
    report_type ENUM('manual', 'monthly') NOT NULL DEFAULT 'manual',
    report_month DATE NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_manual_reports_date (report_date),
    UNIQUE KEY uq_manual_reports_month (report_month),
    CONSTRAINT fk_manual_reports_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE monthly_report_runs (
    report_month DATE NOT NULL,
    generated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (report_month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stock_notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id BIGINT UNSIGNED NULL,
    variant_id BIGINT UNSIGNED NULL,
    product_name VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    KEY idx_stock_notifications_unread (read_at, created_at),
    CONSTRAINT fk_stock_notifications_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_stock_notifications_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_quantity_adjustments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id BIGINT UNSIGNED NULL,
    product_name VARCHAR(255) NOT NULL,
    old_quantity INT UNSIGNED NOT NULL,
    new_quantity INT UNSIGNED NOT NULL,
    quantity_change INT NOT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_product_quantity_adjustments_product_date (product_id, created_at),
    CONSTRAINT fk_product_quantity_adjustments_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_product_quantity_adjustments_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER trg_inventory_out_of_stock_notification
AFTER UPDATE ON inventory_balances
FOR EACH ROW
INSERT INTO stock_notifications (product_id, variant_id, product_name)
SELECT p.id, NEW.variant_id, p.name_ar
FROM products p
JOIN product_variants changed_variant ON changed_variant.product_id = p.id
WHERE changed_variant.id = NEW.variant_id
  AND COALESCE((
      SELECT SUM(other_balance.available_stock)
      FROM product_variants other_variant
      JOIN inventory_balances other_balance ON other_balance.variant_id = other_variant.id
      WHERE other_variant.product_id = p.id AND other_variant.id <> NEW.variant_id
  ), 0) + OLD.available_stock > 0
  AND COALESCE((
      SELECT SUM(other_balance.available_stock)
      FROM product_variants other_variant
      JOIN inventory_balances other_balance ON other_balance.variant_id = other_variant.id
      WHERE other_variant.product_id = p.id AND other_variant.id <> NEW.variant_id
  ), 0) + NEW.available_stock <= 0;

-- -----------------------------------------------------------------------------
-- INDEXES AND BUSINESS RULES
-- -----------------------------------------------------------------------------
-- The system uses inventory_balances + immutable inventory_movements as the source
-- of truth for all stock, reservation, and reporting calculations.
-- This preserves a complete historical record while allowing quick reads and alerts.

-- Examples of business rules supported by this design:
-- 1. physical stock changes are only recorded via inventory_movements
-- 2. order reservations increase reserved_stock, do not reduce physical_stock
-- 3. shipment reduces physical_stock and releases reservation
-- 4. cancelled orders before shipping release reservation without physical increase
-- 5. returns can restore sellable stock only when approved as resalable
-- 6. all financial calculations can be tied back to purchase costs and historic data

-- ----------------------------------------------------------------------------
-- OPTIONAL INITIAL DATA SEED (UNCOMMENT ONLY IN A LOCAL DEVELOPMENT ENVIRONMENT)
-- ----------------------------------------------------------------------------
-- INSERT INTO users (full_name, username, email, password_hash, role)
-- VALUES ('Administrator', 'admin', 'admin@yoyoushop.com', '$2y$10$...', 'super_admin');

INSERT INTO sizes (name_ar, name_en, code, sort_order) VALUES
    ('S', 'S', 'S', 10),
    ('M', 'M', 'M', 20),
    ('L', 'L', 'L', 30),
    ('XL', 'XL', 'XL', 40),
    ('XXL', 'XXL', 'XXL', 50),
    ('XXXL', 'XXXL', 'XXXL', 60)
ON DUPLICATE KEY UPDATE
    name_ar = VALUES(name_ar),
    name_en = VALUES(name_en),
    sort_order = VALUES(sort_order);

INSERT INTO sizes (name_ar, name_en, code, sort_order) VALUES
    ('35', '35', '35', 70),
    ('36', '36', '36', 80),
    ('37', '37', '37', 90),
    ('38', '38', '38', 100),
    ('39', '39', '39', 110),
    ('40', '40', '40', 120),
    ('41', '41', '41', 130),
    ('42', '42', '42', 140),
    ('43', '43', '43', 150)
ON DUPLICATE KEY UPDATE
    name_ar = VALUES(name_ar),
    name_en = VALUES(name_en),
    sort_order = VALUES(sort_order);

-- End of schema.
