USE pos;
ALTER TABLE payments ADD reference VARCHAR(60) NULL;
CREATE TABLE customer_payments(id BIGINT AUTO_INCREMENT PRIMARY KEY, customer_id INT NOT NULL, amount DECIMAL(12,2) NOT NULL, method ENUM('cash','momo','bank','card','other') NOT NULL, user_id INT NOT NULL, created_at DATETIME NOT NULL, FOREIGN KEY(customer_id) REFERENCES customers(id));
CREATE TABLE role_denied(role_id INT NOT NULL, module VARCHAR(30) NOT NULL, PRIMARY KEY(role_id,module), FOREIGN KEY(role_id) REFERENCES roles(id));
INSERT IGNORE INTO settings VALUES('business_address',''),('business_phone',''),('receipt_width','80'),('loyalty_per_ghs','0.1'),('payment_methods','cash,momo,card,bank'),('open_drawer','0');
