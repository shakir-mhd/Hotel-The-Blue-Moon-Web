-- ============================================================================
-- Hotel The Blue Moon - MySQL / MariaDB 3NF Database Schema & Seed Data
-- Stack: HTML5, CSS3, JavaScript (ES6), Bootstrap 5, PHP 8+ PDO, MySQL 8 / MariaDB
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `hotel_blue_moon`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `hotel_blue_moon`;

-- Ensure clean idempotent import order
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `contact_messages`;
DROP TABLE IF EXISTS `login_history`;
DROP TABLE IF EXISTS `salary`;
DROP TABLE IF EXISTS `invoice`;
DROP TABLE IF EXISTS `booking`;
DROP TABLE IF EXISTS `room_pricing`;
DROP TABLE IF EXISTS `room`;
DROP TABLE IF EXISTS `employee`;
DROP TABLE IF EXISTS `customer`;
SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- 1. CUSTOMER TABLE
-- ----------------------------------------------------------------------------
CREATE TABLE `customer` (
  `customer_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `national_id` VARCHAR(64) NOT NULL,
  `address` VARCHAR(255) DEFAULT 'Online Web Reservation Guest',
  `email` VARCHAR(190) NOT NULL,
  `phone` VARCHAR(40) NOT NULL,
  `username` VARCHAR(190) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`customer_id`),
  UNIQUE KEY `uq_customer_national_id` (`national_id`),
  UNIQUE KEY `uq_customer_email` (`email`),
  UNIQUE KEY `uq_customer_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. ROOM TABLE
-- ----------------------------------------------------------------------------
CREATE TABLE `room` (
  `room_no` VARCHAR(10) NOT NULL,
  `room_type` ENUM('single', 'double', 'suite', 'family') NOT NULL,
  `status` ENUM('available', 'occupied', 'maintenance', 'cleaning', 'reserved') NOT NULL DEFAULT 'available',
  PRIMARY KEY (`room_no`),
  KEY `idx_room_type_status` (`room_type`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. ROOM_PRICING TABLE (Composite PK: room_no + period)
-- ----------------------------------------------------------------------------
CREATE TABLE `room_pricing` (
  `room_no` VARCHAR(10) NOT NULL,
  `period` ENUM('night', 'day') NOT NULL,
  `price` DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (`room_no`, `period`),
  CONSTRAINT `fk_pricing_room` FOREIGN KEY (`room_no`) REFERENCES `room` (`room_no`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_pricing_non_negative` CHECK (`price` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. BOOKING TABLE
-- ----------------------------------------------------------------------------
CREATE TABLE `booking` (
  `booking_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_id` BIGINT UNSIGNED NOT NULL,
  `room_no` VARCHAR(10) NOT NULL,
  `booking_status` ENUM('pending', 'confirmed', 'checked_in', 'checked_out', 'cancelled') NOT NULL DEFAULT 'pending',
  `check_in_date` DATE NOT NULL,
  `check_out_date` DATE NOT NULL,
  `period` ENUM('night', 'day') NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`booking_id`),
  KEY `idx_booking_customer` (`customer_id`),
  KEY `idx_booking_room_dates` (`room_no`, `booking_status`, `check_in_date`, `check_out_date`),
  CONSTRAINT `fk_booking_customer` FOREIGN KEY (`customer_id`) REFERENCES `customer` (`customer_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_booking_room` FOREIGN KEY (`room_no`) REFERENCES `room` (`room_no`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_booking_dates` CHECK (`check_out_date` >= `check_in_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. INVOICE TABLE (1-to-1 with booking)
-- ----------------------------------------------------------------------------
CREATE TABLE `invoice` (
  `invoice_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` BIGINT UNSIGNED NOT NULL,
  `invoice_date` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `amount` DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (`invoice_id`),
  UNIQUE KEY `uq_invoice_booking` (`booking_id`),
  CONSTRAINT `fk_invoice_booking` FOREIGN KEY (`booking_id`) REFERENCES `booking` (`booking_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `chk_invoice_amount` CHECK (`amount` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. EMPLOYEE TABLE
-- ----------------------------------------------------------------------------
CREATE TABLE `employee` (
  `employee_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `national_id` VARCHAR(64) NOT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `designation` VARCHAR(80) NOT NULL,
  `date_of_birth` DATE DEFAULT NULL,
  `email` VARCHAR(190) NOT NULL,
  `phone` VARCHAR(40) NOT NULL,
  `username` VARCHAR(100) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`employee_id`),
  UNIQUE KEY `uq_employee_national_id` (`national_id`),
  UNIQUE KEY `uq_employee_email` (`email`),
  UNIQUE KEY `uq_employee_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. LOGIN_HISTORY TABLE
-- ----------------------------------------------------------------------------
CREATE TABLE `login_history` (
  `login_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `login_time` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`login_id`),
  KEY `idx_login_emp_time` (`employee_id`, `login_time`),
  CONSTRAINT `fk_login_employee` FOREIGN KEY (`employee_id`) REFERENCES `employee` (`employee_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. SALARY TABLE (1-to-1 with employee)
-- ----------------------------------------------------------------------------
CREATE TABLE `salary` (
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `basic_salary` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`employee_id`),
  CONSTRAINT `fk_salary_employee` FOREIGN KEY (`employee_id`) REFERENCES `employee` (`employee_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_salary_non_negative` CHECK (`basic_salary` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. CONTACT_MESSAGES TABLE
-- ----------------------------------------------------------------------------
CREATE TABLE `contact_messages` (
  `message_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(190) NOT NULL,
  `phone` VARCHAR(40) DEFAULT NULL,
  `subject` VARCHAR(255) DEFAULT NULL,
  `message` TEXT NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`message_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SEED DATA (6 Sanctuary Rooms, Pricing, Staff Accounts, Sample Reservations)
-- ============================================================================

INSERT INTO `room` (`room_no`, `room_type`, `status`) VALUES
('101', 'single', 'maintenance'),
('102', 'single', 'available'),
('201', 'double', 'available'),
('202', 'double', 'available'),
('301', 'suite',  'occupied'),
('401', 'family', 'available');

INSERT INTO `room_pricing` (`room_no`, `period`, `price`) VALUES
('101', 'night',  10000.00), ('101', 'day',  20000.00),
('102', 'night',  10000.00), ('102', 'day',  20000.00),
('201', 'night',  20000.00), ('201', 'day',  40000.00),
('202', 'night',  20000.00), ('202', 'day',  40000.00),
('301', 'night',  50000.00), ('301', 'day',  80000.00),
('401', 'night', 100000.00), ('401', 'day', 150000.00);

INSERT INTO `employee` (`employee_id`, `name`, `national_id`, `address`, `designation`, `date_of_birth`, `email`, `phone`, `username`, `password_hash`, `is_active`) VALUES
(1, 'Mohomed Shakir', 'NIC-199508123456', 'Hotel The Blue Moon, Unawatuna, Galle', 'General Manager',         '1995-08-12', 'shakirvta01@gmail.com',        '+94 717 224 755', 'admin',     '$2y$10$TQqHkPWA0oqUKNGToF27lOLrNpZ0y/Vuvi30jNC2TfPQmkNTVjVsi', 1),
(2, 'Chamara Perera', 'NIC-199805654321', 'Beach Road, Unawatuna, Galle',          'Front Desk Receptionist', '1998-05-20', 'reception@bluemoonhotel.lk',    '+94 771 234 567', 'reception', '$2y$10$O.vontdrXSdWnZvUZoSzTOqITuVyVV1zUgFx963KFIwJvtoMbvXfi', 1),
(3, 'Nimal Fernando', 'NIC-199604128956', 'Matara Road, Unawatuna, Galle',         'Room Keeper',             '1996-04-12', 'housekeeping@bluemoonhotel.lk', '+94 773 456 789', 'keeper',    '$2y$10$2dRZhQ4k5UdCYk9ECJlNVueksF7VRBMxm74.okMNPDPRnO01c9E9e', 1);

INSERT INTO `salary` (`employee_id`, `basic_salary`) VALUES
(1, 250000.00),
(2,  85000.00),
(3,  65000.00);

INSERT INTO `customer` (`customer_id`, `name`, `national_id`, `address`, `email`, `phone`, `username`, `password_hash`) VALUES
(1, 'Mohomed Shakir',   'NIC-894708741V',     'Online Web Reservation Guest', 'shakirvta01@gmail.com', '+94 717 224 755', 'shakirvta01@gmail.com', '$2y$10$YRK5xAJzMZqSYJweAYenZ.3XMh8LQu.FtiSSQVjwMwe8a8vt92LQy'),
(2, 'Kasun Jayasuriya', 'NIC-800317099V',     'Online Web Reservation Guest', 'kasun.j@example.lk',    '+94 772 345 678', 'kasun.j@example.lk',    '$2y$10$YRK5xAJzMZqSYJweAYenZ.3XMh8LQu.FtiSSQVjwMwe8a8vt92LQy'),
(3, 'Sunil Shantha',    'NIC-198501234567',   '12 Beach Crest, Unawatuna',    'sunil.s@example.lk',    '+94 779 876 543', 'sunil.s@example.lk',    '$2y$10$YRK5xAJzMZqSYJweAYenZ.3XMh8LQu.FtiSSQVjwMwe8a8vt92LQy');

INSERT INTO `booking` (`booking_id`, `customer_id`, `room_no`, `booking_status`, `check_in_date`, `check_out_date`, `period`) VALUES
(1, 1, '301', 'checked_in',  '2026-12-28', '2027-01-01', 'night'),
(2, 2, '201', 'confirmed',   '2027-01-05', '2027-01-08', 'night'),
(3, 3, '101', 'checked_out', '2026-12-26', '2026-12-28', 'night');

INSERT INTO `invoice` (`invoice_id`, `booking_id`, `amount`) VALUES
(1, 1, 236000.00),
(2, 2,  70800.00),
(3, 3,  23600.00);
