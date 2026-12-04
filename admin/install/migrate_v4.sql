-- MinaPay Crypto — migrate_v4.sql
-- Adds: apk_releases table for APK distribution, password_resets table for merchant portal
-- Run via admin DB migration screen or phpMyAdmin

SET NAMES utf8mb4;

-- ─────────────────────────────────────────────
-- APK配布履歴テーブル
-- ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `apk_releases` (
  `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `filename`     VARCHAR(255)  NOT NULL,
  `version`      VARCHAR(50)   NOT NULL,
  `file_size`    INT UNSIGNED  NOT NULL DEFAULT 0,
  `note`         TEXT          NULL,
  `download_url` VARCHAR(500)  NOT NULL,
  `uploaded_by`  INT UNSIGNED  NULL COMMENT 'admin id who uploaded',
  `uploaded_at`  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`uploaded_by`) REFERENCES `admins`(`id`) ON DELETE SET NULL,
  INDEX `idx_uploaded_at` (`uploaded_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ─────────────────────────────────────────────
-- 加盟店ポータル パスワードリセットトークンテーブル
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
-- agents: 追加設定フィールド
-- ─────────────────────────────────────────────
ALTER TABLE `agents`
  ADD COLUMN IF NOT EXISTS `line_id`       VARCHAR(100) NULL COMMENT 'LINE ID (contact)' AFTER `phone`,
  ADD COLUMN IF NOT EXISTS `bank_name`     VARCHAR(100) NULL COMMENT '振込先銀行名' AFTER `line_id`,
  ADD COLUMN IF NOT EXISTS `bank_branch`   VARCHAR(100) NULL COMMENT '支店名' AFTER `bank_name`,
  ADD COLUMN IF NOT EXISTS `bank_account`  VARCHAR(50)  NULL COMMENT '口座番号' AFTER `bank_branch`,
  ADD COLUMN IF NOT EXISTS `bank_holder`   VARCHAR(100) NULL COMMENT '口座名義' AFTER `bank_account`;

SELECT 'Migration v4 complete' AS result;
