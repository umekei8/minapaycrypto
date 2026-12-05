-- Migration v9: Extend agents table with full profile fields
-- Adds columns that the agent registration/edit form already exposes in the UI.
-- All statements are idempotent (ADD COLUMN IF NOT EXISTS).

SET NAMES utf8mb4;

ALTER TABLE `agents`
  ADD COLUMN IF NOT EXISTS `name_kana`           VARCHAR(200)                        NULL COMMENT 'Furigana / phonetic reading'          AFTER `name`,
  ADD COLUMN IF NOT EXISTS `business_type`       ENUM('individual','corporation')    NOT NULL DEFAULT 'corporation' COMMENT 'Entity type' AFTER `name_kana`,
  ADD COLUMN IF NOT EXISTS `company`             VARCHAR(200)                        NULL COMMENT 'Short name / alias'                   AFTER `business_type`,
  ADD COLUMN IF NOT EXISTS `corporation_number`  VARCHAR(13)                         NULL COMMENT '13-digit corporate number'            AFTER `company`,
  ADD COLUMN IF NOT EXISTS `representative_name` VARCHAR(100)                        NULL COMMENT 'Representative / agent owner name'    AFTER `corporation_number`,
  ADD COLUMN IF NOT EXISTS `representative_kana` VARCHAR(100)                        NULL COMMENT 'Representative furigana'              AFTER `representative_name`,
  ADD COLUMN IF NOT EXISTS `zip_code`            VARCHAR(10)                         NULL COMMENT 'Postal code'                          AFTER `representative_kana`,
  ADD COLUMN IF NOT EXISTS `industry`            VARCHAR(100)                        NULL COMMENT 'Business industry category'           AFTER `zip_code`,
  ADD COLUMN IF NOT EXISTS `address`             VARCHAR(400)                        NULL COMMENT 'Business address'                     AFTER `industry`,
  ADD COLUMN IF NOT EXISTS `website`             VARCHAR(400)                        NULL COMMENT 'Company website URL'                  AFTER `address`,
  ADD COLUMN IF NOT EXISTS `contact_name`        VARCHAR(100)                        NULL COMMENT 'Contact person name'                  AFTER `website`,
  ADD COLUMN IF NOT EXISTS `contact_kana`        VARCHAR(100)                        NULL COMMENT 'Contact person furigana'              AFTER `contact_name`,
  ADD COLUMN IF NOT EXISTS `contact_phone`       VARCHAR(50)                         NULL COMMENT 'Contact person phone number'          AFTER `contact_kana`,
  ADD COLUMN IF NOT EXISTS `contact_email`       VARCHAR(255)                        NULL COMMENT 'Contact person email address'         AFTER `contact_phone`;
