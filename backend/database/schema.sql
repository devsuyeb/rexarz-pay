-- BD MFS Payment Gateway Schema (MySQL 8.0+ / MariaDB 10.5+)

SET NAMES utf8mb4;
SET time_zone = '+06:00';

CREATE TABLE IF NOT EXISTS `admin_users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(64) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payment_methods` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `provider` ENUM('bkash', 'nagad', 'rocket', 'upay') NOT NULL UNIQUE,
    `display_name` VARCHAR(32) NOT NULL,
    `account_number` VARCHAR(20) NOT NULL DEFAULT '',
    `account_type` ENUM('send_money', 'payment') NOT NULL DEFAULT 'send_money',
    `is_enabled` TINYINT(1) NOT NULL DEFAULT 1,
    `instructions_send_money` TEXT NULL,
    `instructions_payment` TEXT NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sandbox_sessions` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `device_key` VARCHAR(48) NOT NULL UNIQUE,
    `device_secret` VARCHAR(80) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `last_seen_at` DATETIME NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_sandbox_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sms_transactions` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `sandbox_scope` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `provider` ENUM('bkash', 'nagad', 'rocket', 'upay') NOT NULL,
    `trx_id` VARCHAR(64) NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `sender_number` VARCHAR(32) NULL,
    `tx_type` ENUM('send_money', 'payment', 'cash_in', 'unknown') NOT NULL DEFAULT 'unknown',
    `raw_sender` VARCHAR(32) NOT NULL,
    `raw_body` TEXT NOT NULL,
    `received_at` DATETIME NOT NULL,
    `status` ENUM('unmatched', 'matched', 'ignored') NOT NULL DEFAULT 'unmatched',
    `matched_payment_id` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_provider_trx` (`sandbox_scope`, `provider`, `trx_id`),
    KEY `idx_status_provider` (`sandbox_scope`, `status`, `provider`, `amount`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payments` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `sandbox_scope` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `payment_token` CHAR(32) NOT NULL UNIQUE,
    `merchant_order_id` VARCHAR(100) NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `currency` CHAR(3) NOT NULL DEFAULT 'BDT',
    `provider` ENUM('bkash', 'nagad', 'rocket', 'upay') NULL,
    `account_type` ENUM('send_money', 'payment') NULL,
    `sender_number` VARCHAR(32) NULL,
    `trx_id` VARCHAR(64) NULL,
    `status` ENUM('awaiting_payment', 'pending_verification', 'paid', 'manual_review', 'expired', 'rejected') NOT NULL DEFAULT 'awaiting_payment',
    `auto_deliver` TINYINT(1) NOT NULL DEFAULT 1,
    `delivered_at` DATETIME NULL,
    `customer_name` VARCHAR(120) NULL,
    `customer_email` VARCHAR(160) NULL,
    `callback_url` VARCHAR(512) NULL,
    `return_url` VARCHAR(512) NULL,
    `metadata` JSON NULL,
    `submitted_at` DATETIME NULL,
    `verification_expires_at` DATETIME NULL,
    `paid_at` DATETIME NULL,
    `verified_by` ENUM('auto_sms', 'admin') NULL,
    `admin_note` VARCHAR(255) NULL,
    `webhook_sent_at` DATETIME NULL,
    `webhook_status` SMALLINT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uniq_paid_provider_trx` (`sandbox_scope`, `provider`, `trx_id`),
    KEY `idx_status_expires` (`status`, `verification_expires_at`),
    KEY `idx_merchant_order` (`merchant_order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `settings` (
    `setting_key` VARCHAR(64) PRIMARY KEY,
    `setting_value` TEXT NOT NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed default MFS providers
INSERT INTO `payment_methods` (`provider`, `display_name`, `account_number`, `account_type`, `is_enabled`, `instructions_send_money`, `instructions_payment`)
VALUES
('bkash', 'bKash', '01700000000', 'send_money', 1,
 'Open bKash app or dial *247#\nSelect "Send Money"\nEnter number: {number}\nEnter exact amount: {amount} BDT\nEnter PIN to confirm and copy the TrxID',
 'Open bKash app or dial *247#\nSelect "Payment"\nEnter merchant number: {number}\nEnter exact amount: {amount} BDT\nEnter PIN to confirm and copy the TrxID'),
('nagad', 'Nagad', '01700000000', 'send_money', 1,
 'Open Nagad app or dial *167#\nSelect "Send Money"\nEnter number: {number}\nEnter exact amount: {amount} BDT\nEnter PIN to confirm and copy the TrxID',
 'Open Nagad app or dial *167#\nSelect "Merchant Pay"\nEnter merchant number: {number}\nEnter exact amount: {amount} BDT\nEnter PIN to confirm and copy the TrxID'),
('rocket', 'Rocket', '017000000000', 'send_money', 1,
 'Open Rocket app or dial *322#\nSelect "Send Money"\nEnter number: {number}\nEnter exact amount: {amount} BDT\nEnter PIN to confirm and copy the TxnId',
 'Open Rocket app or dial *322#\nSelect "Merchant Pay"\nEnter merchant number: {number}\nEnter exact amount: {amount} BDT\nEnter PIN to confirm and copy the TxnId'),
('upay', 'Upay', '01700000000', 'send_money', 1,
 'Open Upay app or dial *268#\nSelect "Send Money"\nEnter number: {number}\nEnter exact amount: {amount} BDT\nEnter PIN to confirm and copy the TrxID',
 'Open Upay app or dial *268#\nSelect "Payment"\nEnter merchant number: {number}\nEnter exact amount: {amount} BDT\nEnter PIN to confirm and copy the TrxID')
ON DUPLICATE KEY UPDATE `display_name` = VALUES(`display_name`);
