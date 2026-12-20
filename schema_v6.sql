USE pos;
CREATE TABLE hubtel_payments(id BIGINT AUTO_INCREMENT PRIMARY KEY, client_reference VARCHAR(36) UNIQUE NOT NULL, branch_id INT NOT NULL, user_id INT NOT NULL, amount DECIMAL(12,2) NOT NULL, phone VARCHAR(15) NOT NULL, channel VARCHAR(20) NOT NULL, status ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending', message VARCHAR(120) NULL, sale_id BIGINT NULL, created_at DATETIME NOT NULL, last_checked DATETIME NULL, FOREIGN KEY(branch_id) REFERENCES branches(id), FOREIGN KEY(sale_id) REFERENCES sales(id));
INSERT IGNORE INTO settings VALUES('hubtel_enabled','0');
