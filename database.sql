-- ALABIBAS: function, procedure and trigger (run in MySQL Workbench)
USE railway;

DROP FUNCTION IF EXISTS order_items_total;
DROP PROCEDURE IF EXISTS get_customer_orders;
DROP TRIGGER IF EXISTS trg_stock_log;

CREATE TABLE IF NOT EXISTS stock_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  old_qty INT NOT NULL,
  new_qty INT NOT NULL,
  changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

DELIMITER //

CREATE FUNCTION order_items_total(p_order_id VARCHAR(32))
RETURNS DECIMAL(10,2)
READS SQL DATA
BEGIN
  RETURN (SELECT COALESCE(SUM(qty * price), 0)
          FROM order_items WHERE order_id = p_order_id);
END //

CREATE PROCEDURE get_customer_orders(IN p_customer_id VARCHAR(64))
BEGIN
  SELECT id, status, total, order_items_total(id) AS items_total, created_at
  FROM orders
  WHERE customer_id = p_customer_id
  ORDER BY created_at DESC;
END //

CREATE TRIGGER trg_stock_log
AFTER UPDATE ON products
FOR EACH ROW
BEGIN
  IF OLD.quantity <> NEW.quantity THEN
    INSERT INTO stock_log (product_id, old_qty, new_qty)
    VALUES (NEW.id, OLD.quantity, NEW.quantity);
  END IF;
END //

DELIMITER ;
