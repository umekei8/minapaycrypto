-- MinaPay Crypto Admin — Migration v2.1
-- 既存DBへの差分適用（XSERVER MySQL）
-- ※ install.phpでインストール後にphpMyAdminで実行してください

SET NAMES utf8mb4;

-- ─────────────────────────────────────────────
-- merchants テーブルへの不足カラム追加
-- ─────────────────────────────────────────────
ALTER TABLE `merchants`
  ADD COLUMN IF NOT EXISTS `reviewed_by`     INT UNSIGNED  NULL COMMENT '審査者admin id' AFTER `status`,
  ADD COLUMN IF NOT EXISTS `reviewed_at`     DATETIME      NULL AFTER `reviewed_by`,
  ADD COLUMN IF NOT EXISTS `review_note`     TEXT          NULL COMMENT '審査メモ' AFTER `reviewed_at`,
  ADD COLUMN IF NOT EXISTS `portal_email`    VARCHAR(255)  NULL COMMENT '加盟店ログイン用メール' AFTER `api_token`,
  ADD COLUMN IF NOT EXISTS `portal_password` VARCHAR(255)  NULL COMMENT 'bcrypt' AFTER `portal_email`,
  ADD COLUMN IF NOT EXISTS `portal_enabled`  TINYINT(1)    NOT NULL DEFAULT 0 AFTER `portal_password`,
  ADD COLUMN IF NOT EXISTS `name_kana`       VARCHAR(200)  NULL COMMENT 'フリガナ' AFTER `name`,
  ADD COLUMN IF NOT EXISTS `representative`  VARCHAR(100)  NULL COMMENT '代表者名' AFTER `business_type`,
  ADD COLUMN IF NOT EXISTS `website`         VARCHAR(400)  NULL AFTER `address`,
  ADD COLUMN IF NOT EXISTS `business_category` VARCHAR(100) NULL COMMENT '業種' AFTER `website`,
  ADD COLUMN IF NOT EXISTS `contract_start`  DATE          NULL AFTER `fee_percent`,
  ADD COLUMN IF NOT EXISTS `contract_end`    DATE          NULL COMMENT 'NULLは無期限' AFTER `contract_start`,
  ADD COLUMN IF NOT EXISTS `memo`            TEXT          NULL AFTER `portal_enabled`;

-- ─────────────────────────────────────────────
-- devices テーブルへの supported_currencies 追加
-- （端末ごとに使用可能通貨を設定 → Android APPと連動）
-- ─────────────────────────────────────────────
ALTER TABLE `devices`
  ADD COLUMN IF NOT EXISTS `supported_currencies` VARCHAR(100) NOT NULL DEFAULT 'BTC,ETH,XRP'
    COMMENT '端末で使用可能な通貨（カンマ区切り）' AFTER `location`;

-- ─────────────────────────────────────────────
-- settings: USDT削除、BTC/ETH/XRPのみに変更
-- ─────────────────────────────────────────────
INSERT INTO `settings` (`key`, `value`)
  VALUES ('supported_currencies', 'BTC,ETH,XRP')
  ON DUPLICATE KEY UPDATE `value` = 'BTC,ETH,XRP';

-- ─────────────────────────────────────────────
-- wallets: currency の COMMENT を更新
-- （USDTは日本規制により取り扱い不可）
-- ─────────────────────────────────────────────
ALTER TABLE `wallets`
  MODIFY COLUMN `currency` VARCHAR(10) NOT NULL COMMENT 'BTC/ETH/XRP';

-- ─────────────────────────────────────────────
-- payments: currency の COMMENT を更新
-- ─────────────────────────────────────────────
ALTER TABLE `payments`
  MODIFY COLUMN `currency` VARCHAR(20) NOT NULL COMMENT 'BTC/ETH/XRP';

SELECT 'Migration v2.1 complete' AS result;
