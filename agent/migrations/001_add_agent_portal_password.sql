-- Migration: Add portal login columns to agents table
-- Run once against the MinaPay database.

ALTER TABLE `agents`
  ADD COLUMN IF NOT EXISTS `portal_password`        VARCHAR(255) NULL
    COMMENT 'bcrypt hashed password for agent portal login'
    AFTER `email`,
  ADD COLUMN IF NOT EXISTS `reset_token`             VARCHAR(64)  NULL
    COMMENT 'password reset token (hex)'
    AFTER `portal_password`,
  ADD COLUMN IF NOT EXISTS `reset_token_expires_at`  DATETIME     NULL
    COMMENT 'expiry of reset_token'
    AFTER `reset_token`;
