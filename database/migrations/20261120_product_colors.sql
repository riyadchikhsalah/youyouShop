CREATE TABLE IF NOT EXISTS product_colors (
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

SET @product_category_slug_exists = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'order_items'
      AND column_name = 'product_category_slug'
);
SET @product_category_slug_ddl = IF(
    @product_category_slug_exists = 0,
    'ALTER TABLE order_items ADD COLUMN product_category_slug VARCHAR(120) NULL AFTER product_name',
    'SELECT 1'
);
PREPARE product_category_slug_stmt FROM @product_category_slug_ddl;
EXECUTE product_category_slug_stmt;
DEALLOCATE PREPARE product_category_slug_stmt;

UPDATE order_items oi
JOIN product_variants pv ON pv.id = oi.variant_id
JOIN products p ON p.id = pv.product_id
JOIN categories c ON c.id = p.category_id
SET oi.product_category_slug = c.slug
WHERE oi.product_category_slug IS NULL;
