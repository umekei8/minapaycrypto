package com.minapay.pos.domain.payment

import android.util.Log
import com.minapay.pos.data.api.*
import com.minapay.pos.data.model.*
import kotlinx.coroutines.*
import kotlinx.coroutines.channels.ProducerScope
import kotlinx.coroutines.channels.awaitClose
import kotlinx.coroutines.flow.*
import java.math.BigDecimal

private const val TAG = "PaymentMonitor"

data class MonitorEvent(
    val status: PaymentStatus,
    val txHash: String? = null,
    val confirmations: Int = 0,
    val receivedAmount: BigDecimal = BigDecimal.ZERO,
    val isDemoConfirmed: Boolean = false,
    val alert: PaymentAlert = PaymentAlert.NONE
)

enum class PaymentAlert { NONE, AMOUNT_SHORTAGE, AMOUNT_EXCESS, DUPLICATE_PAYMENT }

/**
 * Required confirmations per currency × ConfirmationMode.
 *
 * ZERO_CONF    = 0 (detect in mempool / ledger; complete immediately on DETECTED)
 * ONE_CONF     = 1 (first block; default)
 * IRREVERSIBLE = chain-specific deep finality
 *   BTC  → 6   (commonly accepted as practically irreversible)
 *   ETH  → 12  (post-merge: 2 epochs ≈ 12 slots for finality)
 *   XRP  → 1   (XRPL consensus is inherently final on validated=true)
 *   SOL  → 32  (confirmed → finalized typically ~32 slots)
 *   JPYC → 12  (ERC-20 on Ethereum; same as ETH)
 */
private fun requiredConfirmations(currency: CryptoCurrency, mode: ConfirmationMode): Int =
    when (mode) {
        ConfirmationMode.ZERO_CONF    -> 0
        ConfirmationMode.ONE_CONF     -> 1
        ConfirmationMode.IRREVERSIBLE -> when (currency) {
            CryptoCurrency.BTC  -> 6
            CryptoCurrency.ETH  -> 12
            CryptoCurrency.XRP  -> 1   // XRPL finality is immediate on validated ledger
            CryptoCurrency.SOL  -> 32
            CryptoCurrency.JPYC -> 12
        }
    }

interface PaymentMonitor {
    fun startMonitoring(
        payment: Payment,
        usedTxHashes: Set<String> = emptySet(),
        confirmationMode: ConfirmationMode = ConfirmationMode.ONE_CONF
    ): Flow<MonitorEvent>
    fun stopMonitoring()
}

// ── Demo ─────────────────────────────────────────────────────────────────────
class DemoPaymentMonitor : PaymentMonitor {
    private val trigger = MutableSharedFlow<Unit>(extraBufferCapacity = 1)

    fun triggerManualConfirm() { trigger.tryEmit(Unit) }

    override fun startMonitoring(
        payment: Payment,
        usedTxHashes: Set<String>,
        confirmationMode: ConfirmationMode
    ): Flow<MonitorEvent> =
        trigger.map {
            MonitorEvent(
                status          = PaymentStatus.CONFIRMED,
                txHash          = "DEMO_TX_${System.currentTimeMillis()}",
                confirmations   = 1,
                receivedAmount  = payment.cryptoAmount,
                isDemoConfirmed = true
            )
        }

    override fun stopMonitoring() {}
}

// ── Blockchain ────────────────────────────────────────────────────────────────
class BlockchainPaymentMonitor : PaymentMonitor {

    private var xrplMonitor: XrplWebSocketMonitor? = null

    override fun startMonitoring(
        payment: Payment,
        usedTxHashes: Set<String>,
        confirmationMode: ConfirmationMode
    ): Flow<MonitorEvent> = channelFlow {

        val reqConf = requiredConfirmations(payment.cryptoCurrency, confirmationMode)
        Log.i(TAG, "Start ${payment.cryptoCurrency.name} mode=$confirmationMode reqConf=$reqConf wallet=${payment.merchantWallet}")

        when (payment.cryptoCurrency) {
            CryptoCurrency.BTC ->
                poll("BTC", 10_000, reqConf, payment, usedTxHashes, confirmationMode) { fetchBtcTx(payment.merchantWallet) }
            CryptoCurrency.ETH ->
                poll("ETH", 5_000, reqConf, payment, usedTxHashes, confirmationMode) { fetchEthTx(payment.merchantWallet) }
            CryptoCurrency.SOL ->
                poll("SOL", 4_000, reqConf, payment, usedTxHashes, confirmationMode) { fetchSolTx(payment.merchantWallet) }
            CryptoCurrency.JPYC ->
                poll("JPYC", 5_000, reqConf, payment, usedTxHashes, confirmationMode) { fetchJpycTx(payment.merchantWallet) }
            CryptoCurrency.XRP -> {
                // ZERO_CONF: onDetected で即完了、それ以外は onConfirmed (validated=true) で完了
                // XRP Ledger は validated=true が確定的なのでONE_CONFとIRREVERSIBLEは同じ挙動
                xrplMonitor = XrplWebSocketMonitor(
                    address          = payment.merchantWallet,
                    paymentCreatedAt = payment.createdAt,
                    onDetected  = { hash, amount ->
                        val alert = checkAmt(payment.cryptoAmount, amount)
                        if (confirmationMode == ConfirmationMode.ZERO_CONF) {
                            // ZERO_CONF: 検知直後に CONFIRMED として発行
                            Log.i(TAG, "XRP ZERO_CONF: immediate complete on detected hash=${hash.take(16)}")
                            trySend(MonitorEvent(PaymentStatus.CONFIRMED, hash, 0, amount, alert = alert))
                        } else {
                            trySend(MonitorEvent(PaymentStatus.DETECTED, hash, 0, amount, alert = alert))
                        }
                    },
                    onConfirmed = { hash, amount ->
                        val alert = checkAmt(payment.cryptoAmount, amount)
                        // ZERO_CONF は既に CONFIRMED 発行済みのため無視
                        if (confirmationMode != ConfirmationMode.ZERO_CONF) {
                            trySend(MonitorEvent(PaymentStatus.CONFIRMED, hash, 1, amount, alert = alert))
                        }
                    }
                )
                xrplMonitor?.start()

                // REST バックアップ（WebSocket失敗時）
                launch {
                    delay(10_000)
                    while (currentCoroutineContext().isActive) {
                        if (xrplMonitor?.lastSeenHash?.isNotBlank() == true) break
                        val result = try { fetchXrpTx(payment.merchantWallet) } catch (_: Exception) { null }
                        if (result == null) { delay(10_000); continue }
                        if (usedTxHashes.contains(result.hash)) { delay(10_000); continue }
                        val margin = 60_000L
                        if (result.blockTimeMs > 0L && result.blockTimeMs < payment.createdAt - margin) {
                            delay(10_000); continue
                        }
                        val alert = checkAmt(payment.cryptoAmount, result.receivedAmount)
                        trySend(MonitorEvent(PaymentStatus.CONFIRMED, result.hash, 1,
                            result.receivedAmount, alert = alert))
                        break
                    }
                }

                awaitClose { xrplMonitor?.stop() }
            }
        }
    }

    override fun stopMonitoring() {
        xrplMonitor?.stop()
        xrplMonitor = null
        Log.i(TAG, "Monitor stopped")
    }

    private fun checkAmt(expected: BigDecimal, received: BigDecimal): PaymentAlert {
        if (received == BigDecimal.ZERO) return PaymentAlert.NONE
        val tol = expected.multiply(BigDecimal("0.01"))
        return when {
            received < expected.subtract(tol) -> PaymentAlert.AMOUNT_SHORTAGE
            received > expected.add(tol)      -> PaymentAlert.AMOUNT_EXCESS
            else                              -> PaymentAlert.NONE
        }
    }

    private suspend fun ProducerScope<MonitorEvent>.poll(
        label: String,
        intervalMs: Long,
        requiredConfirms: Int,
        payment: Payment,
        usedTxHashes: Set<String>,
        confirmationMode: ConfirmationMode,
        fetch: suspend () -> TxResult?
    ) {
        var errors   = 0
        var detected = false
        var lastHash = ""

        Log.i(TAG, "$label poll start interval=${intervalMs}ms mode=$confirmationMode reqConf=$requiredConfirms")

        while (currentCoroutineContext().isActive) {
            try {
                val result = fetch()
                errors = 0

                if (result == null) {
                    delay(intervalMs)
                    continue
                }

                // フィルター1: 使用済みTX
                if (result.hash.isNotBlank() && usedTxHashes.contains(result.hash)) {
                    delay(intervalMs)
                    continue
                }

                // フィルター2: 古いTX（1分以上前）
                if (result.blockTimeMs > 0L && result.blockTimeMs < payment.createdAt - 60_000L) {
                    delay(intervalMs)
                    continue
                }

                val alert = checkAmt(payment.cryptoAmount, result.receivedAmount)

                // 二重支払い検知
                if (detected && result.hash.isNotBlank() && result.hash != lastHash) {
                    send(MonitorEvent(PaymentStatus.DETECTED, result.hash, 0,
                        result.receivedAmount, alert = PaymentAlert.DUPLICATE_PAYMENT))
                    delay(intervalMs)
                    continue
                }

                when {
                    // ── ZERO_CONF: TX検知（mempool含む）直後に完了 ─────────────────────
                    confirmationMode == ConfirmationMode.ZERO_CONF && !detected
                            && alert != PaymentAlert.AMOUNT_SHORTAGE -> {
                        Log.i(TAG, "✅ $label ZERO_CONF complete on detected ${result.hash.take(16)}")
                        send(MonitorEvent(PaymentStatus.CONFIRMED, result.hash,
                            result.confirmations, result.receivedAmount, alert = alert))
                        return
                    }

                    // ── ONE_CONF / IRREVERSIBLE: 必要承認数に達したら完了 ─────────────
                    result.confirmations >= requiredConfirms && alert != PaymentAlert.AMOUNT_SHORTAGE -> {
                        Log.i(TAG, "✅ $label CONFIRMED conf=${result.confirmations}/$requiredConfirms ${result.hash.take(16)}")
                        send(MonitorEvent(PaymentStatus.CONFIRMED, result.hash,
                            result.confirmations, result.receivedAmount, alert = alert))
                        return
                    }

                    // 金額不足TX → 無視して次のTXを待つ
                    result.confirmations >= requiredConfirms && alert == PaymentAlert.AMOUNT_SHORTAGE -> {
                        Log.w(TAG, "▶ $label AMOUNT_SHORTAGE TX ignored, waiting for correct TX")
                        delay(intervalMs); continue
                    }

                    // 未検知 → DETECTED イベントを発行してポーリング継続
                    !detected -> {
                        detected = true
                        lastHash = result.hash
                        Log.i(TAG, "▶ $label DETECTED ${result.hash.take(16)} conf=${result.confirmations}/$requiredConfirms")
                        send(MonitorEvent(PaymentStatus.DETECTED, result.hash,
                            0, result.receivedAmount, alert = alert))
                    }

                    else ->
                        Log.d(TAG, "$label waiting conf=${result.confirmations}/$requiredConfirms")
                }

            } catch (e: CancellationException) {
                throw e
            } catch (e: Exception) {
                errors++
                Log.w(TAG, "$label error #$errors: ${e.message}")
                delay(minOf(intervalMs * errors, 30_000L))
                continue
            }
            delay(intervalMs)
        }
    }
}
