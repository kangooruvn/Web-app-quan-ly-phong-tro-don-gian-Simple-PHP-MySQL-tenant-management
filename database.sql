-- =============================================
--  PHẦN MỀM QUẢN LÝ PHÒNG TRỌ - CƠ SỞ DỮ LIỆU
--  Đã bọc dấu ` ` cho các từ khoá MySQL/MariaDB
-- =============================================
CREATE DATABASE IF NOT EXISTS `phongtro_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `phongtro_db`;

CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(100) NOT NULL,
  `id_number` VARCHAR(50) NOT NULL DEFAULT '',
  `phone` VARCHAR(30) NOT NULL DEFAULT '',
  `role` ENUM('admin','tenant') NOT NULL DEFAULT 'tenant',
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `rooms` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL,
  `address` VARCHAR(255) NOT NULL DEFAULT '',
  `area` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `image` VARCHAR(255) NOT NULL DEFAULT '',
  `status` ENUM('empty','rented') NOT NULL DEFAULT 'empty',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `room_assets` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `room_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `quantity` INT NOT NULL DEFAULT 1,
  `status` VARCHAR(100) NOT NULL DEFAULT 'Đạt',
  CONSTRAINT `fk_asset_room` FOREIGN KEY (`room_id`) REFERENCES `rooms`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `contracts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `contract_name` VARCHAR(150) NOT NULL,
  `room_id` INT UNSIGNED NOT NULL,
  `tenant_id` INT UNSIGNED NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `rent` DECIMAL(14,0) NOT NULL DEFAULT 0,
  `status` ENUM('active','ended') NOT NULL DEFAULT 'active',
  `ended_at` DATE NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_room` (`room_id`),
  KEY `idx_tenant` (`tenant_id`),
  CONSTRAINT `fk_contract_room` FOREIGN KEY (`room_id`) REFERENCES `rooms`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_contract_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `users`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `meters` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `room_id` INT UNSIGNED NOT NULL,
  `type` ENUM('electric','water') NOT NULL,
  `month` TINYINT UNSIGNED NOT NULL,
  `year` SMALLINT UNSIGNED NOT NULL,
  `prev_reading` DECIMAL(14,4) NOT NULL DEFAULT 0,
  `curr_reading` DECIMAL(14,4) NOT NULL DEFAULT 0,
  `usage` DECIMAL(14,4) NOT NULL DEFAULT 0,
  UNIQUE KEY `uq_meter` (`room_id`, `type`, `month`, `year`),
  CONSTRAINT `fk_meter_room` FOREIGN KEY (`room_id`) REFERENCES `rooms`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `invoices` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `contract_id` INT UNSIGNED NOT NULL,
  `month` TINYINT UNSIGNED NOT NULL,
  `year` SMALLINT UNSIGNED NOT NULL,
  `invoice_name` VARCHAR(150) NOT NULL,
  `rent` DECIMAL(14,0) NOT NULL DEFAULT 0,
  `electric_usage` DECIMAL(14,1) NOT NULL DEFAULT 0,
  `electric_price` DECIMAL(14,0) NOT NULL DEFAULT 0,
  `electric_amount` DECIMAL(14,0) NOT NULL DEFAULT 0,
  `water_usage` DECIMAL(14,4) NOT NULL DEFAULT 0,
  `water_amount` DECIMAL(14,0) NOT NULL DEFAULT 0,
  `internet` DECIMAL(14,0) NOT NULL DEFAULT 80000,
  `other_fee` DECIMAL(14,0) NOT NULL DEFAULT 0,
  `total` DECIMAL(14,0) NOT NULL DEFAULT 0,
  `paid` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_invoice` (`contract_id`, `month`, `year`),
  CONSTRAINT `fk_invoice_contract` FOREIGN KEY (`contract_id`) REFERENCES `contracts`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `meter_settings` (
  `id` TINYINT UNSIGNED PRIMARY KEY,
  `electric_price` DECIMAL(14,0) NOT NULL DEFAULT 3500,
  `water_limit` DECIMAL(10,4) NOT NULL DEFAULT 5,
  `water_price1` DECIMAL(14,0) NOT NULL DEFAULT 16000,
  `water_price2` DECIMAL(14,0) NOT NULL DEFAULT 27000
) ENGINE=InnoDB;

INSERT IGNORE INTO `meter_settings` (`id`) VALUES (1);