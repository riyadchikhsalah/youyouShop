-- Apply once to an existing database; fresh installations use schema.sql instead.
USE youyou_shop;

ALTER TABLE orders
    MODIFY status ENUM('pending', 'confirmed', 'preparing', 'shipped', 'delivered', 'sold', 'rejected', 'cancelled', 'returned') NOT NULL DEFAULT 'pending';

ALTER TABLE order_status_history
    MODIFY previous_status ENUM('pending', 'confirmed', 'preparing', 'shipped', 'delivered', 'sold', 'rejected', 'cancelled', 'returned') NULL,
    MODIFY new_status ENUM('pending', 'confirmed', 'preparing', 'shipped', 'delivered', 'sold', 'rejected', 'cancelled', 'returned') NOT NULL;
