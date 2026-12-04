-- Migration v7: Align settlement_invoices columns with SettlementController expectations
-- The original schema used volume_jpy/fee_total_jpy/fee_paid_jpy/payment_count,
-- but SettlementController uses total_sales_jpy/invoice_amount_jpy/tx_count/tts_rate_json.
-- Also adds 'unpaid' and 'overdue' to status ENUM.

ALTER TABLE `settlement_invoices`
  -- Rename volume_jpy -> total_sales_jpy (gross JPY sales volume for the period)
  CHANGE COLUMN `volume_jpy`    `total_sales_jpy`    DECIMAL(14,0) NOT NULL DEFAULT 0 COMMENT 'Total JPY transaction volume',
  -- Rename fee_total_jpy -> invoice_amount_jpy (operator fee billed to merchant)
  CHANGE COLUMN `fee_total_jpy` `invoice_amount_jpy` DECIMAL(14,0) NOT NULL DEFAULT 0 COMMENT 'Operator fee billed to merchant (JPY)',
  -- Rename fee_paid_jpy -> paid_amount_jpy
  CHANGE COLUMN `fee_paid_jpy`  `paid_amount_jpy`    DECIMAL(14,0) NOT NULL DEFAULT 0 COMMENT 'Amount received so far',
  -- Rename payment_count -> tx_count
  CHANGE COLUMN `payment_count` `tx_count`           INT UNSIGNED  NOT NULL DEFAULT 0,
  -- Add tts_rate_json column (JSON snapshot of TTS rates at invoice generation time)
  ADD COLUMN `tts_rate_json` JSON NULL AFTER `tts_rate_xrp`,
  -- Extend status ENUM to include 'unpaid' and 'overdue'
  MODIFY COLUMN `status` ENUM('pending','unpaid','notified','partial','paid','overdue','cancelled') NOT NULL DEFAULT 'unpaid';

-- Drop old individual TTS rate columns (now stored in tts_rate_json)
-- (kept for backward compatibility — comment out if old data must be preserved)
-- ALTER TABLE `settlement_invoices`
--   DROP COLUMN `tts_rate_btc`,
--   DROP COLUMN `tts_rate_eth`,
--   DROP COLUMN `tts_rate_xrp`;
