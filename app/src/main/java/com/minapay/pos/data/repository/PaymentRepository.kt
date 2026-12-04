package com.minapay.pos.data.repository

import android.util.Log
import com.minapay.pos.data.api.AdminApiClient
import com.minapay.pos.data.api.CoinGeckoClient
import com.minapay.pos.data.db.MinaPayDatabase
import com.minapay.pos.data.db.PaymentEntity
import com.minapay.pos.data.model.*
import com.minapay.pos.domain.calculator.*
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.map
import kotlinx.coroutines.withContext
import java.math.BigDecimal
import java.text.SimpleDateFormat
import java.util.*

private const val TAG = "PaymentRepo"

class PaymentRepository(private val db: MinaPayDatabase) {
    private val dao = db.paymentDao()

    suspend fun fetchRates(): Map<CryptoCurrency, BigDecimal> {
        val rates = CoinGeckoClient.fetchJpyRates()

        if (rates.isEmpty()) {
            // Both API sources failed — surface the error so the caller can handle it
            throw Exception("レート取得失敗: ネットワーク接続を確認してください")
        }

        // Treat a missing individual currency as an error too
        fun require(key: String, currency: String): BigDecimal =
            rates[key] ?: throw Exception("${currency}のレート取得に失敗しました")

        return mapOf(
            CryptoCurrency.BTC  to require("bitcoin",  "BTC"),
            CryptoCurrency.ETH  to require("ethereum", "ETH"),
            CryptoCurrency.SOL  to require("solana",   "SOL"),
            CryptoCurrency.XRP  to require("ripple",   "XRP"),
            CryptoCurrency.JPYC to BigDecimal("1")
        )
    }

    suspend fun createPayment(
        fiatAmount: Int,
        currency: CryptoCurrency,
        config: DemoConfig,
        rateJpy: BigDecimal,
        isDemoMode: Boolean = false
    ): Payment {
        val router      = WalletRouter(config)
        // Apply the configured rate-markup percentage
        val adjusted = RateCalculator.adjustedRate(rateJpy, config.rateMarkupPercent)
        // Decimal places per currency: XRP = 6 (drops), all others = 8
        val scale    = when (currency) {
            CryptoCurrency.XRP -> 6
            CryptoCurrency.BTC -> 8
            else               -> 8
        }
        val cryptoAmt = RateCalculator.cryptoAmount(fiatAmount, adjusted, config.feePercent, scale)
        // Compute the operator fee and merchant net amount
        val fee         = FeeCalculator.calculate(fiatAmount, config.feePercent)
        val wallet      = router.getMerchantWallet(currency)
        val paymentId   = "PAY-${SimpleDateFormat("yyyyMMdd",Locale.getDefault()).format(Date())}-${(System.currentTimeMillis()%1000000).toString().padStart(6,'0')}"
        val qr          = router.buildQrPayload(currency, wallet, cryptoAmt, paymentId, config.xrpDestinationTag)

        val payment = Payment(
            paymentId=paymentId, merchantId=config.merchantId, terminalId=config.terminalId,
            fiatAmount=fiatAmount, cryptoCurrency=currency, cryptoAmount=cryptoAmt,
            rateJpy=rateJpy, adjustedRateJpy=adjusted,
            rateMarkupPercent=config.rateMarkupPercent, feePercent=config.feePercent,
            merchantAmountJpy=fee.merchantNetJpy, operatorFeeJpy=fee.operatorFeeJpy,
            merchantWallet=wallet, operatorWallet=router.getOperatorWallet(currency),
            xrpDestinationTag=config.xrpDestinationTag,
            qrPayload=qr, status=PaymentStatus.WAITING_PAYMENT,
            expiresAt=System.currentTimeMillis()+config.paymentTimeoutMinutes*60_000L
        )
        dao.insert(payment.toEntity())

        // Notify Admin server (best-effort, non-blocking IO on IO dispatcher)
        if (config.apiBaseUrl.isNotBlank() && config.terminalApiKey.isNotBlank()) {
            withContext(Dispatchers.IO) {
                try {
                    AdminApiClient.notifyPaymentCreated(
                        baseUrl          = config.apiBaseUrl,
                        apiKey           = config.terminalApiKey,
                        paymentCode      = paymentId,
                        currency         = currency.name,
                        amountJpy        = fiatAmount,
                        amountCrypto     = cryptoAmt.toPlainString(),
                        rateJpy          = rateJpy.toPlainString(),
                        receivingAddress = wallet,
                        expiresAtMs      = payment.expiresAt,
                        feePercent       = config.feePercent
                    )
                } catch (e: Exception) {
                    Log.w(TAG, "Admin notify create failed (non-critical): ${e.message}")
                }
            }
        }

        return payment
    }

    suspend fun detectPayment(id: String, tx: String, confirms: Int) =
        dao.detect(id, PaymentStatus.DETECTED.name, tx, confirms, System.currentTimeMillis())

    suspend fun confirmPayment(id: String, tx: String, confirms: Int, demo: Boolean) =
        dao.confirm(id, PaymentStatus.CONFIRMED.name, tx, confirms, System.currentTimeMillis(), demo)

    /**
     * Confirm payment and notify the Admin server.
     * [config] is optional — if null or the API key is blank, skips the Admin call.
     */
    suspend fun confirmPaymentWithNotify(
        id: String, tx: String, confirms: Int, demo: Boolean,
        config: DemoConfig? = null
    ) {
        dao.confirm(id, PaymentStatus.CONFIRMED.name, tx, confirms, System.currentTimeMillis(), demo)
        config?.let { c ->
            if (c.apiBaseUrl.isNotBlank() && c.terminalApiKey.isNotBlank()) {
                withContext(Dispatchers.IO) {
                    try {
                        AdminApiClient.notifyPaymentUpdate(
                            baseUrl      = c.apiBaseUrl,
                            apiKey       = c.terminalApiKey,
                            paymentCode  = id,
                            status       = "confirmed",
                            txHash       = tx,
                            confirmations = confirms,
                            memo         = if (demo) "demo_confirmed" else ""
                        )
                    } catch (e: Exception) {
                        Log.w(TAG, "Admin notify confirm failed (non-critical): ${e.message}")
                    }
                }
            }
        }
    }

    /**
     * Notify the Admin server that a payment expired without confirmation.
     * Best-effort: failures are logged but not thrown.
     */
    suspend fun notifyExpired(paymentId: String, config: DemoConfig) {
        withContext(Dispatchers.IO) {
            AdminApiClient.notifyPaymentUpdate(
                baseUrl     = config.apiBaseUrl,
                apiKey      = config.terminalApiKey,
                paymentCode = paymentId,
                status      = "expired"
            )
        }
    }

    suspend fun cancelPayment(id: String, memo: String?) =
        dao.cancel(id, System.currentTimeMillis(), memo)

    suspend fun expireOldPayments() = dao.expireOld(System.currentTimeMillis())

    // Previously-seen TX hashes — used to exclude them from new payment monitoring
    suspend fun getUsedTxHashes(): Set<String> =
        dao.getUsedTxHashes().toSet()

    fun getPaymentsFlow(terminalId: String): Flow<List<Payment>> =
        dao.getAllFlow(terminalId).map { it.map { e -> e.toPayment() } }

    suspend fun getPayment(id: String): Payment? = dao.getById(id)?.toPayment()
}

fun Payment.toEntity() = PaymentEntity(
    paymentId=paymentId, merchantId=merchantId, terminalId=terminalId,
    fiatAmount=fiatAmount, cryptoCurrency=cryptoCurrency.name,
    cryptoAmount=cryptoAmount.toPlainString(), rateJpy=rateJpy.toPlainString(),
    adjustedRateJpy=adjustedRateJpy.toPlainString(),
    rateMarkupPercent=rateMarkupPercent, feePercent=feePercent,
    merchantAmountJpy=merchantAmountJpy, operatorFeeJpy=operatorFeeJpy,
    merchantWallet=merchantWallet, operatorWallet=operatorWallet,
    xrpDestinationTag=xrpDestinationTag, qrPayload=qrPayload,
    status=status.name, txHash=txHash, confirmations=confirmations,
    isDemoConfirmed=isDemoConfirmed, expiresAt=expiresAt,
    detectedAt=detectedAt, confirmedAt=confirmedAt,
    cancelledAt=cancelledAt, cancelMemo=cancelMemo, createdAt=createdAt
)

fun PaymentEntity.toPayment() = Payment(
    paymentId=paymentId, merchantId=merchantId, terminalId=terminalId,
    fiatAmount=fiatAmount, cryptoCurrency=CryptoCurrency.valueOf(cryptoCurrency),
    cryptoAmount=BigDecimal(cryptoAmount), rateJpy=BigDecimal(rateJpy),
    adjustedRateJpy=BigDecimal(adjustedRateJpy),
    rateMarkupPercent=rateMarkupPercent, feePercent=feePercent,
    merchantAmountJpy=merchantAmountJpy, operatorFeeJpy=operatorFeeJpy,
    merchantWallet=merchantWallet, operatorWallet=operatorWallet,
    xrpDestinationTag=xrpDestinationTag, qrPayload=qrPayload,
    status=PaymentStatus.valueOf(status), txHash=txHash, confirmations=confirmations,
    isDemoConfirmed=isDemoConfirmed, expiresAt=expiresAt,
    detectedAt=detectedAt, confirmedAt=confirmedAt,
    cancelledAt=cancelledAt, cancelMemo=cancelMemo, createdAt=createdAt
)
