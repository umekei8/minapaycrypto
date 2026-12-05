-- v8: Merchant portal feature additions
-- - Payment confirmation mode per merchant
-- - Invoice payments (merchant creates invoices for customers)
-- - HTML embed tag settings
-- - Merchant-side device visibility
-- - Merchant change requests (profile change approval flow)

-- Payment mode: speed / normal / security
ALTER TABLE `merchants`
  ADD COLUMN `payment_mode` ENUM('speed','normal','security') NOT NULL DEFAULT 'normal'
    COMMENT 'speed=unconfirmed, normal=1 confirmation, security=finality confirmations'
    AFTER `fee_percent`;

-- Pending confirmation count for in-flight payments (shown to customer when awaiting)
-- (stored on payments table already via confirmations column — no new column needed)

-- Invoice payments created by merchants (send payment link via invoice)
CREATE TABLE IF NOT EXISTS `merchant_invoices` (
  `id`              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `merchant_id`     INT UNSIGNED NOT NULL,
  `invoice_no`      VARCHAR(30)  NOT NULL UNIQUE COMMENT 'INV-M001-20261205-001 format',
  `customer_name`   VARCHAR(200) NULL,
  `customer_email`  VARCHAR(255) NULL,
  `description`     TEXT         NULL COMMENT 'Invoice line items / description',
  `amount_jpy`      DECIMAL(12,0) NOT NULL,
  `currency`        VARCHAR(10)  NULL COMMENT 'Crypto currency code if pre-selected, NULL = customer chooses',
  `payment_link_id` INT UNSIGNED NULL COMMENT 'FK to payment_links once created',
  `status`          ENUM('draft','sent','paid','expired','cancelled') NOT NULL DEFAULT 'draft',
  `due_date`        DATE         NULL,
  `paid_at`         DATETIME     NULL,
  `payment_id`      INT UNSIGNED NULL COMMENT 'FK to payments once paid',
  `email_sent_at`   DATETIME     NULL,
  `note`            TEXT         NULL,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`payment_link_id`) REFERENCES `payment_links`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- HTML embed configurations (merchant can generate embed snippet)
CREATE TABLE IF NOT EXISTS `merchant_embed_configs` (
  `id`              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `merchant_id`     INT UNSIGNED NOT NULL,
  `name`            VARCHAR(100) NOT NULL COMMENT 'Config name (e.g. "Shop checkout button")',
  `amount_jpy`      DECIMAL(12,0) NULL COMMENT 'Fixed amount, NULL = customer enters',
  `currency`        VARCHAR(10)  NULL COMMENT 'Pre-selected currency, NULL = customer chooses',
  `button_label`    VARCHAR(100) NOT NULL DEFAULT '暗号資産で支払う',
  `button_color`    VARCHAR(7)   NOT NULL DEFAULT '#c0392b',
  `mode`            ENUM('redirect','modal') NOT NULL DEFAULT 'modal',
  `success_url`     VARCHAR(500) NULL,
  `cancel_url`      VARCHAR(500) NULL,
  `embed_key`       VARCHAR(64)  NOT NULL UNIQUE COMMENT 'Public key for embed widget',
  `active`          TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Profile change requests (merchants submit changes; admin approves before applying)
CREATE TABLE IF NOT EXISTS `merchant_change_requests` (
  `id`              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `merchant_id`     INT UNSIGNED NOT NULL,
  `field_name`      VARCHAR(100) NOT NULL COMMENT 'Column name being changed',
  `old_value`       TEXT         NULL,
  `new_value`       TEXT         NULL,
  `status`          ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `requested_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `reviewed_by`     INT UNSIGNED NULL,
  `reviewed_at`     DATETIME     NULL,
  `review_note`     TEXT         NULL,
  FOREIGN KEY (`merchant_id`) REFERENCES `merchants`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
