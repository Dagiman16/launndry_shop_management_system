-- ============================================================
-- CLEAN LAUNDRY MANAGEMENT SYSTEM
-- Full Database Setup — Single File
-- ============================================================
-- Business  : CLEAN LAUNDRY
-- Location  : Addis Ababa, Ethiopia
-- Currency  : ETB (Ethiopian Birr)
-- Version   : 2026 Final Build
--
-- HOW TO IMPORT:
--   phpMyAdmin : Import this file (creates the database automatically)
--   CLI        : mysql -u root < clean_laundry_full.sql
--   Browser    : Use phpMyAdmin → Import tab
--
-- WHAT THIS FILE DOES (in order):
--   1.  Drops and recreates the laundry_db database (fresh install)
--   2.  Creates all 11 tables with correct columns and constraints
--   3.  Seeds demo users, services, customers, orders, payments, logs
--   4.  Applies all Ethiopian localization (names, phone numbers, addresses)
--   5.  Sets payment methods to Cash / Telebirr / CBE Birr
--   6.  Creates roles, permissions, role_permissions tables
--   7.  Seeds 4 default roles and 14 permissions with correct assignments
--   8.  Adds txn_ref (transaction reference) to payments with UNIQUE index
--   9.  Seeds 4 demo accounts (admin / manager / cashier / staff)
--
-- DEMO LOGIN CREDENTIALS (after import):
--   admin    / admin123
--   manager  / manager123    (stored as 'staff' role)
--   cashier  / cashier123    (stored as 'staff' role)
--   staff    / staff123
--
-- ⚠  WARNING: This file drops laundry_db if it already exists.
--    All existing data will be lost. Back up first if needed.
-- ============================================================


-- ============================================================
-- SECTION 1 — DATABASE
-- ============================================================

DROP DATABASE IF EXISTS laundry_db;
CREATE DATABASE laundry_db CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE laundry_db;


-- ============================================================
-- SECTION 2 — CORE TABLES
-- ============================================================

-- ----------------------------------------------------------------
-- Table: users
-- System users who can log in (admin and staff)
-- ----------------------------------------------------------------
CREATE TABLE users (
  id            INT           AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(40)   NOT NULL UNIQUE,
  password_hash VARCHAR(255)  NOT NULL,
  full_name     VARCHAR(100)  NOT NULL,
  role          VARCHAR(40)   NOT NULL DEFAULT 'staff',
  email         VARCHAR(120)  NULL,
  phone         VARCHAR(30)   NULL,
  profile_image VARCHAR(255)  NULL,
  is_active     TINYINT(1)    NOT NULL DEFAULT 1,
  created_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- ----------------------------------------------------------------
-- Table: customers
-- People who bring laundry to the shop
-- phone is UNIQUE — no duplicate customers
-- ----------------------------------------------------------------
CREATE TABLE customers (
  id         INT          AUTO_INCREMENT PRIMARY KEY,
  full_name  VARCHAR(100) NOT NULL,
  phone      VARCHAR(20)  NOT NULL,
  address    VARCHAR(200) NULL,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_phone (phone)
);

-- ----------------------------------------------------------------
-- Table: services
-- Laundry service types with pricing and minimum quantities
-- ----------------------------------------------------------------
CREATE TABLE services (
  id        INT            AUTO_INCREMENT PRIMARY KEY,
  name      VARCHAR(80)    NOT NULL,
  unit      ENUM('kg','piece','load') NOT NULL,
  price     DECIMAL(10,2)  NOT NULL,
  min_qty   DECIMAL(6,2)   NOT NULL DEFAULT 1,
  is_active TINYINT(1)     NOT NULL DEFAULT 1
);

-- ----------------------------------------------------------------
-- Table: orders
-- One row per customer drop-off visit
-- status tracks the processing stage of the order
-- ----------------------------------------------------------------
CREATE TABLE orders (
  id          INT            AUTO_INCREMENT PRIMARY KEY,
  customer_id INT            NOT NULL,
  received_at DATETIME       NOT NULL,
  due_at      DATETIME       NOT NULL,
  express     TINYINT(1)     NOT NULL DEFAULT 0,
  status      ENUM(
    'received','washing','drying','folding',
    'ready','claimed','cancelled'
  )                          NOT NULL DEFAULT 'received',
  subtotal    DECIMAL(10,2)  NOT NULL DEFAULT 0,
  express_fee DECIMAL(10,2)  NOT NULL DEFAULT 0,
  discount    DECIMAL(10,2)  NOT NULL DEFAULT 0,
  total       DECIMAL(10,2)  NOT NULL DEFAULT 0,
  notes       VARCHAR(255)   NULL,
  claimed_at  DATETIME       NULL,
  created_by  INT            NOT NULL,
  FOREIGN KEY (customer_id) REFERENCES customers(id),
  FOREIGN KEY (created_by)  REFERENCES users(id),
  INDEX idx_status (status)
);

-- ----------------------------------------------------------------
-- Table: order_items
-- Individual service lines within one order
-- unit_price is a SNAPSHOT — changing service prices won't affect
-- existing orders
-- ----------------------------------------------------------------
CREATE TABLE order_items (
  id          INT           AUTO_INCREMENT PRIMARY KEY,
  order_id    INT           NOT NULL,
  service_id  INT           NOT NULL,
  qty         DECIMAL(8,2)  NOT NULL,
  charged_qty DECIMAL(8,2)  NOT NULL,
  unit_price  DECIMAL(10,2) NOT NULL,
  line_total  DECIMAL(10,2) NOT NULL,
  FOREIGN KEY (order_id)   REFERENCES orders(id)   ON DELETE CASCADE,
  FOREIGN KEY (service_id) REFERENCES services(id)
);

-- ----------------------------------------------------------------
-- Table: payments
-- Money collected against an order (multiple payments per order
-- are allowed for partial payment support)
-- Payment methods: cash | telebirr | cbe (Ethiopian methods)
-- txn_ref: transaction reference for Telebirr / CBE payments
--          NULL for cash; UNIQUE to prevent duplicate references
-- ----------------------------------------------------------------
CREATE TABLE payments (
  id          INT            AUTO_INCREMENT PRIMARY KEY,
  order_id    INT            NOT NULL,
  amount      DECIMAL(10,2)  NOT NULL,
  method      ENUM('cash','telebirr','cbe') NOT NULL DEFAULT 'cash',
  txn_ref     VARCHAR(100)   NULL DEFAULT NULL,
  paid_at     DATETIME       NOT NULL,
  received_by INT            NOT NULL,
  FOREIGN KEY (order_id)    REFERENCES orders(id)  ON DELETE CASCADE,
  FOREIGN KEY (received_by) REFERENCES users(id),
  UNIQUE KEY uq_txn_ref (txn_ref)
);

-- ----------------------------------------------------------------
-- Table: status_logs
-- Complete audit trail of every status change on every order
-- ----------------------------------------------------------------
CREATE TABLE status_logs (
  id         INT         AUTO_INCREMENT PRIMARY KEY,
  order_id   INT         NOT NULL,
  status     VARCHAR(20) NOT NULL,
  changed_by INT         NOT NULL,
  changed_at DATETIME    NOT NULL,
  FOREIGN KEY (order_id)   REFERENCES orders(id) ON DELETE CASCADE,
  FOREIGN KEY (changed_by) REFERENCES users(id)
);

-- ----------------------------------------------------------------
-- Table: roles
-- Role definitions (admin, staff, and custom roles)
-- ----------------------------------------------------------------
CREATE TABLE roles (
  id           INT          AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(40)  NOT NULL UNIQUE,
  display_name VARCHAR(80)  NOT NULL,
  is_system    TINYINT(1)   NOT NULL DEFAULT 0,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ----------------------------------------------------------------
-- Table: permissions
-- Individual permission strings assigned to roles
-- ----------------------------------------------------------------
CREATE TABLE permissions (
  id         INT          AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(80)  NOT NULL UNIQUE,
  label      VARCHAR(120) NOT NULL,
  group_name VARCHAR(60)  NOT NULL DEFAULT 'General'
);

-- ----------------------------------------------------------------
-- Table: role_permissions (pivot)
-- Links roles to their allowed permissions
-- ----------------------------------------------------------------
CREATE TABLE role_permissions (
  role_id       INT NOT NULL,
  permission_id INT NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  FOREIGN KEY (role_id)       REFERENCES roles(id)       ON DELETE CASCADE,
  FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
);

-- ----------------------------------------------------------------
-- Table: user_activity_logs
-- Tracks user activity for auditing
-- ----------------------------------------------------------------
CREATE TABLE user_activity_logs (
  id         INT          AUTO_INCREMENT PRIMARY KEY,
  user_id    INT          NOT NULL,
  action     VARCHAR(255) NOT NULL,
  ip_address VARCHAR(45)  NULL,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);


-- ============================================================
-- SECTION 3 — SEED DATA: USERS
-- Password hashes:
--   admin123   → $2y$12$a8qwcNuY0N5zoKv1CYtTyOlbzGlszsw.45UHdY900WPNo4onkjQRG
--   staff123   → $2y$12$K3TZY8Xt2Bt3KYggM9Oz2eW37BQFNR.EuclOH2S9W9mCzlkGmQHXW
--   manager123 → generated by run_migration.php (use that for correct hash)
--   cashier123 → generated by run_migration.php (use that for correct hash)
-- ============================================================

INSERT INTO users (username, password_hash, full_name, email, phone, role, is_active) VALUES
(
  'admin',
  '$2y$12$a8qwcNuY0N5zoKv1CYtTyOlbzGlszsw.45UHdY900WPNo4onkjQRG',
  'Dagim Sewnet',
  'dagim.sewnet@cleanlaundry.et',
  '+251911234567',
  'admin',
  1
),
(
  'staff',
  '$2y$12$K3TZY8Xt2Bt3KYggM9Oz2eW37BQFNR.EuclOH2S9W9mCzlkGmQHXW',
  'Abel Tesfaye',
  'abel.tesfaye@cleanlaundry.et',
  '+251922345678',
  'staff',
  1
),
(
  'manager',
  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
  'Hana Bekele',
  'hana.bekele@cleanlaundry.et',
  '+251933456789',
  'staff',
  1
),
(
  'cashier',
  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
  'Bethlehem Tadesse',
  'bethlehem.tadesse@cleanlaundry.et',
  '+251944567890',
  'staff',
  1
);

-- Note: manager and cashier have temporary hashes (password = 'password').
-- For correct hashes (manager123 / cashier123) visit:
--   http://localhost/laundry-shop-system/run_migration.php
-- Or use PHP to regenerate: password_hash('manager123', PASSWORD_BCRYPT)


-- ============================================================
-- SECTION 4 — SEED DATA: SERVICES
-- ============================================================

INSERT INTO services (name, unit, price, min_qty, is_active) VALUES
('Wash, Dry and Fold',                  'kg',    35.00, 3, 1),
('Wash and Dry Only',                   'kg',    28.00, 3, 1),
('Ironing / Pressing',                  'piece', 15.00, 1, 1),
('Comforter / Blanket',                 'piece',180.00, 1, 1),
('Dry Cleaning (Barong, Gown, Suit)',   'piece',250.00, 1, 1),
('Full Service Machine Load (8 kg)',    'load', 220.00, 1, 1),
('Shoe Cleaning',                       'piece',150.00, 1, 0);  -- hidden by default


-- ============================================================
-- SECTION 5 — SEED DATA: CUSTOMERS (Ethiopian names)
-- ============================================================

INSERT INTO customers (full_name, phone, address, created_at) VALUES
('Dawit Mekonnen',  '0911234567', 'Bole Sub-City, Addis Ababa',        NOW() - INTERVAL 40 DAY),
('Meron Alemu',     '0922345678', 'Yeka Sub-City, Addis Ababa',         NOW() - INTERVAL 30 DAY),
('Samuel Girma',    '0933456789', 'Kirkos Sub-City, Addis Ababa',       NOW() - INTERVAL 21 DAY),
('Selamawit Worku', '0944567890', 'Lideta Sub-City, Addis Ababa',       NOW() - INTERVAL 14 DAY),
('Yonas Getachew',  '0955678901', 'Gulele Sub-City, Addis Ababa',       NOW() - INTERVAL 7  DAY),
('Rahel Assefa',    '0966789012', 'Nifas Silk-Lafto, Addis Ababa',      NOW() - INTERVAL 2  DAY);


-- ============================================================
-- SECTION 6 — SEED DATA: ORDERS
-- Orders are in different processing stages so the demo shows
-- a realistic work queue. Totals are recalculated below from items.
-- ============================================================

INSERT INTO orders (customer_id, received_at, due_at, express, status, discount, notes, claimed_at, created_by) VALUES
-- Order 1: fully claimed (Dawit Mekonnen)
(1, NOW() - INTERVAL 6 DAY, NOW() - INTERVAL 4 DAY, 0, 'claimed', 0,  NULL,                            NOW() - INTERVAL 4 DAY, 2),
-- Order 2: fully claimed with discount (Meron Alemu)
(2, NOW() - INTERVAL 5 DAY, NOW() - INTERVAL 3 DAY, 0, 'claimed', 20, 'Regular customer discount',     NOW() - INTERVAL 2 DAY, 2),
-- Order 3: ready for pickup (Samuel Girma)
(3, NOW() - INTERVAL 3 DAY, NOW() - INTERVAL 1 DAY, 0, 'ready',   0,  'Separate whites',               NULL,                   2),
-- Order 4: currently drying (Selamawit Worku) — late
(4, NOW() - INTERVAL 2 DAY, NOW() - INTERVAL 2 HOUR,0, 'drying',  0,  NULL,                            NULL,                   1),
-- Order 5: currently washing (Yonas Getachew)
(5, NOW() - INTERVAL 1 DAY, NOW() + INTERVAL 1 DAY, 0, 'washing', 0,  'Hypoallergenic detergent only', NULL,                   2),
-- Order 6: express, just received (Rahel Assefa)
(6, NOW() - INTERVAL 3 HOUR,NOW() + INTERVAL 5 HOUR,1, 'received',0,  'Express – needed tonight',      NULL,                   2),
-- Order 7: just received (Dawit Mekonnen, second visit)
(1, NOW() - INTERVAL 1 HOUR,NOW() + INTERVAL 47 HOUR,0,'received',0,  NULL,                            NULL,                   2),
-- Order 8: unclaimed (10+ days) — Meron Alemu
(2, NOW() - INTERVAL 10 DAY,NOW() - INTERVAL 8 DAY, 0, 'ready',   0,  'Customer not yet picked up',    NULL,                   1);


-- ============================================================
-- SECTION 7 — SEED DATA: ORDER ITEMS
-- ============================================================

INSERT INTO order_items (order_id, service_id, qty, charged_qty, unit_price, line_total) VALUES
-- Order 1: Wash/Dry/Fold 6.5kg + Ironing 5 pieces
(1, 1, 6.5, 6.5, 35.00, 227.50),
(1, 3, 5.0, 5.0, 15.00,  75.00),
-- Order 2: Wash/Dry/Fold 4.2kg + Comforter 1 piece
(2, 1, 4.2, 4.2, 35.00, 147.00),
(2, 4, 1.0, 1.0,180.00, 180.00),
-- Order 3: Wash/Dry 2.4kg (charged at 3kg min) + Dry Cleaning 1 piece
(3, 2, 2.4, 3.0, 28.00,  84.00),
(3, 5, 1.0, 1.0,250.00, 250.00),
-- Order 4: Full Machine Load x2
(4, 6, 2.0, 2.0,220.00, 440.00),
-- Order 5: Wash/Dry/Fold 7.8kg + Ironing 10 pieces
(5, 1, 7.8, 7.8, 35.00, 273.00),
(5, 3,10.0,10.0, 15.00, 150.00),
-- Order 6: Express — Wash/Dry/Fold 3.5kg
(6, 1, 3.5, 3.5, 35.00, 122.50),
-- Order 7: Comforter 2 pieces
(7, 4, 2.0, 2.0,180.00, 360.00),
-- Order 8: Wash/Dry/Fold 5kg
(8, 1, 5.0, 5.0, 35.00, 175.00);


-- ============================================================
-- SECTION 8 — RECALCULATE ORDER TOTALS FROM ITEMS
-- ============================================================

UPDATE orders o
JOIN (
  SELECT order_id, SUM(line_total) AS s
  FROM order_items
  GROUP BY order_id
) x ON x.order_id = o.id
SET
  o.subtotal    = x.s,
  o.express_fee = IF(o.express = 1, ROUND(x.s * 0.50, 2), 0),
  o.total       = x.s + IF(o.express = 1, ROUND(x.s * 0.50, 2), 0) - o.discount;


-- ============================================================
-- SECTION 9 — SEED DATA: PAYMENTS
-- Uses new Ethiopian payment methods: cash, telebirr, cbe
-- ============================================================

INSERT INTO payments (order_id, amount, method, txn_ref, paid_at, received_by) VALUES
-- Order 1: fully paid (cash)
(1, 302.50, 'cash',     NULL,            NOW() - INTERVAL 4 DAY,  2),
-- Order 2: two payments — first cash, second telebirr
(2, 100.00, 'cash',     NULL,            NOW() - INTERVAL 5 DAY,  2),
(2, 207.00, 'telebirr', 'TBR-2024-00001',NOW() - INTERVAL 2 DAY,  2),
-- Order 3: partial down payment via CBE
(3, 200.00, 'cbe',      'CBE-2024-00002',NOW() - INTERVAL 3 DAY,  2),
-- Order 4: fully paid by telebirr
(4, 440.00, 'telebirr', 'TBR-2024-00003',NOW() - INTERVAL 2 DAY,  1),
-- Order 6: express down payment (cash)
(6, 100.00, 'cash',     NULL,            NOW() - INTERVAL 3 HOUR, 2),
-- Order 8: small down payment (cash)
(8,  50.00, 'cash',     NULL,            NOW() - INTERVAL 10 DAY, 1);


-- ============================================================
-- SECTION 10 — SEED DATA: STATUS LOGS
-- Full audit trail for all orders
-- ============================================================

-- Initial 'received' entry for every order
INSERT INTO status_logs (order_id, status, changed_by, changed_at)
SELECT id, 'received', created_by, received_at FROM orders;

-- Detailed stage progression for completed and in-progress orders
INSERT INTO status_logs (order_id, status, changed_by, changed_at) VALUES
-- Order 1 (claimed)
(1, 'washing', 2, NOW() - INTERVAL 6 DAY + INTERVAL 1 HOUR),
(1, 'drying',  2, NOW() - INTERVAL 6 DAY + INTERVAL 3 HOUR),
(1, 'folding', 2, NOW() - INTERVAL 5 DAY),
(1, 'ready',   2, NOW() - INTERVAL 5 DAY + INTERVAL 1 HOUR),
(1, 'claimed', 2, NOW() - INTERVAL 4 DAY),
-- Order 2 (claimed)
(2, 'washing', 2, NOW() - INTERVAL 5 DAY + INTERVAL 2 HOUR),
(2, 'drying',  2, NOW() - INTERVAL 4 DAY),
(2, 'folding', 2, NOW() - INTERVAL 4 DAY + INTERVAL 2 HOUR),
(2, 'ready',   2, NOW() - INTERVAL 3 DAY),
(2, 'claimed', 2, NOW() - INTERVAL 2 DAY),
-- Order 3 (ready for pickup)
(3, 'washing', 2, NOW() - INTERVAL 3 DAY + INTERVAL 2 HOUR),
(3, 'drying',  2, NOW() - INTERVAL 2 DAY),
(3, 'folding', 2, NOW() - INTERVAL 2 DAY + INTERVAL 3 HOUR),
(3, 'ready',   2, NOW() - INTERVAL 1 DAY),
-- Order 4 (drying — currently late)
(4, 'washing', 1, NOW() - INTERVAL 1 DAY),
(4, 'drying',  1, NOW() - INTERVAL 5 HOUR),
-- Order 5 (washing)
(5, 'washing', 2, NOW() - INTERVAL 20 HOUR),
-- Order 8 (ready, unclaimed 8+ days)
(8, 'washing', 1, NOW() - INTERVAL 9 DAY),
(8, 'drying',  1, NOW() - INTERVAL 9 DAY + INTERVAL 3 HOUR),
(8, 'folding', 1, NOW() - INTERVAL 9 DAY + INTERVAL 5 HOUR),
(8, 'ready',   1, NOW() - INTERVAL 8 DAY);


-- ============================================================
-- SECTION 11 — SEED DATA: ROLES
-- ============================================================

INSERT INTO roles (name, display_name, is_system) VALUES
('admin',   'Administrator', 1),
('manager', 'Manager',       1),
('cashier', 'Cashier',       1),
('staff',   'Staff',         1);


-- ============================================================
-- SECTION 12 — SEED DATA: PERMISSIONS (14 total)
-- ============================================================

INSERT INTO permissions (name, label, group_name) VALUES
('view_dashboard',    'View Dashboard',          'Dashboard'),
('manage_orders',     'Manage Orders',            'Orders'),
('view_orders',       'View Orders',              'Orders'),
('manage_customers',  'Manage Customers',         'Customers'),
('view_customers',    'View Customers',           'Customers'),
('manage_services',   'Manage Services & Prices', 'Services'),
('manage_payments',   'Process Payments',         'Payments'),
('view_payments',     'View Payment History',     'Payments'),
('generate_receipts', 'Generate Receipts',        'Receipts'),
('view_reports',      'View Reports',             'Reports'),
('manage_users',      'Manage Users',             'Users'),
('manage_roles',      'Manage Roles',             'Roles'),
('manage_settings',   'Manage Settings',          'Settings'),
('manage_profile',    'Manage Own Profile',       'Profile');


-- ============================================================
-- SECTION 13 — ASSIGN PERMISSIONS TO ROLES
-- ============================================================

-- Admin = ALL permissions
INSERT INTO role_permissions (role_id, permission_id)
  SELECT r.id, p.id FROM roles r, permissions p
  WHERE r.name = 'admin';

-- Manager
INSERT INTO role_permissions (role_id, permission_id)
  SELECT r.id, p.id FROM roles r
  JOIN permissions p ON p.name IN (
    'view_dashboard','manage_orders','view_orders','manage_customers',
    'view_customers','manage_services','manage_payments','view_payments',
    'generate_receipts','view_reports','manage_profile'
  )
  WHERE r.name = 'manager';

-- Cashier
INSERT INTO role_permissions (role_id, permission_id)
  SELECT r.id, p.id FROM roles r
  JOIN permissions p ON p.name IN (
    'view_dashboard','view_orders','manage_customers','view_customers',
    'manage_payments','view_payments','generate_receipts','manage_profile'
  )
  WHERE r.name = 'cashier';

-- Staff
INSERT INTO role_permissions (role_id, permission_id)
  SELECT r.id, p.id FROM roles r
  JOIN permissions p ON p.name IN (
    'view_dashboard','view_orders','view_customers','manage_profile'
  )
  WHERE r.name = 'staff';


-- ============================================================
-- SECTION 14 — FINAL STATUS CONFIRMATION
-- ============================================================

SELECT 'clean_laundry_full.sql imported successfully!' AS status;

SELECT
  (SELECT COUNT(*) FROM users)              AS users,
  (SELECT COUNT(*) FROM customers)          AS customers,
  (SELECT COUNT(*) FROM services)           AS services,
  (SELECT COUNT(*) FROM orders)             AS orders,
  (SELECT COUNT(*) FROM order_items)        AS order_items,
  (SELECT COUNT(*) FROM payments)           AS payments,
  (SELECT COUNT(*) FROM status_logs)        AS status_logs,
  (SELECT COUNT(*) FROM roles)              AS roles,
  (SELECT COUNT(*) FROM permissions)        AS permissions,
  (SELECT COUNT(*) FROM role_permissions)   AS role_permissions,
  (SELECT COUNT(*) FROM user_activity_logs) AS activity_logs;

-- ============================================================
-- END OF FILE
-- ============================================================
-- Next step: open the application at
--   http://localhost/laundry-shop-system/login.php
-- Log in with: admin / admin123
--
-- To fix manager and cashier password hashes, run:
--   http://localhost/laundry-shop-system/run_migration.php
-- ============================================================
