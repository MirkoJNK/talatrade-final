-- Apply once to existing talatrade_final database after backup.
ALTER TABLE orders ADD COLUMN IF NOT EXISTS inventory_committed TINYINT(1) NOT NULL DEFAULT 0;
-- Preserve historical lines and orders when an administrator removes catalog items.
ALTER TABLE orderlines DROP FOREIGN KEY orderlines_ibfk_2, ADD CONSTRAINT fk_orderlines_product FOREIGN KEY (productID) REFERENCES products(productID) ON DELETE RESTRICT ON UPDATE CASCADE;
ALTER TABLE orders DROP FOREIGN KEY orders_ibfk_2, ADD CONSTRAINT fk_orders_discount FOREIGN KEY (discountID) REFERENCES discounts(discountID) ON DELETE RESTRICT ON UPDATE CASCADE;
