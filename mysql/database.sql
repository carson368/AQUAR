
CREATE DATABASE IF NOT EXISTS aquafresh_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE aquafresh_db;

-- ---------- Accounts ----------
CREATE TABLE IF NOT EXISTS users (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    fullname   VARCHAR(100) NOT NULL,
    email      VARCHAR(150) NOT NULL UNIQUE,
    number     VARCHAR(20)  NOT NULL,
    password   VARCHAR(255) NOT NULL,
    role       ENUM('customer','admin','delivery') NOT NULL DEFAULT 'customer',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS auth_tokens (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (token_hash),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ---------- Catalogue ----------
CREATE TABLE IF NOT EXISTS products (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,             -- e.g. Refill Water
    size_label  VARCHAR(20)  NOT NULL,             -- e.g. 20 L
    description VARCHAR(255) NULL,
    tag         VARCHAR(40)  NULL,                 -- e.g. EVERYDAY, EASY TO CARRY
    price       DECIMAL(10,2) NOT NULL,            -- KSh per unit
    is_active   TINYINT(1) NOT NULL DEFAULT 1,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ---------- Orders ----------
CREATE TABLE IF NOT EXISTS orders (
    id                 INT AUTO_INCREMENT PRIMARY KEY,
    order_number       VARCHAR(20) NULL UNIQUE,            -- AQ-1001, AQ-1002, ...
    user_id            INT NOT NULL,                       -- the customer
    delivery_address   VARCHAR(255) NOT NULL,
    contact_number     VARCHAR(20)  NOT NULL,
    payment_method     ENUM('mpesa','cash') NOT NULL,
    payment_status     ENUM('unpaid','paid','failed') NOT NULL DEFAULT 'unpaid',
    status             ENUM('Pending','Confirmed','Preparing','Out for Delivery','Delivered','Cancelled') NOT NULL DEFAULT 'Pending',
    total              DECIMAL(10,2) NOT NULL DEFAULT 0,
    delivery_user_id   INT NULL,                           -- assigned delivery person
    notes              VARCHAR(255) NULL,
    created_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX (user_id),
    INDEX (status),
    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (delivery_user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS order_items (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    order_id    INT NOT NULL,
    product_id  INT NOT NULL,
    quantity    INT NOT NULL CHECK (quantity > 0),
    unit_price  DECIMAL(10,2) NOT NULL,                    -- price at time of order
    FOREIGN KEY (order_id)   REFERENCES orders(id)   ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id)
);

-- Powers the "Follow your order" / tracking page
CREATE TABLE IF NOT EXISTS order_status_history (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    order_id   INT NOT NULL,
    status     ENUM('Pending','Confirmed','Preparing','Out for Delivery','Delivered','Cancelled') NOT NULL,
    changed_by INT NULL,                                   -- admin/delivery user who changed it
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id)   REFERENCES orders(id) ON DELETE CASCADE,
    FOREIGN KEY (changed_by) REFERENCES users(id)  ON DELETE SET NULL
);

-- ---------- Payments (M-Pesa / cash) ----------
CREATE TABLE IF NOT EXISTS payments (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    order_id            INT NOT NULL,
    method              ENUM('mpesa','cash') NOT NULL,
    amount              DECIMAL(10,2) NOT NULL,
    mpesa_phone         VARCHAR(20) NULL,
    mpesa_receipt       VARCHAR(30) NULL,                   -- receipt code from M-Pesa callback
    checkout_request_id VARCHAR(100) NULL,
    merchant_request_id VARCHAR(100) NULL,
    status              ENUM('pending','success','failed') NOT NULL DEFAULT 'pending',
    created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
);

-- ---------- Starting products (from your homepage) ----------
INSERT INTO products (name, size_label, description, tag, price)
SELECT * FROM (
    SELECT 'Refill Water' AS name, '20 L' AS size_label, 'Drinking water' AS description, 'EVERYDAY' AS tag, 100.00 AS price
    UNION ALL SELECT 'Refill Water', '10 L', 'Drinking water', 'EASY TO CARRY', 60.00
    UNION ALL SELECT 'Bottled Water', '5 L', 'Drinking water', 'ON THE GO', 180.00
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM products);
