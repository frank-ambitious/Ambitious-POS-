CREATE DATABASE IF NOT EXISTS pos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE pos;
CREATE TABLE branches(id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(10) UNIQUE NOT NULL, name VARCHAR(100) NOT NULL, address VARCHAR(255), phone VARCHAR(30), active TINYINT DEFAULT 1);
CREATE TABLE terminals(id INT AUTO_INCREMENT PRIMARY KEY, branch_id INT NOT NULL, code VARCHAR(20) UNIQUE NOT NULL, FOREIGN KEY(branch_id) REFERENCES branches(id));
CREATE TABLE roles(id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(40) UNIQUE NOT NULL);
CREATE TABLE users(id INT AUTO_INCREMENT PRIMARY KEY, username VARCHAR(50) UNIQUE NOT NULL, password_hash VARCHAR(255) NOT NULL, full_name VARCHAR(100), role_id INT NOT NULL, branch_id INT NULL, active TINYINT DEFAULT 1, FOREIGN KEY(role_id) REFERENCES roles(id), FOREIGN KEY(branch_id) REFERENCES branches(id));
CREATE TABLE categories(id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(80) UNIQUE NOT NULL);
CREATE TABLE products(id INT AUTO_INCREMENT PRIMARY KEY, sku VARCHAR(40) UNIQUE NOT NULL, barcode VARCHAR(40) UNIQUE, name VARCHAR(150) NOT NULL, category_id INT, cost DECIMAL(12,2) DEFAULT 0, price DECIMAL(12,2) NOT NULL, tax_rate DECIMAL(5,2) DEFAULT 0, min_stock INT DEFAULT 0, expiry_date DATE NULL, active TINYINT DEFAULT 1, FOREIGN KEY(category_id) REFERENCES categories(id));
CREATE TABLE inventory(branch_id INT, product_id INT, qty INT NOT NULL DEFAULT 0, PRIMARY KEY(branch_id,product_id), FOREIGN KEY(branch_id) REFERENCES branches(id), FOREIGN KEY(product_id) REFERENCES products(id));
CREATE TABLE stock_movements(id BIGINT AUTO_INCREMENT PRIMARY KEY, branch_id INT, product_id INT, change_qty INT, reason ENUM('sale','purchase','adjustment','transfer_in','transfer_out','return'), ref VARCHAR(60), user_id INT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE customers(id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, phone VARCHAR(30) UNIQUE, address VARCHAR(255), loyalty_points INT DEFAULT 0, balance_owed DECIMAL(12,2) DEFAULT 0);
CREATE TABLE suppliers(id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, phone VARCHAR(30), address VARCHAR(255));
CREATE TABLE sales(id BIGINT AUTO_INCREMENT PRIMARY KEY, uuid CHAR(36) UNIQUE NOT NULL, receipt_no VARCHAR(40) UNIQUE, branch_id INT NOT NULL, terminal_id INT, user_id INT NOT NULL, customer_id INT NULL, subtotal DECIMAL(12,2), discount DECIMAL(12,2) DEFAULT 0, tax DECIMAL(12,2), total DECIMAL(12,2), sold_at DATETIME NOT NULL, synced_at DATETIME DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(branch_id) REFERENCES branches(id), FOREIGN KEY(user_id) REFERENCES users(id));
CREATE TABLE sale_items(id BIGINT AUTO_INCREMENT PRIMARY KEY, sale_id BIGINT NOT NULL, product_id INT NOT NULL, qty INT NOT NULL, unit_price DECIMAL(12,2), tax_rate DECIMAL(5,2), FOREIGN KEY(sale_id) REFERENCES sales(id) ON DELETE CASCADE, FOREIGN KEY(product_id) REFERENCES products(id));
CREATE TABLE payments(id BIGINT AUTO_INCREMENT PRIMARY KEY, sale_id BIGINT NOT NULL, method ENUM('cash','momo','bank','card','other') NOT NULL, amount DECIMAL(12,2) NOT NULL, FOREIGN KEY(sale_id) REFERENCES sales(id) ON DELETE CASCADE);
CREATE TABLE audit_logs(id BIGINT AUTO_INCREMENT PRIMARY KEY, user_id INT, action VARCHAR(60), detail VARCHAR(255), ip VARCHAR(45), created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE sync_logs(id BIGINT AUTO_INCREMENT PRIMARY KEY, branch_id INT, received INT, accepted INT, duplicates INT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE settings(k VARCHAR(40) PRIMARY KEY, v VARCHAR(255));
INSERT INTO roles(name) VALUES('Super Administrator'),('Branch Manager'),('Cashier'),('Inventory Manager'),('Accountant'),('Sales Supervisor');
INSERT INTO branches(code,name,address) VALUES('MAIN','Main Branch','Bolgatanga');
INSERT INTO terminals(branch_id,code) VALUES(1,'T1');
INSERT INTO settings VALUES('currency','GHS'),('business_name','My Business'),('receipt_footer','Thank you for shopping with us');
INSERT INTO categories(name) VALUES('General'),('Stationery'),('Groceries');
INSERT INTO products(sku,barcode,name,category_id,cost,price,tax_rate,min_stock) VALUES
('P001','6001','Exercise Book 60pg',2,2.50,4.00,0,20),('P002','6002','Blue Pen (box of 10)',2,8.00,12.00,0,10),
('P003','6003','Bottled Water 1.5L',3,3.00,5.00,0,30),('P004','6004','Rice 5kg',3,60.00,75.00,0,10),('P005','6005','A4 Paper Ream',2,35.00,48.00,15,10);
INSERT INTO inventory SELECT 1,id,100 FROM products;
