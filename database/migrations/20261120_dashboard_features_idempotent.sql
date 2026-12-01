-- Safe to run repeatedly on the existing youyou_shop database.
USE youyou_shop;

CREATE TABLE IF NOT EXISTS manual_reports (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(200) NOT NULL,
    description TEXT NULL,
    report_date DATE NOT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_manual_reports_date (report_date),
    CONSTRAINT fk_manual_reports_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @stock_added_missing = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'inventory_balances' AND column_name = 'stock_added'
);
SET @sql = IF(@stock_added_missing = 0,
    'ALTER TABLE inventory_balances ADD COLUMN stock_added INT UNSIGNED NOT NULL DEFAULT 0 AFTER damaged_stock',
    'SET @schema_noop = 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

UPDATE inventory_balances SET stock_added = GREATEST(physical_stock, 0) WHERE @stock_added_missing = 1;

SET @column_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'manual_reports' AND column_name = 'report_type'
);
SET @sql = IF(@column_exists = 0,
    'ALTER TABLE manual_reports ADD COLUMN report_type ENUM(''manual'', ''monthly'') NOT NULL DEFAULT ''manual'' AFTER report_date',
    'SET @schema_noop = 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @column_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'manual_reports' AND column_name = 'report_month'
);
SET @sql = IF(@column_exists = 0,
    'ALTER TABLE manual_reports ADD COLUMN report_month DATE NULL AFTER report_type',
    'SET @schema_noop = 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @index_exists = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'manual_reports' AND index_name = 'uq_manual_reports_month'
);
SET @sql = IF(@index_exists = 0,
    'ALTER TABLE manual_reports ADD UNIQUE KEY uq_manual_reports_month (report_month)',
    'SET @schema_noop = 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS monthly_report_runs (
    report_month DATE NOT NULL,
    generated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (report_month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_notifications (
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

DROP TRIGGER IF EXISTS trg_inventory_out_of_stock_notification;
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
