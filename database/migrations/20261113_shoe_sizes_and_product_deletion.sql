-- Apply once to an existing database; fresh installations use schema.sql instead.
USE youyou_shop;

ALTER TABLE products
    DROP INDEX idx_products_published_featured;

ALTER TABLE inventory_movements
    DROP FOREIGN KEY fk_inventory_movements_variant;
ALTER TABLE inventory_movements
    MODIFY variant_id BIGINT UNSIGNED NULL;
ALTER TABLE inventory_movements
    ADD CONSTRAINT fk_inventory_movements_variant
        FOREIGN KEY (variant_id) REFERENCES product_variants (id)
        ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE inventory_cost_history
    DROP FOREIGN KEY fk_inventory_cost_history_variant;
ALTER TABLE inventory_cost_history
    MODIFY variant_id BIGINT UNSIGNED NULL;
ALTER TABLE inventory_cost_history
    ADD CONSTRAINT fk_inventory_cost_history_variant
        FOREIGN KEY (variant_id) REFERENCES product_variants (id)
        ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE order_items
    DROP FOREIGN KEY fk_order_items_variant;
ALTER TABLE order_items
    MODIFY variant_id BIGINT UNSIGNED NULL;
ALTER TABLE order_items
    ADD CONSTRAINT fk_order_items_variant
        FOREIGN KEY (variant_id) REFERENCES product_variants (id)
        ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE purchase_items
    DROP FOREIGN KEY fk_purchase_items_variant;
ALTER TABLE purchase_items
    MODIFY variant_id BIGINT UNSIGNED NULL;
ALTER TABLE purchase_items
    ADD CONSTRAINT fk_purchase_items_variant
        FOREIGN KEY (variant_id) REFERENCES product_variants (id)
        ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE purchase_receipt_items
    DROP FOREIGN KEY fk_purchase_receipt_items_variant;
ALTER TABLE purchase_receipt_items
    MODIFY variant_id BIGINT UNSIGNED NULL;
ALTER TABLE purchase_receipt_items
    ADD CONSTRAINT fk_purchase_receipt_items_variant
        FOREIGN KEY (variant_id) REFERENCES product_variants (id)
        ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE order_reservations
    DROP FOREIGN KEY fk_order_reservations_variant;
ALTER TABLE order_reservations
    MODIFY variant_id BIGINT UNSIGNED NULL;
ALTER TABLE order_reservations
    ADD CONSTRAINT fk_order_reservations_variant
        FOREIGN KEY (variant_id) REFERENCES product_variants (id)
        ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE return_items
    DROP FOREIGN KEY fk_return_items_variant;
ALTER TABLE return_items
    MODIFY variant_id BIGINT UNSIGNED NULL;
ALTER TABLE return_items
    ADD CONSTRAINT fk_return_items_variant
        FOREIGN KEY (variant_id) REFERENCES product_variants (id)
        ON DELETE SET NULL ON UPDATE CASCADE;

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
