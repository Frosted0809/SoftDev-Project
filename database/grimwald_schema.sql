CREATE DATABASE IF NOT EXISTS grimwald_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE grimwald_db;

-- Drop tables in reverse dependency order for clean re-imports
DROP TABLE IF EXISTS chat_logs;
DROP TABLE IF EXISTS rental_items;
DROP TABLE IF EXISTS rentals;
DROP TABLE IF EXISTS items;
DROP TABLE IF EXISTS patrons;
DROP TABLE IF EXISTS api_tokens;
DROP TABLE IF EXISTS users;

-- 1. System users (Admin on Web, Staff on Android)
CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(100) NOT NULL,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','staff') NOT NULL,
  status ENUM('active','disabled') NOT NULL DEFAULT 'active',
  last_login DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. Mobile API bearer tokens
CREATE TABLE api_tokens (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_tokens_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 3. Patrons (renters: stage directors, stylists, event producers)
CREATE TABLE patrons (
  id INT AUTO_INCREMENT PRIMARY KEY,
  patron_no VARCHAR(30) NOT NULL UNIQUE,
  full_name VARCHAR(100) NOT NULL,
  affiliation VARCHAR(80),
  contact_no VARCHAR(20),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 4. Rental catalog items (costumes, props, curios)
CREATE TABLE items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL UNIQUE,
  name VARCHAR(100) NOT NULL,
  category VARCHAR(60) NOT NULL,
  serial_no VARCHAR(60),
  daily_rate DECIMAL(10,2) NOT NULL CHECK (daily_rate > 0),
  late_fee_per_day DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK (late_fee_per_day >= 0),
  total_qty INT NOT NULL CHECK (total_qty >= 0),
  available_qty INT NOT NULL CHECK (available_qty >= 0),
  item_condition ENUM('Mint','Good','Aged','Needs repair') NOT NULL DEFAULT 'Good',
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 5. Rental transactions (header)
CREATE TABLE rentals (
  id INT AUTO_INCREMENT PRIMARY KEY,
  rental_no VARCHAR(20) NOT NULL UNIQUE,
  patron_id INT NOT NULL,
  staff_id INT NOT NULL,
  rental_date DATETIME NOT NULL,
  due_date DATE NOT NULL,
  return_date DATETIME NULL,
  event_venue VARCHAR(100) NOT NULL,
  rental_days INT NOT NULL CHECK (rental_days >= 1),
  subtotal DECIMAL(10,2) NOT NULL,
  late_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
  total DECIMAL(10,2) NOT NULL,
  cash_tendered DECIMAL(10,2) NOT NULL DEFAULT 0,
  change_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  payment_status ENUM('paid','unpaid') NOT NULL DEFAULT 'paid',
  status ENUM('Borrowed','Returned') NOT NULL DEFAULT 'Borrowed',
  remarks VARCHAR(255),
  late_risk DECIMAL(5,2) NULL,
  CONSTRAINT fk_rentals_patron FOREIGN KEY (patron_id) REFERENCES patrons(id),
  CONSTRAINT fk_rentals_staff  FOREIGN KEY (staff_id)  REFERENCES users(id)
) ENGINE=InnoDB;

-- 6. Rental line items
CREATE TABLE rental_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  rental_id INT NOT NULL,
  item_id INT NOT NULL,
  qty INT NOT NULL CHECK (qty > 0),
  daily_rate DECIMAL(10,2) NOT NULL,
  line_total DECIMAL(10,2) NOT NULL,
  CONSTRAINT fk_ri_rental FOREIGN KEY (rental_id) REFERENCES rentals(id) ON DELETE CASCADE,
  CONSTRAINT fk_ri_item   FOREIGN KEY (item_id)   REFERENCES items(id)
) ENGINE=InnoDB;

-- 7. Chatbot audit log
CREATE TABLE chat_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  question TEXT NOT NULL,
  answer TEXT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_chat_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;