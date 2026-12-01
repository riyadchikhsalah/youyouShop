-- Apply once to an existing database; fresh installations use schema.sql instead.
USE youyou_shop;

ALTER TABLE manual_reports
    ADD COLUMN report_type ENUM('manual', 'monthly') NOT NULL DEFAULT 'manual' AFTER report_date,
    ADD COLUMN report_month DATE NULL AFTER report_type,
    ADD UNIQUE KEY uq_manual_reports_month (report_month);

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

CREATE TRIGGER trg_inventory_out_of_stock_notification
AFTER UPDATE ON inventory_balances
FOR EACH ROW
INSERT INTO stock_notifications (product_id, variant_id, product_name)
SELECT pv.product_id, NEW.variant_id, p.name_ar
FROM product_variants pv
JOIN products p ON p.id = pv.product_id
WHERE pv.id = NEW.variant_id AND OLD.available_stock > 0 AND NEW.available_stock <= 0;
