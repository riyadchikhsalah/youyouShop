-- Apply once to an existing database; fresh installations use schema.sql instead.
USE youyou_shop;

ALTER TABLE inventory_balances
    ADD COLUMN stock_added INT UNSIGNED NOT NULL DEFAULT 0 AFTER damaged_stock;

UPDATE inventory_balances
SET stock_added = GREATEST(physical_stock, 0);

CREATE TABLE manual_reports (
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
