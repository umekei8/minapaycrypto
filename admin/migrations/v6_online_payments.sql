-- migrate_v6: Online payments, payment links, recurring billing
-- Run via System > DB Migrate in admin

-- ── 1. payments テーブルに origin カラム追加（terminal / online / api） ──
ALTER TABLE `payments`
  ADD COLUMN IF NOT EXISTS `origin` ENUM('terminal','online','api') NOT NULL DEFAULT 'terminal' AFTER `device_id`,
  ADD COLUMN IF NOT EXISTS `payment_link_id` INT NULL AFTER `origin`,
  ADD COLUMN IF NOT EXISTS `customer_name` VARCHAR(200) NULL AFTER `payment_link_id`,
  ADD COLUMN IF NOT EXISTS `customer_email` VARCHAR(255) NULL AFTER `customer_name`,
  ADD COLUMN IF NOT EXISTS `customer_memo` VARCHAR(500) NULL AFTER `customer_email`;

-- ── 2. payment_links テーブル（オンライン決済リンク） ──────────────────
CREATE TABLE IF NOT EXISTS `payment_links` (
  `id`                INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `merchant_id`       INT            NOT NULL,
  `token`             VARCHAR(64)    NOT NULL UNIQUE COMMENT 'URL token /pay/{token}',
  `title`             VARCHAR(200)   NOT NULL COMMENT 'Invoice title shown to customer',
  `description`       TEXT           NULL,
  `amount_jpy`        INT            NOT NULL DEFAULT 0 COMMENT '0 = customer enters amount',
  `currency`          VARCHAR(10)    NOT NULL DEFAULT 'XRP' COMMENT 'BTC|ETH|XRP',
  `receiving_address` VARCHAR(200)   NOT NULL,
  `network`           VARCHAR(30)    NULL,
  `type`              ENUM('one_time','reusable','recurring') NOT NULL DEFAULT 'one_time',
  `max_uses`          INT            NULL COMMENT 'NULL = unlimited',
  `use_count`         INT            NOT NULL DEFAULT 0,
  `expires_at`        DATETIME       NULL,
  `status`            ENUM('active','inactive','expired') NOT NULL DEFAULT 'active',
  `memo`              TEXT           NULL,
  `created_at`        DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_merchant` (`merchant_id`),
  KEY `idx_token` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── 3. recurring_billings テーブル（定期請求） ────────────────────────
CREATE TABLE IF NOT EXISTS `recurring_billings` (
  `id`                INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `merchant_id`       INT            NOT NULL,
  `payment_link_id`   INT UNSIGNED   NOT NULL,
  `customer_name`     VARCHAR(200)   NOT NULL,
  `customer_email`    VARCHAR(255)   NOT NULL,
  `amount_jpy`        INT            NOT NULL,
  `currency`          VARCHAR(10)    NOT NULL DEFAULT 'XRP',
  `cycle`             ENUM('weekly','monthly','yearly') NOT NULL DEFAULT 'monthly',
  `next_billing_at`   DATETIME       NOT NULL,
  `last_billed_at`    DATETIME       NULL,
  `status`            ENUM('active','paused','cancelled') NOT NULL DEFAULT 'active',
  `memo`              TEXT           NULL,
  `created_at`        DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_merchant` (`merchant_id`),
  KEY `idx_next_billing` (`next_billing_at`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── 4. email_logs テーブル（メール送信履歴） ─────────────────────────
CREATE TABLE IF NOT EXISTS `email_logs` (
  `id`              INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `merchant_id`     INT            NOT NULL,
  `type`            ENUM('invoice','recurring','manual') NOT NULL DEFAULT 'manual',
  `to_email`        VARCHAR(255)   NOT NULL,
  `to_name`         VARCHAR(200)   NULL,
  `subject`         VARCHAR(500)   NOT NULL,
  `body_html`       TEXT           NULL,
  `payment_link_id` INT UNSIGNED   NULL,
  `status`          ENUM('sent','failed') NOT NULL DEFAULT 'sent',
  `error_message`   TEXT           NULL,
  `sent_at`         DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_merchant` (`merchant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── 5. merchants テーブルに online_payment_enabled カラム追加 ─────────
ALTER TABLE `merchants`
  ADD COLUMN IF NOT EXISTS `online_payment_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status`,
  ADD COLUMN IF NOT EXISTS `terminal_enabled` TINYINT(1) NOT NULL DEFAULT 1 AFTER `online_payment_enabled`,
  ADD COLUMN IF NOT EXISTS `api_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `terminal_enabled`;
