package com.minapay.pos.data.model

import java.math.BigDecimal

enum class PaymentStatus {
    CREATED, WAITING_PAYMENT, DETECTED, CONFIRMED, EXPIRED, CANCELLED, FAILED
}

/**
 * Confirmation mode: determines when a payment is marked CONFIRMED.
 *
 * ZERO_CONF    — Marked complete as soon as a matching TX is detected in mempool/ledger
 *                (fastest; highest risk of double-spend on reorg-capable chains)
 * ONE_CONF     — Waits for the first block confirmation (default; balanced)
 * IRREVERSIBLE — Waits for chain-defined irreversibility:
 *                BTC=6 confs, ETH=12 confs (post-merge finality), XRP=1 (inherently final),
 *                SOL=32 slots (finalized)
 */
enum class ConfirmationMode(val displayName: String, val description: String) {
    ZERO_CONF(
        displayName = "即時（ゼロ確認）",
        description = "送信検知直後に決済完了。最速だが二重払いリスクあり（BTC等）"
    ),
    ONE_CONF(
        displayName = "1ブロック確認",
        description = "最初のブロック承認で完了。速度とセキュリティのバランス型"
    ),
    IRREVERSIBLE(
        displayName = "不可逆確認",
        description = "BTC:6件、ETH:12件（Finality）、XRP:1件、SOL:32slot。最高安全性"
    );

    companion object {
        fun fromString(value: String): ConfirmationMode =
            entries.firstOrNull { it.name == value } ?: ONE_CONF
    }
}

// Updated currency list: USDT removed, BTC/ETH/SOL/XRP/JPYC
enum class CryptoCurrency(
    val displayName: String,
    val symbol: String,
    val network: String
) {
    BTC  ("Bitcoin",  "BTC",  "Bitcoin"),
    ETH  ("Ethereum", "ETH",  "Ethereum"),
    SOL  ("Solana",   "SOL",  "Solana"),
    XRP  ("Ripple",   "XRP",  "XRP Ledger"),
    JPYC ("JPYC",     "JPYC", "Ethereum")
}

data class Payment(
    val paymentId: String,
    val merchantId: String,
    val terminalId: String,
    val fiatAmount: Int,
    val cryptoCurrency: CryptoCurrency,
    val cryptoAmount: BigDecimal,
    val rateJpy: BigDecimal,
    val adjustedRateJpy: BigDecimal,
    val rateMarkupPercent: Double,
    val feePercent: Double,
    val merchantAmountJpy: Int,
    val operatorFeeJpy: Int,
    val merchantWallet: String,
    val operatorWallet: String,
    val xrpDestinationTag: String = "",
    val qrPayload: String,
    var status: PaymentStatus,
    var txHash: String? = null,
    var confirmations: Int = 0,
    var isDemoConfirmed: Boolean = false,
    val expiresAt: Long,
    var detectedAt: Long? = null,
    var confirmedAt: Long? = null,
    var cancelledAt: Long? = null,
    var cancelMemo: String? = null,
    val createdAt: Long = System.currentTimeMillis()
)

data class FeeResult(val merchantNetJpy: Int, val operatorFeeJpy: Int)
