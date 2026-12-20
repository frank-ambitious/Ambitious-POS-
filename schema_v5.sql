USE pos;
ALTER TABLE sale_items ADD disc_pct DECIMAL(5,2) NOT NULL DEFAULT 0;
ALTER TABLE sales ADD points_redeemed INT NOT NULL DEFAULT 0;
CREATE TABLE employees(id INT AUTO_INCREMENT PRIMARY KEY, full_name VARCHAR(100) NOT NULL, position VARCHAR(80), phone VARCHAR(30), branch_id INT NULL, hire_date DATE NULL, salary DECIMAL(12,2) DEFAULT 0, active TINYINT DEFAULT 1, FOREIGN KEY(branch_id) REFERENCES branches(id));
INSERT IGNORE INTO settings VALUES('max_cashier_discount','10'),('points_value','0');
