-- MinaPay Crypto Admin — Database Schema v2.0
-- MySQL 5.7+ / MariaDB 10.3+
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ─────────────────────────────────────────────
-- 管理者テーブル
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `admins` (
  `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name`          VARCHAR(100)  NOT NULL,
  `email`         VARCHAR(255)  NOT NULL UNIQUE,
  `password`      VARCHAR(255)  NOT NULL COMMENT 'bcrypt hash',
  `role`          ENUM('super','admin','viewer') NOT NULL DEFAULT 'admin',
  `status`        ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `last_login_at` DATETIME     NULL,
  `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- 加盟店テーブル（審査フロー付き）
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `merchants` (
  `id`              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code`            VARCHAR(20)   NOT NULL UNIQUE COMMENT 'M001形式',
  -- Business entity information
  `name`               VARCHAR(200)  NOT NULL COMMENT 'Trade name / corporate name',
  `name_kana`          VARCHAR(200)  NULL     COMMENT 'Furigana (phonetic reading)',
  `business_type`      ENUM('individual','corporation') NOT NULL DEFAULT 'individual',
  `corporate_number`   VARCHAR(13)   NULL     COMMENT '13-digit corporate number (法人番号)',
  `representative`     VARCHAR(100)  NULL     COMMENT 'Representative name (代表者名)',
  `representative_kana` VARCHAR(100) NULL     COMMENT 'Representative furigana',
  `email`              VARCHAR(255)  NOT NULL,
  `phone`              VARCHAR(50)   NULL,
  `postal_code`        VARCHAR(10)   NULL,
  `address`            VARCHAR(400)  NULL,
  `website`            VARCHAR(400)  NULL,
  `business_category`  VARCHAR(100)  NULL     COMMENT 'Industry / 業種',
  -- Contact person (ご担当者)
  `contact_name`       VARCHAR(100)  NULL     COMMENT 'Contact person name',
  `contact_name_kana`  VARCHAR(100)  NULL     COMMENT 'Contact person furigana',
  `contact_phone`      VARCHAR(50)   NULL     COMMENT 'Contact person phone',
  -- Store / service details
  `store_name`         VARCHAR(200)  NULL     COMMENT 'Display name shown to customers (加盟店名)',
  `store_name_kana`    VARCHAR(200)  NULL     COMMENT 'Store name furigana',
  `products_services`  TEXT          NULL     COMMENT 'Products and services description',
  `sales_channels`     VARCHAR(200)  NULL     COMMENT 'JSON array: storefront/online/event/invoice',
  `monthly_volume_jpy` BIGINT        NULL     COMMENT 'Expected monthly transaction volume (JPY)',
  `avg_ticket_jpy`     INT           NULL     COMMENT 'Average transaction amount (JPY)',
  -- Requested payment methods
  `requested_methods`  VARCHAR(300)  NULL     COMMENT 'JSON array of requested payment types',
  -- Terminal request
  `terminal_requested` TINYINT(1)    NOT NULL DEFAULT 0 COMMENT 'Whether POS terminal is requested',
  `terminal_count`     TINYINT       NOT NULL DEFAULT 1 COMMENT 'Number of terminals requested',
  -- 契約条件
  `fee_percent`     DECIMAL(5,2)  NOT NULL DEFAULT 6.50 COMMENT '加盟店手数料率',
  `payment_mode`    ENUM('speed','normal','security') NOT NULL DEFAULT 'normal'
                    COMMENT 'speed=unconfirmed, normal=1 confirmation, security=finality',
  `contract_start`  DATE          NULL,
  `contract_end`    DATE          NULL COMMENT 'NULLは無期限',
  -- 審査ステータス
  `status`          ENUM('applied','reviewing','active','suspended','rejected') NOT NULL DEFAULT 'applied',
  `reviewed_by`     INT UNSIGNED  NULL COMMENT '審査者admin id',
  `reviewed_at`     DATETIME      NULL,
  `review_note`     TEXT          NULL COMMENT '審査メモ',
  -- API
  `api_token`       VARCHAR(64)   NOT NULL UNIQUE,
  -- 加盟店ポータルアカウント
  `portal_email`    VARCHAR(255)  NULL COMMENT '加盟店ログイン用メール',
  `portal_password` VARCHAR(255)  NULL COMMENT 'bcrypt',
  `portal_enabled`  TINYINT(1)    NOT NULL DEFAULT 0,
  -- Agent link (nullable — merchant may have no introducing agent)
  `agent_id`        INT UNSIGNED  NULL COMMENT 'Introducing agent id',
  -- メモ
  `memo`            TEXT          NULL,
  `created_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- 受取ウォレットアドレス（加盟店が設定）
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `wallets` (
  `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `merchant_id`  INT UNSIGNED  NOT NULL,
  `currency`     VARCHAR(10)   NOT NULL COMMENT 'BTC/ETH/XRP (USDT/SOL excluded per Japanese regulations)',
  `network`      VARCHAR(30)   NULL COMMENT 'mainnet/ERC20/TRC20 etc',
  `address`      VARCHAR(200)  NOT NULL COMMENT '受取アドレスのみ。秘密鍵は保存しない',
  `label`        VARCHAR(100)  NULL,
  `status`       ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `set_by`       ENUM('merchant','admin') NOT NULL DEFAULT 'merchant',
  `created_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `uq_merchant_currency` (`merchant_id`, `currency`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- Merchant application documents (file uploads)
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `merchant_documents` (
  `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `merchant_id`  INT UNSIGNED  NOT NULL,
  `doc_type`     ENUM(
                   'corporate_registry',   -- 履歴事項全部証明書
                   'license_front',        -- 運転免許証（表）
                   'license_back',         -- 運転免許証（裏）
                   'menu',                 -- メニュー表
                   'business_license',     -- 営業許可証
                   'other'
                 ) NOT NULL,
  `original_name` VARCHAR(255) NOT NULL COMMENT 'Original filename from uploader',
  `stored_name`   VARCHAR(255) NOT NULL COMMENT 'UUID-based filename on disk',
  `mime_type`     VARCHAR(100) NOT NULL,
  `file_size`     INT UNSIGNED NOT NULL COMMENT 'Bytes',
  `uploaded_by`   ENUM('merchant','admin') NOT NULL DEFAULT 'admin',
  `uploaded_by_id` INT UNSIGNED NULL,
  `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE `merchant_documents`
  ADD CONSTRAINT `fk_md_merchant`
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`id`) ON DELETE CASCADE;

-- ─────────────────────────────────────────────
-- Merchant portal user accounts (used by POS devices to authenticate via API)
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `users` (
  `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `merchant_id`  INT UNSIGNED  NOT NULL,
  `name`         VARCHAR(100)  NOT NULL,
  `email`        VARCHAR(255)  NOT NULL,
  `password_hash` VARCHAR(255)  NOT NULL COMMENT 'bcrypt hash',
  `role`         ENUM('owner','staff') NOT NULL DEFAULT 'owner',
  `status`       ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `last_login_at` DATETIME     NULL,
  `created_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `uq_merchant_email` (`merchant_id`, `email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- POS端末テーブル（加盟店に紐付く）
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `devices` (
  `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `device_code`  VARCHAR(20)   NOT NULL UNIQUE COMMENT 'DEV001形式',
  `merchant_id`  INT UNSIGNED  NOT NULL,
  `name`         VARCHAR(100)  NOT NULL,
  `model`        VARCHAR(100)  NULL DEFAULT 'ZCS Z108',
  `serial_number` VARCHAR(100) NULL,
  `location`     VARCHAR(200)  NULL COMMENT '設置場所',
  `terminal_id`  VARCHAR(100)  NULL COMMENT 'Self-reported ID from the Android app',
  `api_token`    VARCHAR(64)   NOT NULL UNIQUE,
  `last_seen_at` DATETIME      NULL,
  `status`       ENUM('active','offline','disabled') NOT NULL DEFAULT 'offline',
  `created_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- 決済テーブル
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `payments` (
  `id`                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `payment_code`      VARCHAR(20)    NOT NULL UNIQUE COMMENT 'PAY001形式',
  `merchant_id`       INT UNSIGNED   NOT NULL,
  `device_id`         INT UNSIGNED   NULL,
  `currency`          VARCHAR(20)    NOT NULL COMMENT 'BTC/ETH/XRP (USDT/SOL excluded per Japanese regulations)',
  `amount_jpy`        DECIMAL(14,0)  NOT NULL COMMENT '日本円換算金額',
  `amount_crypto`     DECIMAL(26,10) NOT NULL COMMENT '暗号通貨金額',
  `rate_jpy`          DECIMAL(18,2)  NOT NULL COMMENT '決済時レート(JPY/1コイン)',
  `rate_source`       VARCHAR(100)   NULL COMMENT 'レート取得元(avg:CoinGecko+Binance+Kraken等)',
  `fee_percent`       DECIMAL(5,2)   NOT NULL,
  `fee_jpy`           DECIMAL(14,0)  NOT NULL DEFAULT 0,
  `receiving_address` VARCHAR(300)   NOT NULL COMMENT '受取アドレス（秘密鍵なし）',
  `tx_hash`           VARCHAR(300)   NULL,
  `confirmations`     INT            NOT NULL DEFAULT 0,
  `status`            ENUM('pending','confirmed','failed','expired') NOT NULL DEFAULT 'pending',
  `expires_at`        DATETIME       NOT NULL,
  `confirmed_at`      DATETIME       NULL,
  `memo`              TEXT           NULL,
  `created_at`        DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`id`),
  FOREIGN KEY (`device_id`)   REFERENCES `devices`(`id`) ON DELETE SET NULL,
  INDEX `idx_status`      (`status`),
  INDEX `idx_merchant_id` (`merchant_id`),
  INDEX `idx_currency`    (`currency`),
  INDEX `idx_created_at`  (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- Online payment links (shareable / embeddable)
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `payment_links` (
  `id`                INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
  `merchant_id`       INT UNSIGNED  NOT NULL,
  `token`             VARCHAR(64)   NOT NULL UNIQUE COMMENT 'URL-safe random token',
  `title`             VARCHAR(200)  NOT NULL,
  `description`       TEXT          NULL,
  `amount_jpy`        INT UNSIGNED  NOT NULL DEFAULT 0 COMMENT '0 = customer enters amount',
  `currency`          VARCHAR(10)   NOT NULL DEFAULT 'XRP' COMMENT 'BTC/ETH/XRP',
  `receiving_address` VARCHAR(300)  NOT NULL,
  `type`              ENUM('one_time','reusable','recurring') NOT NULL DEFAULT 'reusable',
  `max_uses`          INT UNSIGNED  NULL COMMENT 'NULL = unlimited',
  `use_count`         INT UNSIGNED  NOT NULL DEFAULT 0,
  `expires_at`        DATETIME      NULL,
  `status`            ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at`        DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`id`) ON DELETE CASCADE,
  INDEX `idx_token`  (`token`),
  INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Email delivery log (invoices sent via payment links)
CREATE TABLE IF NOT EXISTS `email_logs` (
  `id`              INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
  `merchant_id`     INT UNSIGNED  NOT NULL,
  `type`            VARCHAR(50)   NOT NULL COMMENT 'invoice / settlement_notice / etc',
  `to_email`        VARCHAR(255)  NOT NULL,
  `to_name`         VARCHAR(200)  NULL,
  `subject`         VARCHAR(400)  NOT NULL,
  `body_html`       MEDIUMTEXT    NULL,
  `payment_link_id` INT UNSIGNED  NULL,
  `status`          ENUM('sent','failed') NOT NULL DEFAULT 'sent',
  `error_message`   TEXT          NULL,
  `created_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`merchant_id`)     REFERENCES `merchants`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`payment_link_id`) REFERENCES `payment_links`(`id`) ON DELETE SET NULL,
  INDEX `idx_merchant` (`merchant_id`),
  INDEX `idx_type`     (`type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- Agent (distributor) table — multi-level affiliate structure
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

-- Add FK for merchants.agent_id now that agents table exists
ALTER TABLE `merchants`
  ADD CONSTRAINT `fk_merchants_agent` FOREIGN KEY (`agent_id`) REFERENCES `agents`(`id`) ON DELETE SET NULL;

-- Junction table linking merchants to their introducing agent
CREATE TABLE IF NOT EXISTS `agent_merchants` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `agent_id`   INT UNSIGNED NOT NULL,
  `merchant_id` INT UNSIGNED NOT NULL,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`agent_id`)   REFERENCES `agents`(`id`)   ON DELETE CASCADE,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `uq_agent_merchant` (`agent_id`, `merchant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One-time reward per device sold to a merchant introduced by this agent
CREATE TABLE IF NOT EXISTS `agent_terminal_rewards` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `agent_id`    INT UNSIGNED  NOT NULL,
  `device_id`   INT UNSIGNED  NOT NULL,
  `merchant_id` INT UNSIGNED  NOT NULL,
  `amount`      DECIMAL(14,0) NOT NULL COMMENT 'JPY reward amount',
  `status`      ENUM('pending','paid','cancelled') NOT NULL DEFAULT 'pending',
  `paid_at`     DATETIME      NULL,
  `created_at`  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`agent_id`)   REFERENCES `agents`(`id`)   ON DELETE CASCADE,
  FOREIGN KEY (`device_id`)  REFERENCES `devices`(`id`)  ON DELETE CASCADE,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `uq_device_agent` (`device_id`, `agent_id`),
  INDEX `idx_agent_status` (`agent_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Recurring monthly commission per merchant (% of monthly JPY volume)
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
  FOREIGN KEY (`agent_id`)   REFERENCES `agents`(`id`)   ON DELETE CASCADE,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `uq_agent_merchant_month` (`agent_id`, `merchant_id`, `year_month`),
  INDEX `idx_agent_month` (`agent_id`, `year_month`),
  INDEX `idx_status`      (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Reward for introducing a new agent (% of their admission fee)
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
-- Settlement invoices (operator fee billing)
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
  `notified_at`    DATETIME      NULL,
  `paid_at`        DATETIME      NULL,
  `due_date`       DATE          NULL,
  `memo`           TEXT          NULL,
  `created_at`     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`id`),
  INDEX `idx_merchant_period` (`merchant_id`, `billing_period`),
  INDEX `idx_status`          (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- Settlement receipts (payment records against an invoice)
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
-- システム設定テーブル
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `settings` (
  `key`        VARCHAR(100)  NOT NULL PRIMARY KEY,
  `value`      TEXT          NULL,
  `updated_at` DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- デフォルト設定
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES
  ('app_name',               'MinaPay Crypto'),
  ('app_url',                'https://minapay-crypto.com'),
  ('admin_url',              'https://admin.minapay-crypto.com'),
  ('timezone',               'Asia/Tokyo'),
  ('default_fee_percent',    '6.50'),
  ('rate_markup_percent',    '1.00'),
  ('payment_timeout_minutes','15'),
  ('min_payment_jpy',        '100'),
  ('supported_currencies',   'BTC,ETH,XRP'),  -- USDT excluded per Japanese regulations
  ('coingecko_api_key',      ''),
  ('notify_email',           ''),
  ('notify_on_fail',         '1'),
  ('notify_on_rate_spike',   '1'),
  ('notify_daily_report',    '0'),
  ('notify_new_merchant',    '1');

-- ─────────────────────────────────────────────
-- Cached exchange rates (refreshed by admin rate page / cron)
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `rates` (
  `currency`   VARCHAR(20)      NOT NULL PRIMARY KEY,
  `rate_jpy`   DECIMAL(18,4)    NOT NULL,
  `source`     VARCHAR(50)      NULL COMMENT 'CoinGecko, Binance, Kraken, avg',
  `fetched_at` DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_fetched_at` (`fetched_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- APK release history (POS terminal app distribution)
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `apk_releases` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `filename`    VARCHAR(255)  NOT NULL,
  `version`     VARCHAR(50)   NOT NULL,
  `file_size`   INT UNSIGNED  NOT NULL DEFAULT 0,
  `note`        TEXT          NULL,
  `download_url` VARCHAR(500) NOT NULL,
  `uploaded_by` INT UNSIGNED  NULL COMMENT 'admin id who uploaded',
  `uploaded_at` DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`uploaded_by`) REFERENCES `admins`(`id`) ON DELETE SET NULL,
  INDEX `idx_uploaded_at` (`uploaded_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- Merchant portal password reset tokens
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `merchant_password_resets` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `email`      VARCHAR(255) NOT NULL,
  `token`      VARCHAR(100) NOT NULL,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `used_at`    DATETIME     NULL,
  INDEX `idx_token`      (`token`),
  INDEX `idx_email`      (`email`),
  INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- Merchant change requests (v8)
-- Profile field changes submitted by merchants; admin approves before applying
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
  FOREIGN KEY (`reviewed_by`) REFERENCES `admins`(`id`) ON DELETE SET NULL,
  INDEX `idx_merchant_status` (`merchant_id`, `status`),
  INDEX `idx_requested_at`    (`requested_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- Merchant invoices (v8)
-- Merchants create invoices and send payment links to customers
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `merchant_invoices` (
  `id`              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `merchant_id`     INT UNSIGNED NOT NULL,
  `invoice_no`      VARCHAR(30)  NOT NULL UNIQUE COMMENT 'INV-M001-20261205-001 format',
  `customer_name`   VARCHAR(200) NULL,
  `customer_email`  VARCHAR(255) NULL,
  `description`     TEXT         NULL,
  `amount_jpy`      DECIMAL(12,0) NOT NULL,
  `currency`        VARCHAR(10)  NULL COMMENT 'Pre-selected crypto; NULL = customer chooses',
  `payment_link_id` INT UNSIGNED NULL,
  `status`          ENUM('draft','sent','paid','expired','cancelled') NOT NULL DEFAULT 'draft',
  `due_date`        DATE         NULL,
  `paid_at`         DATETIME     NULL,
  `payment_id`      INT UNSIGNED NULL,
  `email_sent_at`   DATETIME     NULL,
  `note`            TEXT         NULL,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`merchant_id`)     REFERENCES `merchants`(`id`)      ON DELETE CASCADE,
  FOREIGN KEY (`payment_link_id`) REFERENCES `payment_links`(`id`)  ON DELETE SET NULL,
  INDEX `idx_merchant_status` (`merchant_id`, `status`),
  INDEX `idx_created_at`      (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- Merchant embed configs (v8)
-- HTML embed button/widget settings per merchant
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `merchant_embed_configs` (
  `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `merchant_id`  INT UNSIGNED NOT NULL,
  `name`         VARCHAR(100) NOT NULL,
  `amount_jpy`   DECIMAL(12,0) NULL,
  `currency`     VARCHAR(10)  NULL,
  `button_label` VARCHAR(100) NOT NULL DEFAULT '暗号資産で支払う',
  `button_color` VARCHAR(7)   NOT NULL DEFAULT '#c0392b',
  `mode`         ENUM('redirect','modal') NOT NULL DEFAULT 'modal',
  `success_url`  VARCHAR(500) NULL,
  `cancel_url`   VARCHAR(500) NULL,
  `embed_key`    VARCHAR(64)  NOT NULL UNIQUE,
  `active`       TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`id`) ON DELETE CASCADE,
  INDEX `idx_merchant_active` (`merchant_id`, `active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;
