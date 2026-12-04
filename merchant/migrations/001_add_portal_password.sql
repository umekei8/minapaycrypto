-- Migration: Add portal_password column to merchants table
-- Run this once against the MinaPay database.
-- Adds a bcrypt-hashed password column for merchant portal login.

ALTER TABLE merchants
  ADD COLUMN IF NOT EXISTS portal_password VARCHAR(255) NULL
    COMMENT 'bcrypt hashed password for merchant portal login'
  AFTER email;

-- Optional: add a unique index on code column if not already present
-- ALTER TABLE merchants ADD UNIQUE INDEX idx_merchants_code (code);
