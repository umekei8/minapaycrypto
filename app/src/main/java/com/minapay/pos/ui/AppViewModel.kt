package com.minapay.pos.ui

import android.app.Application
import android.graphics.Bitmap
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.minapay.pos.data.ApiException
import com.minapay.pos.data.AppRelease
import com.minapay.pos.data.Payment
import com.minapay.pos.data.Quote
import com.minapay.pos.data.Session
import com.minapay.pos.data.TerminalApi
import com.minapay.pos.data.TerminalConfig
import com.minapay.pos.device.AppUpdater
import com.minapay.pos.device.CustomerDisplay
import com.minapay.pos.device.UpdateEvents
import com.minapay.pos.device.CustomerView
import com.minapay.pos.util.Lang
import com.minapay.pos.device.DeviceInfo
import com.minapay.pos.device.Price
import com.minapay.pos.device.PrintResult
import com.minapay.pos.device.ReceiptPrinter
import com.minapay.pos.device.ZcsSdk
import com.minapay.pos.util.Format
import com.minapay.pos.util.QrGenerator
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.time.Duration
import java.time.Instant

enum class Screen { Login, ActivationKey, Ready, Amount, Qr, Result, History, Settings, Blocked }

data class UiState(
    val screen: Screen = Screen.Login,
    val config: TerminalConfig? = null,
    val busy: Boolean = false,
    val error: String? = null,
    val notice: String? = null,
    // Setup: kept in memory only until activation succeeds.
    val login: String = "",
    val password: String = "",
    // Payment input
    val amount: String = "",
    val currency: String? = null,
    val quote: Quote? = null,
    // Current payment
    val payment: Payment? = null,
    val qr: Bitmap? = null,
    // History
    val history: List<Payment> = emptyList(),
    val historyMore: Boolean = false,
    val online: Boolean = true,
    // Self-update: the newer version on offer, and download progress (0..1) while updating.
    val update: AppRelease? = null,
    val updateProgress: Float? = null,
    // 端末の診断 (settings): what the ZCS SDK reports, shown so it can be read out to support.
    val diagnosis: List<Pair<String, String>>? = null,
    val diagnosisTitle: String = "端末の診断",
    // Language of what the customer sees (customer display, QR hint, receipt).
    val customerLang: Lang = Lang.JA,
    // Print position of this terminal's printer in mm (negative: to the left).
    val printShiftMm: Int = 0,
    // 用紙幅 80mm forced in the settings.
    val paper80mm: Boolean = false,
)

class AppViewModel(app: Application, background: Boolean) : AndroidViewModel(app) {
    /** Used by the default ViewModel factory. [background] = false only for screen rendering tests. */
    constructor(app: Application) : this(app, true)

    private val session = Session(app)
    private val api = TerminalApi({ session.token })
    private val printer = ReceiptPrinter(app).apply { shiftMm = session.printShiftMm; force80mm = session.paper80mm }
    private val display = CustomerDisplay(app)
    private val updater = AppUpdater(app)

    private val _state = MutableStateFlow(UiState(customerLang = Lang.of(session.customerLang), printShiftMm = session.printShiftMm, paper80mm = session.paper80mm))
    val state: StateFlow<UiState> = _state.asStateFlow()

    /** Server time minus device time, from the last heartbeat (for the QR countdown). */
    @Volatile var clockOffset: Duration = Duration.ZERO
        private set

    private var quoteJob: Job? = null
    private var pollJob: Job? = null

    init {
        val token = session.token
        val config = session.config
        if (background && token != null && config != null) {
            _state.update { it.copy(screen = Screen.Amount, config = config, currency = config.currencies.firstOrNull()?.code) }
            refreshConfig()
        }
        if (background) {
            updater.cleanUp()
            UpdateEvents.listener = { msg -> _state.update { it.copy(updateProgress = null, error = msg) } }
            viewModelScope.launch { heartbeatLoop() }
            viewModelScope.launch { state.collect { syncCustomerDisplay(it) } }
        }
    }

    // ── Setup ───────────────────────────────────────────────────────────────

    fun submitLogin(login: String, password: String) {
        if (login.isBlank() || password.isBlank()) return setError("加盟店コードとパスワードを入力してください。")
        _state.update { it.copy(login = login.trim(), password = password, error = null, screen = Screen.ActivationKey) }
    }

    /** 日本語 / English for the customer display and receipts (the clerk's screens stay Japanese). */
    fun setCustomerLang(lang: Lang) {
        session.customerLang = lang.code
        _state.update { it.copy(customerLang = lang) }
    }

    fun backToLogin() = _state.update { it.copy(screen = Screen.Login, password = "", error = null) }

    fun activate(key: String) {
        val s = _state.value
        if (key.isBlank()) return setError("アクティベートキーを入力してください。")
        launchBusy {
            val serial = withContext(Dispatchers.IO) { DeviceInfo.serial(getApplication()) }
            val res = api.activate(key.trim().uppercase(), s.login, s.password, serial)
            session.save(res.token, res.config)
            _state.update {
                it.copy(screen = Screen.Ready, config = res.config, password = "", login = "",
                    currency = res.config.currencies.firstOrNull()?.code)
            }
        }
    }

    fun startUsing() = toAmount()

    fun logout() {
        launchBusy {
            try { api.logout() } catch (_: ApiException) { /* The token is dropped locally either way. */ }
            signedOut(null)
        }
    }

    private fun signedOut(message: String?) {
        session.clear()
        pollJob?.cancel()
        _state.value = UiState(error = message)
    }

    // ── Config, heartbeat ───────────────────────────────────────────────────

    fun refreshConfig() {
        viewModelScope.launch {
            try {
                val c = api.config()
                session.config = c
                _state.update { s ->
                    val keep = s.currency?.takeIf { code -> c.currencies.any { it.code == code } }
                    s.copy(config = c, online = true, currency = keep ?: c.currencies.firstOrNull()?.code,
                        screen = if (s.screen == Screen.Blocked) Screen.Amount else s.screen)
                }
            } catch (e: ApiException) {
                handle(e, quiet = true)
            }
        }
    }

    private suspend fun heartbeatLoop() {
        while (viewModelScope.isActive) {
            if (session.token != null) {
                try {
                    val res = api.heartbeat(deviceStatus())
                    Format.instant(res.serverTime)?.let { clockOffset = Duration.between(Instant.now(), it) }
                    _state.update { it.copy(online = true) }
                    refreshConfig()
                    checkUpdate()
                } catch (e: ApiException) {
                    handle(e, quiet = true)
                }
            }
            delay(5 * 60_000L)
        }
    }

    private fun deviceStatus(): Map<String, Any> = mapOf(
        "zcs_sdk" to ZcsSdk.isAvailable,
        "screen" to _state.value.screen.name.lowercase(),
    )

    // ── Self-update ─────────────────────────────────────────────────────────

    private suspend fun checkUpdate() {
        try {
            val latest = api.appUpdate().latest
            _state.update { it.copy(update = latest?.takeIf(updater::isNewer)) }
            autoUpdate()
        } catch (e: ApiException) {
            handle(e, quiet = true)
        }
    }

    // The version code tried automatically, so a failing download is not retried every 5 minutes.
    private var autoTried: Long? = null

    /**
     * A newer version installs by itself while the terminal is idle: the amount screen with nothing typed
     * (no payment open). Otherwise the 更新 button stays on offer until the next check finds it idle.
     */
    private fun autoUpdate() {
        val s = _state.value
        val r = s.update ?: return
        val idle = (s.screen == Screen.Amount || s.screen == Screen.Ready) && s.amount.isEmpty() && !s.busy
        if (!idle || s.updateProgress != null || autoTried == r.versionCode || !updater.canInstall()) return
        autoTried = r.versionCode
        startUpdate()
    }

    /** 更新: download, verify, then let Android install it. Only offered while no payment is open. */
    fun startUpdate() {
        val r = _state.value.update ?: return
        if (_state.value.updateProgress != null) return
        if (!updater.canInstall()) {
            _state.update { it.copy(notice = "「この提供元のアプリを許可」をオンにしてから、もう一度「更新」を押してください。") }
            updater.openInstallPermissionSettings()
            return
        }
        viewModelScope.launch {
            _state.update { it.copy(updateProgress = 0f, error = null) }
            try {
                val file = updater.target(r)
                api.download(r.downloadPath, file) { done ->
                    val p = if (r.size > 0) (done.toFloat() / r.size).coerceIn(0f, 1f) else 0f
                    _state.update { it.copy(updateProgress = p) }
                }
                val problem = withContext(Dispatchers.IO) { updater.verify(r, file) }
                if (problem != null) {
                    file.delete()
                    _state.update { it.copy(updateProgress = null, error = problem) }
                    return@launch
                }
                withContext(Dispatchers.IO) { updater.install(file) }
                // Android replaces the app now (after a confirmation on some devices).
                _state.update { it.copy(updateProgress = 1f) }
            } catch (e: ApiException) {
                _state.update { it.copy(updateProgress = null) }
                handle(e, quiet = false)
            } catch (e: Exception) {
                _state.update { it.copy(updateProgress = null, error = "更新できませんでした。") }
            }
        }
    }

    // ── Amount and currency ─────────────────────────────────────────────────

    fun key(k: String) {
        val cur = _state.value.amount
        val next = when (k) {
            "⌫" -> cur.dropLast(1)
            else -> (cur + k).trimStart('0').take(8)
        }
        _state.update { it.copy(amount = next, error = null) }
        requestQuote()
    }

    fun clearAmount() {
        _state.update { it.copy(amount = "", quote = null) }
    }

    fun selectCurrency(code: String) = _state.update { it.copy(currency = code) }

    private fun requestQuote() {
        quoteJob?.cancel()
        val amount = _state.value.amount.toLongOrNull()
        if (amount == null || amount < 1) {
            _state.update { it.copy(quote = null) }
            return
        }
        quoteJob = viewModelScope.launch {
            delay(300)
            try {
                val q = api.quote(amount)
                if (_state.value.amount.toLongOrNull() == q.amountJpy) _state.update { it.copy(quote = q, online = true) }
            } catch (e: ApiException) {
                handle(e, quiet = true)
            }
        }
    }

    fun showQr() {
        val s = _state.value
        val amount = s.amount.toLongOrNull() ?: return
        val currency = s.currency ?: return setError("通貨を選んでください。")
        launchBusy {
            val p = api.createPayment(amount, currency, _state.value.customerLang.code)
            val qr = p.paymentUri?.let { uri -> withContext(Dispatchers.Default) { QrGenerator.generate(uri, 600) } }
            _state.update { it.copy(payment = p, qr = qr, screen = Screen.Qr) }
            poll(p.id)
        }
    }

    // ── Payment status ──────────────────────────────────────────────────────

    private fun poll(id: String) {
        pollJob?.cancel()
        pollJob = viewModelScope.launch {
            while (isActive) {
                delay(3_000)
                try {
                    val p = api.payment(id)
                    apply(p)
                    if (p.isDone || p.isFinalFailure) break
                } catch (e: ApiException) {
                    handle(e, quiet = true)
                }
            }
        }
    }

    private fun apply(p: Payment) {
        _state.update { s ->
            if (s.payment?.id != p.id) return@update s
            val screen = when {
                s.screen != Screen.Qr && s.screen != Screen.Result -> s.screen
                p.isAwaiting -> Screen.Qr
                else -> Screen.Result
            }
            s.copy(payment = p, screen = screen, online = true)
        }
    }

    /** 戻る・取消 on the QR screen. If money arrived meanwhile, the payment is shown instead. */
    fun cancelPayment() {
        val p = _state.value.payment ?: return toAmount()
        launchBusy {
            try {
                val res = api.cancel(p.id)
                pollJob?.cancel()
                if (res.status == "canceled") toAmount(keepAmount = true) else apply(res)
            } catch (e: ApiException) {
                if (e.isUnauthenticated || e.isBlocked || e.code == "network") throw e
                apply(api.payment(p.id))
            }
        }
    }

    fun nextPayment() = toAmount()

    private fun toAmount(keepAmount: Boolean = false) {
        pollJob?.cancel()
        _state.update {
            it.copy(screen = Screen.Amount, payment = null, qr = null, error = null,
                amount = if (keepAmount) it.amount else "", quote = if (keepAmount) it.quote else null,
                currency = if (keepAmount) it.currency else it.config?.currencies?.firstOrNull()?.code)
        }
    }

    // ── Printing ────────────────────────────────────────────────────────────

    fun print(p: Payment) {
        val config = _state.value.config ?: return
        viewModelScope.launch {
            // History rows come without transactions; fetch the full payment for the TxID.
            val full = if (p.transactions == null) runCatching { api.payment(p.id) }.getOrDefault(p) else p
            report(withContext(Dispatchers.IO) { printer.printPayment(full, config, _state.value.customerLang) })
        }
    }

    /** Moves the print [deltaMm] to the right (negative: left), within the printer's range. */
    fun shiftPrint(deltaMm: Int) {
        val mm = (_state.value.printShiftMm + deltaMm).coerceIn(-ReceiptPrinter.MAX_SHIFT_MM, ReceiptPrinter.MAX_SHIFT_MM)
        session.printShiftMm = mm
        printer.shiftMm = mm
        _state.update { it.copy(printShiftMm = mm) }
    }

    fun setPaper80mm(on: Boolean) {
        session.paper80mm = on
        printer.force80mm = on
        _state.update { it.copy(paper80mm = on) }
    }

    fun printTest() {
        viewModelScope.launch { report(withContext(Dispatchers.IO) { printer.printTest(_state.value.config) }) }
    }

    fun diagnose() {
        viewModelScope.launch {
            val d = withContext(Dispatchers.IO) { ZcsSdk.diagnose() }
            _state.update { it.copy(diagnosis = d, diagnosisTitle = "端末の診断") }
        }
    }

    /** 印刷の詳細テスト: the SDK's answer to each printer step, shown like the diagnosis. */
    fun printProbe() {
        viewModelScope.launch {
            val d = withContext(Dispatchers.IO) { printer.probe() }
            _state.update { it.copy(diagnosis = d, diagnosisTitle = "印刷の詳細テスト") }
        }
    }

    fun closeDiagnosis() = _state.update { it.copy(diagnosis = null) }

    private fun report(r: PrintResult) = when (r) {
        is PrintResult.Success -> _state.update { it.copy(notice = "印刷しました。") }
        is PrintResult.Error -> setError(r.message)
    }

    // ── History, settings ───────────────────────────────────────────────────

    fun openHistory() {
        _state.update { it.copy(screen = Screen.History, history = emptyList(), historyMore = false) }
        loadHistory()
    }

    fun loadHistory() {
        val after = _state.value.history.lastOrNull()?.id
        launchBusy {
            val page = api.payments(30, after)
            _state.update { it.copy(history = it.history + page.data, historyMore = page.hasMore) }
        }
    }

    fun openSettings() = _state.update { it.copy(screen = Screen.Settings) }

    fun back() = when (_state.value.screen) {
        Screen.History, Screen.Settings -> toAmount(keepAmount = true)
        Screen.ActivationKey -> backToLogin()
        else -> Unit
    }

    fun dismissMessages() = _state.update { it.copy(error = null, notice = null) }

    // ── Helpers ─────────────────────────────────────────────────────────────

    private fun setError(message: String) = _state.update { it.copy(error = message) }

    private fun launchBusy(block: suspend () -> Unit) {
        if (_state.value.busy) return
        viewModelScope.launch {
            _state.update { it.copy(busy = true, error = null) }
            try {
                block()
            } catch (e: ApiException) {
                handle(e, quiet = false)
            } finally {
                _state.update { it.copy(busy = false) }
            }
        }
    }

    private fun handle(e: ApiException, quiet: Boolean) {
        when {
            e.isUnauthenticated && session.token != null -> signedOut("端末の認証が無効になりました。もう一度ログインしてアクティベートしてください。")
            e.isBlocked -> _state.update { it.copy(screen = Screen.Blocked, error = e.message) }
            e.code == "network" -> _state.update { it.copy(online = false, error = if (quiet) it.error else e.message) }
            !quiet -> setError(e.message)
        }
    }

    /** App back in the foreground / gone to the background: show the current view again / release the display. */
    fun onForeground() = syncCustomerDisplay(_state.value)
    fun onBackground() = display.release()

    /** The customer display follows the clerk's screen. */
    private fun syncCustomerDisplay(s: UiState) {
        val config = s.config
        val lang = s.customerLang
        val idle = CustomerView.Idle(config?.receiptStoreName ?: "", config?.currencies?.map { it.code } ?: emptyList(), lang)
        val p = s.payment
        val view = when (s.screen) {
            Screen.Amount -> {
                val amount = s.amount.toLongOrNull()
                val q = s.quote
                when {
                    amount == null -> idle
                    q == null || q.amountJpy != amount -> return // wait for the matching quote
                    else -> CustomerView.Input(priceOf(q), s.currency, s.currency?.let { q.currencies[it]?.cryptoAmount }, lang)
                }
            }
            Screen.Qr -> if (p != null && s.qr != null && p.currency != null && p.cryptoAmount != null) {
                CustomerView.Qr(priceOf(p), p.currency, p.cryptoAmount, s.qr, qrHint(p, lang), lang)
            } else idle
            Screen.Result -> when {
                p?.currency == null || p.cryptoAmount == null -> idle
                p.isDone -> CustomerView.Done(p.currency, p.cryptoAmount, lang)
                p.isReceived -> CustomerView.Received(p.currency, p.cryptoAmount, lang)
                p.status == "underpaid" && p.shortfall != null -> CustomerView.Short(p.currency, p.shortfall!!, lang)
                else -> idle
            }
            else -> idle
        }
        display.show(view)
    }

    companion object {
        fun priceOf(q: Quote) = Price(q.amountJpy, if (q.platformFee.payer == "customer") q.platformFee.amountJpy else 0, q.totalJpy)

        fun priceOf(p: Payment) = Price(
            p.amountJpy, p.platformFee?.takeIf { it.payer == "customer" }?.amountJpy ?: 0, p.totalJpy,
        )

        /** How the payment is told apart: exact amount, XRP destination tag or Solana Pay reference. */
        fun qrHint(p: Payment, lang: Lang = Lang.JA): String = when {
            p.payTo?.destinationTag != null -> lang.t("数量は端数まで正確に（メモ ${p.payTo.destinationTag}）", "Send the exact amount (memo ${p.payTo.destinationTag})")
            p.payTo?.reference != null -> lang.t("Solana Pay（reference付き）", "Solana Pay (with reference)")
            else -> lang.t("端数まで正確に送金してください", "Send the exact amount shown")
        }
    }
}
