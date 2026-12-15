package com.minapay.pos.data

import com.google.gson.annotations.SerializedName

// Mirrors of the server's /terminal/v1 objects. Amounts in crypto are strings (exact decimals).

data class TerminalConfig(
    val terminal: TerminalInfo,
    val merchant: MerchantInfo,
    val mode: String,
    @SerializedName("platform_fee_payer") val platformFeePayer: String,
    val currencies: List<CurrencyInfo> = emptyList(),
) {
    /** Name on receipts and the customer display: the terminal's receipt name, else the store name. */
    val receiptStoreName: String get() = terminal.receiptName?.takeIf { it.isNotBlank() } ?: merchant.storeName
}

data class TerminalInfo(
    @SerializedName("device_no") val deviceNo: String,
    val serial: String,
    /** Store name for this terminal's receipts and customer display; null from older servers. */
    @SerializedName("receipt_name") val receiptName: String? = null,
)

data class MerchantInfo(
    val code: String,
    @SerializedName("store_name") val storeName: String,
    val address: String? = null,
    /** Printed under the address on receipts; null from older servers. */
    val phone: String? = null,
)

data class CurrencyInfo(
    val code: String,
    val name: String,
    val network: String?,
    val decimals: Int,
    @SerializedName("required_confirmations") val requiredConfirmations: Int,
    val wallet: WalletInfo?,
)

data class WalletInfo(val address: String, @SerializedName("destination_tag") val destinationTag: String? = null)

data class ActivateResponse(val token: String, val config: TerminalConfig)

data class Quote(
    @SerializedName("amount_jpy") val amountJpy: Long,
    @SerializedName("platform_fee") val platformFee: PlatformFee,
    @SerializedName("total_jpy") val totalJpy: Long,
    val currencies: Map<String, QuoteLine?> = emptyMap(),
)

data class QuoteLine(@SerializedName("rate_jpy") val rateJpy: String, @SerializedName("crypto_amount") val cryptoAmount: String)

data class PlatformFee(val payer: String, @SerializedName("amount_jpy") val amountJpy: Long)

data class Confirmations(val current: Int?, val required: Int?)

data class PayTo(
    val address: String,
    @SerializedName("destination_tag") val destinationTag: String? = null,
    val reference: String? = null,
)

data class ChainTx(
    @SerializedName("tx_hash") val txHash: String,
    val amount: String,
    val confirmations: Int?,
)

data class Payment(
    val id: String,
    val status: String,
    @SerializedName("amount_jpy") val amountJpy: Long,
    @SerializedName("total_jpy") val totalJpy: Long,
    val currency: String?,
    @SerializedName("crypto_amount") val cryptoAmount: String?,
    @SerializedName("rate_jpy") val rateJpy: String?,
    val network: String?,
    @SerializedName("pay_to") val payTo: PayTo?,
    @SerializedName("payment_uri") val paymentUri: String?,
    @SerializedName("received_amount") val receivedAmount: String?,
    val confirmations: Confirmations?,
    val mode: String?,
    @SerializedName("platform_fee") val platformFee: PlatformFee?,
    @SerializedName("expires_at") val expiresAt: String?,
    @SerializedName("detected_at") val detectedAt: String?,
    @SerializedName("confirmed_at") val confirmedAt: String?,
    val livemode: Boolean = true,
    val created: String?,
    val transactions: List<ChainTx>? = null,
) {
    val isAwaiting get() = status == "requires_currency" || status == "awaiting_payment"
    val isReceived get() = status == "detected"
    val isDone get() = status == "confirmed" || status == "overpaid"
    val isFinalFailure get() = status == "expired" || status == "canceled" || status == "failed"

    /** Amount still missing (underpaid), or null. */
    val shortfall: String? get() = diff()?.takeIf { it.signum() > 0 }?.toPlainString()

    /** Amount sent beyond the request (overpaid), or null. */
    val excess: String? get() = diff()?.negate()?.takeIf { it.signum() > 0 }?.toPlainString()

    private fun diff(): java.math.BigDecimal? {
        val asked = cryptoAmount?.toBigDecimalOrNull() ?: return null
        val got = receivedAmount?.toBigDecimalOrNull() ?: return null
        return asked.subtract(got).stripTrailingZeros()
    }
}

data class PaymentList(val data: List<Payment>, @SerializedName("has_more") val hasMore: Boolean)

data class HeartbeatResponse(val ok: Boolean, @SerializedName("server_time") val serverTime: String?)

data class AppUpdateResponse(val latest: AppRelease?)

data class AppRelease(
    @SerializedName("version_name") val versionName: String,
    @SerializedName("version_code") val versionCode: Long,
    val size: Long,
    val sha256: String,
    val notes: String?,
    @SerializedName("download_path") val downloadPath: String,
)
