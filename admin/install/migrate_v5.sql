-- MinaPay Crypto — migrate_v5.sql
-- Adds all tables and columns introduced after migrate_v4:
--   payment_links, email_logs, agents (full table), agent_merchants,
--   agent_terminal_rewards, agent_monthly_commissions, agent_referral_rewards,
--   settlement_invoices, settlement_receipts, settings, rates,
--   merchant_change_requests, merchant_invoices, merchant_embed_configs
-- Also adds: merchants.payment_mode column
-- All statements are idempotent (CREATE TABLE IF NOT EXISTS / ADD COLUMN IF NOT EXISTS).
-- Run via admin DB migration screen or phpMyAdmin.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ─────────────────────────────────────────────
-- payment_links: shareable payment links per merchant
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `payment_links` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `merchant_id` INT UNSIGNED  NOT NULL,
  `token`       VARCHAR(64)   NOT NULL UNIQUE COMMENT 'URL-safe random token',
  `amount_jpy`  DECIMAL(12,0) NULL     COMMENT 'Fixed amount; NULL = customer enters amount',
  `currency`    VARCHAR(10)   NULL     COMMENT 'Pre-selected currency; NULL = customer chooses',
  `description` VARCHAR(400)  NULL,
  `expires_at`  DATETIME      NULL,
  `max_uses`    INT UNSIGNED  NULL     COMMENT 'NULL = unlimited',
  `use_count`   INT UNSIGNED  NOT NULL DEFAULT 0,
  `active`      TINYINT(1)    NOT NULL DEFAULT 1,
  `created_at`  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`id`) ON DELETE CASCADE,
  INDEX `idx_merchant_active` (`merchant_id`, `active`),
  INDEX `idx_token`           (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- email_logs: outbound email audit trail
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `email_logs` (
  `id`              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `payment_link_id` INT UNSIGNED  NULL,
  `to_email`        VARCHAR(255)  NOT NULL,
  `subject`         VARCHAR(400)  NOT NULL,
  `body_text`       TEXT          NULL,
  `status`          ENUM('sent','failed','bounced') NOT NULL DEFAULT 'sent',
  `error_message`   TEXT          NULL,
  `sent_at`         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`payment_link_id`) REFERENCES `payment_links`(`id`) ON DELETE SET NULL,
  INDEX `idx_to_email` (`to_email`),
  INDEX `idx_sent_at`  (`sent_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- agents: introducing agent accounts (rank-based hierarchy)
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `agents` (
  `id`              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code`            VARCHAR(20)   NOT NULL UNIQUE COMMENT 'A001 format',
  `parent_agent_id` INT UNSIGNED  NULL COMMENT 'NULL = direct MinaPay agent',
  `name`            VARCHAR(200)  NOT NULL,
  `email`           VARCHAR(255)  NOT NULL UNIQUE,
  `phone`           VARCHAR(50)   NULL,
  `rank`            ENUM('L1','L2','L3','L4','L5') NOT NULL DEFAULT 'L1',
  `status`          ENUM('active','inactive','suspended') NOT NULL DEFAULT 'active',
  `admission_fee_paid` DECIMAL(14,0) NOT NULL DEFAULT 0 COMMENT 'JPY admission fee collected',
  `contract_start`  DATE          NULL,
  `memo`            TEXT          NULL,
  `created_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`parent_agent_id`) REFERENCES `agents`(`id`) ON DELETE SET NULL,
  INDEX `idx_rank`   (`rank`),
  INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Add bank / LINE contact columns (added in migrate_v4 via ALTER; safe to re-run as IF NOT EXISTS)
ALTER TABLE `agents`
  ADD COLUMN IF NOT EXISTS `line_id`     VARCHAR(100) NULL COMMENT 'LINE ID (contact)'   AFTER `phone`,
  ADD COLUMN IF NOT EXISTS `bank_name`   VARCHAR(100) NULL COMMENT 'Bank name'            AFTER `line_id`,
  ADD COLUMN IF NOT EXISTS `bank_branch` VARCHAR(100) NULL COMMENT 'Branch name'          AFTER `bank_name`,
  ADD COLUMN IF NOT EXISTS `bank_account` VARCHAR(50) NULL COMMENT 'Account number'       AFTER `bank_branch`,
  ADD COLUMN IF NOT EXISTS `bank_holder` VARCHAR(100) NULL COMMENT 'Account holder name'  AFTER `bank_account`;

-- FK linking merchants to their introducing agent (safe to re-run; duplicate FK is ignored)
ALTER TABLE `merchants`
  ADD CONSTRAINT `fk_merchants_agent` FOREIGN KEY (`agent_id`) REFERENCES `agents`(`id`) ON DELETE SET NULL;

-- ─────────────────────────────────────────────
-- agent_merchants: junction table linking merchants to agents
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `agent_merchants` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `agent_id`    INT UNSIGNED NOT NULL,
  `merchant_id` INT UNSIGNED NOT NULL,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`agent_id`)    REFERENCES `agents`(`id`)    ON DELETE CASCADE,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `uq_agent_merchant` (`agent_id`, `merchant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- agent_terminal_rewards: one-time reward per terminal device sold
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `agent_terminal_rewards` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `agent_id`    INT UNSIGNED  NOT NULL,
  `device_id`   INT UNSIGNED  NOT NULL,
  `merchant_id` INT UNSIGNED  NOT NULL,
  `amount`      DECIMAL(14,0) NOT NULL COMMENT 'JPY reward amount',
  `status`      ENUM('pending','paid','cancelled') NOT NULL DEFAULT 'pending',
  `paid_at`     DATETIME      NULL,
  `created_at`  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`agent_id`)    REFERENCES `agents`(`id`)    ON DELETE CASCADE,
  FOREIGN KEY (`device_id`)   REFERENCES `devices`(`id`)   ON DELETE CASCADE,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `uq_device_agent` (`device_id`, `agent_id`),
  INDEX `idx_agent_status` (`agent_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- agent_monthly_commissions: recurring monthly commission per agent-merchant
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `agent_monthly_commissions` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `agent_id`    INT UNSIGNED  NOT NULL,
  `merchant_id` INT UNSIGNED  NOT NULL,
  `year_month`  CHAR(7)       NOT NULL COMMENT 'YYYY-MM',
  `base_jpy`    DECIMAL(14,0) NOT NULL COMMENT 'Merchant total confirmed JPY for the month',
  `rate`        DECIMAL(5,4)  NOT NULL COMMENT 'Commission rate (e.g. 0.0040 = 0.40%)',
  `amount`      DECIMAL(14,0) NOT NULL COMMENT 'Calculated JPY commission',
  `status`      ENUM('pending','paid','cancelled') NOT NULL DEFAULT 'pending',
  `paid_at`     DATETIME      NULL,
  `created_at`  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`agent_id`)    REFERENCES `agents`(`id`)    ON DELETE CASCADE,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `uq_agent_merchant_month` (`agent_id`, `merchant_id`, `year_month`),
  INDEX `idx_agent_month` (`agent_id`, `year_month`),
  INDEX `idx_status`      (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- agent_referral_rewards: reward for introducing a new agent
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `agent_referral_rewards` (
  `id`             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `agent_id`       INT UNSIGNED  NOT NULL COMMENT 'Parent agent who introduced the child',
  `child_agent_id` INT UNSIGNED  NOT NULL,
  `child_rank`     ENUM('L1','L2','L3','L4','L5') NOT NULL,
  `admission_fee`  DECIMAL(14,0) NOT NULL COMMENT 'Child admission fee JPY',
  `rate`           DECIMAL(5,2)  NOT NULL COMMENT 'Referral rate %',
  `amount`         DECIMAL(14,0) NOT NULL COMMENT 'Calculated JPY reward',
  `status`         ENUM('pending','paid','cancelled') NOT NULL DEFAULT 'pending',
  `paid_at`        DATETIME      NULL,
  `created_at`     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`agent_id`)       REFERENCES `agents`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`child_agent_id`) REFERENCES `agents`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `uq_parent_child` (`agent_id`, `child_agent_id`),
  INDEX `idx_agent_status` (`agent_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- settlement_invoices: monthly fee invoices billed to merchants
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `settlement_invoices` (
  `id`                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `merchant_id`        INT UNSIGNED  NOT NULL,
  `invoice_no`         VARCHAR(30)   NOT NULL UNIQUE COMMENT 'INV-20250101-M001 format',
  `billing_period`     CHAR(7)       NOT NULL COMMENT 'YYYY-MM',
  `tx_count`           INT UNSIGNED  NOT NULL DEFAULT 0,
  `total_sales_jpy`    DECIMAL(14,0) NOT NULL DEFAULT 0 COMMENT 'Gross JPY transaction volume for the period',
  `fee_percent`        DECIMAL(5,2)  NOT NULL,
  `invoice_amount_jpy` DECIMAL(14,0) NOT NULL DEFAULT 0 COMMENT 'Operator fee billed to merchant (JPY)',
  `paid_amount_jpy`    DECIMAL(14,0) NOT NULL DEFAULT 0 COMMENT 'Amount received so far',
  `tts_rate_json`      JSON          NULL     COMMENT 'TTS rate snapshot at invoice generation time',
  `status`             ENUM('pending','unpaid','notified','partial','paid','overdue','cancelled') NOT NULL DEFAULT 'unpaid',
  `notified_at`        DATETIME      NULL,
  `paid_at`            DATETIME      NULL,
  `due_date`           DATE          NULL,
  `memo`               TEXT          NULL,
  `created_at`         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`id`),
  INDEX `idx_merchant_period` (`merchant_id`, `billing_period`),
  INDEX `idx_status`          (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- settlement_receipts: payment records against a settlement invoice
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `settlement_receipts` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `invoice_id`  INT UNSIGNED  NOT NULL,
  `amount_jpy`  DECIMAL(14,0) NOT NULL,
  `method`      VARCHAR(50)   NULL COMMENT 'bank_transfer / crypto / etc',
  `reference`   VARCHAR(200)  NULL COMMENT 'Bank reference or tx hash',
  `memo`        TEXT          NULL,
  `received_at` DATETIME      NOT NULL,
  `recorded_by` INT UNSIGNED  NULL COMMENT 'admin id who recorded this',
  `created_at`  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`invoice_id`)  REFERENCES `settlement_invoices`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`recorded_by`) REFERENCES `admins`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- settings: system-wide key-value configuration
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `settings` (
  `key`        VARCHAR(100)  NOT NULL PRIMARY KEY,
  `value`      TEXT          NULL,
  `updated_at` DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Default settings (INSERT IGNORE is safe to re-run)
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES
  ('app_name',               'MinaPay Crypto'),
  ('app_url',                'https://minapay-crypto.com'),
  ('admin_url',              'https://admin.minapay-crypto.com'),
  ('timezone',               'Asia/Tokyo'),
  ('default_fee_percent',    '6.50'),
  ('rate_markup_percent',    '1.00'),
  ('payment_timeout_minutes','15'),
  ('min_payment_jpy',        '100'),
  ('supported_currencies',   'BTC,ETH,XRP'),
  ('coingecko_api_key',      ''),
  ('notify_email',           ''),
  ('notify_on_fail',         '1'),
  ('notify_on_rate_spike',   '1'),
  ('notify_daily_report',    '0'),
  ('notify_new_merchant',    '1');

-- ─────────────────────────────────────────────
-- rates: cached exchange rates (refreshed by admin rate page / cron)
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `rates` (
  `currency`   VARCHAR(20)   NOT NULL PRIMARY KEY,
  `rate_jpy`   DECIMAL(18,4) NOT NULL,
  `source`     VARCHAR(50)   NULL COMMENT 'CoinGecko, Binance, Kraken, avg',
  `fetched_at` DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_fetched_at` (`fetched_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- merchant_change_requests: profile changes submitted by merchants (v8)
-- Admin approves before the change is applied to the merchants row
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `merchant_change_requests` (
  `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `merchant_id`  INT UNSIGNED NOT NULL,
  `field_name`   VARCHAR(100) NOT NULL COMMENT 'Column name being changed',
  `old_value`    TEXT         NULL,
  `new_value`    TEXT         NULL,
  `status`       ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `requested_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `reviewed_by`  INT UNSIGNED NULL,
  `reviewed_at`  DATETIME     NULL,
  `review_note`  TEXT         NULL,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`reviewed_by`) REFERENCES `admins`(`id`)   ON DELETE SET NULL,
  INDEX `idx_merchant_status` (`merchant_id`, `status`),
  INDEX `idx_requested_at`    (`requested_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- merchant_invoices: invoices created by merchants for their customers (v8)
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `merchant_invoices` (
  `id`              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `merchant_id`     INT UNSIGNED  NOT NULL,
  `invoice_no`      VARCHAR(30)   NOT NULL UNIQUE COMMENT 'INV-M001-20261205-001 format',
  `customer_name`   VARCHAR(200)  NULL,
  `customer_email`  VARCHAR(255)  NULL,
  `description`     TEXT          NULL,
  `amount_jpy`      DECIMAL(12,0) NOT NULL,
  `currency`        VARCHAR(10)   NULL COMMENT 'Pre-selected crypto; NULL = customer chooses',
  `payment_link_id` INT UNSIGNED  NULL,
  `status`          ENUM('draft','sent','paid','expired','cancelled') NOT NULL DEFAULT 'draft',
  `due_date`        DATE          NULL,
  `paid_at`         DATETIME      NULL,
  `payment_id`      INT UNSIGNED  NULL,
  `email_sent_at`   DATETIME      NULL,
  `note`            TEXT          NULL,
  `created_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`merchant_id`)     REFERENCES `merchants`(`id`)      ON DELETE CASCADE,
  FOREIGN KEY (`payment_link_id`) REFERENCES `payment_links`(`id`)  ON DELETE SET NULL,
  INDEX `idx_merchant_status` (`merchant_id`, `status`),
  INDEX `idx_created_at`      (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- merchant_embed_configs: HTML embed widget settings per merchant (v8)
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `merchant_embed_configs` (
  `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `merchant_id`  INT UNSIGNED  NOT NULL,
  `name`         VARCHAR(100)  NOT NULL,
  `amount_jpy`   DECIMAL(12,0) NULL,
  `currency`     VARCHAR(10)   NULL,
  `button_label` VARCHAR(100)  NOT NULL DEFAULT '暗号資産で支払う',
  `button_color` VARCHAR(7)    NOT NULL DEFAULT '#c0392b',
  `mode`         ENUM('redirect','modal') NOT NULL DEFAULT 'modal',
  `success_url`  VARCHAR(500)  NULL,
  `cancel_url`   VARCHAR(500)  NULL,
  `embed_key`    VARCHAR(64)   NOT NULL UNIQUE,
  `active`       TINYINT(1)    NOT NULL DEFAULT 1,
  `created_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`id`) ON DELETE CASCADE,
  INDEX `idx_merchant_active` (`merchant_id`, `active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- merchants.payment_mode: payment confirmation speed per merchant (v8)
-- ─────────────────────────────────────────────
ALTER TABLE `merchants`
  ADD COLUMN IF NOT EXISTS `payment_mode`
    ENUM('speed','normal','security') NOT NULL DEFAULT 'normal'
    COMMENT 'speed=unconfirmed, normal=1 confirmation, security=finality'
    AFTER `fee_percent`;

SET FOREIGN_KEY_CHECKS = 1;

SELECT 'Migration v5 complete' AS result;
