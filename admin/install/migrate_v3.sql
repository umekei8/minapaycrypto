-- MinaPay Crypto — migrate_v3.sql
-- Adds: viewer role to admins, operator wallet settings keys
-- Run via admin DB migration screen or phpMyAdmin

-- 1. Add viewer role to admins.role ENUM
ALTER TABLE `admins`
  MODIFY COLUMN `role` ENUM('super','admin','viewer') NOT NULL DEFAULT 'admin';

-- 2. Add wallet address settings keys for operator wallets
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES
  ('wallet_BTC_merchant', ''),
  ('wallet_BTC_operator', ''),
  ('wallet_BTC_network',  'mainnet'),
  ('wallet_ETH_merchant', ''),
  ('wallet_ETH_operator', ''),
  ('wallet_ETH_network',  'ERC-20 (mainnet)'),
  ('wallet_XRP_merchant', ''),
  ('wallet_XRP_operator', ''),
  ('wallet_XRP_network',  'XRPL mainnet');

-- 3. Settings key for migration history log
INSERT IGNORE INTO `settings` (`key`, `value`) VALUES ('migration_history', '');
