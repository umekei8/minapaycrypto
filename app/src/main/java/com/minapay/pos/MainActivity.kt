package com.minapay.pos

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.viewModels
import androidx.compose.foundation.layout.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import com.minapay.pos.data.model.PaymentStatus
import com.minapay.pos.device.printer.MinaPayPrinter
import com.minapay.pos.device.printer.PrintResult
import com.minapay.pos.device.secondscreen.SecondScreenManager
import com.minapay.pos.device.secondscreen.SecondScreenRenderer
import com.minapay.pos.ui.*
import com.minapay.pos.ui.amount.AmountInputScreen
import com.minapay.pos.ui.amount.CurrencySelectScreen
import com.minapay.pos.ui.history.HistoryScreen
import com.minapay.pos.ui.payment.PaymentScreen
import com.minapay.pos.ui.screens.AboutScreen
import com.minapay.pos.ui.screens.SupportFormScreen
import com.minapay.pos.ui.screens.TermsScreen
import com.minapay.pos.ui.login.LoginScreen
import com.minapay.pos.ui.settings.SettingsScreen
import com.minapay.pos.util.QrGenerator
import kotlinx.coroutines.*

class MainActivity : ComponentActivity() {

    private val viewModel: MainViewModel by viewModels()
    private lateinit var secondMgr: SecondScreenManager
    private lateinit var secondRdr: SecondScreenRenderer
    private lateinit var printer: MinaPayPrinter

    private val ioScope   = CoroutineScope(Dispatchers.IO + SupervisorJob())
    private val mainScope = CoroutineScope(Dispatchers.Main + SupervisorJob())

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)

        secondMgr = SecondScreenManager(this)
        secondRdr = SecondScreenRenderer(this)
        printer   = MinaPayPrinter(this)

        // Clear the second screen on startup (prevents it staying black on boot)
        ioScope.launch {
            try { secondMgr.clear(secondRdr) } catch (_: Exception) {}
        }

        setContent {
            MinaPayTheme {
                val screen      by viewModel.screen.collectAsState()
                val amountState by viewModel.amountState.collectAsState()
                val payState    by viewModel.paymentState.collectAsState()
                val payments    by viewModel.paymentsFlow.collectAsState()
                val demoMode    by viewModel.demoMode.collectAsState()
                val loginError   by viewModel.loginError.collectAsState()
                val loginLoading by viewModel.loginLoading.collectAsState()

                // Cache the last non-null payment so the UI doesn't flicker to null
                // between DETECTED and CONFIRMED states.
                // Rule: a null update for the same paymentId keeps the previous value;
                //       a new paymentId triggers an immediate reset.
                val cachedPayment = remember { mutableStateOf<com.minapay.pos.data.model.Payment?>(null) }
                LaunchedEffect(payState.payment) {
                    val newPayment = payState.payment
                    if (newPayment != null) {
                        // Always update on a new paymentId so the previous CONFIRMED screen
                        // is never carried over to a fresh payment.
                        cachedPayment.value = newPayment
                    }
                    // On null, keep the old value (do not reset while still on Payment screen)
                }
                // Reset cached payment when returning to CurrencySelect or AmountInput
                LaunchedEffect(screen) {
                    if (screen is Screen.CurrencySelect || screen is Screen.AmountInput) {
                        cachedPayment.value = null
                    }
                }

                Column(Modifier.fillMaxSize()) {
                    if (demoMode && screen !is Screen.Login) DemoModeBanner()

                    when (screen) {
                        is Screen.Login ->
                            LoginScreen(
                                isLoading    = loginLoading,
                                errorMessage = loginError,
                                onLogin      = { email, pw -> viewModel.login(email, pw) }
                            )

                        is Screen.CurrencySelect ->
                            CurrencySelectScreen(
                                onSelectCurrency = viewModel::selectCurrency,
                                onHistory        = viewModel::goToHistory,
                                onSettings       = viewModel::goToSettings,
                                onSupport        = viewModel::goToSupport,
                                onTerms          = viewModel::goToTerms,
                                onAbout          = viewModel::goToAbout
                            )

                        is Screen.AmountInput ->
                            AmountInputScreen(
                                displayAmount       = amountState.displayAmount,
                                selectedCurrency    = amountState.selectedCurrency,
                                previewCryptoAmount = amountState.previewCryptoAmount,
                                previewRate         = amountState.previewRate,
                                isFetchingRate      = amountState.isFetchingRate,
                                feeJpy              = amountState.feeJpy,
                                merchantAmountJpy   = amountState.merchantAmountJpy,
                                isLoading           = amountState.isLoading,
                                error               = amountState.error,
                                onNumKey            = viewModel::onNumKey,
                                onChangeCurrency    = viewModel::goToCurrencySelect,
                                onSubmit            = viewModel::startPayment,
                                onHistory           = viewModel::goToHistory,
                                onSettings          = viewModel::goToSettings,
                                onSupport           = viewModel::goToSupport,
                                onTerms             = viewModel::goToTerms,
                                onAbout             = viewModel::goToAbout
                            )

                        is Screen.Payment -> {
                            // Using cachedPayment prevents the screen going black when payment state briefly becomes null
                            val payment = cachedPayment.value
                            if (payment != null) {
                                PaymentScreen(
                                    payment              = payment,
                                    remainingSeconds     = payState.remainingSeconds,
                                    isDemoMode           = demoMode,
                                    activeAlert          = payState.activeAlert,
                                    receivedAmount       = payState.receivedAmount,
                                    printError           = payState.printError,
                                    onDismissAlert       = viewModel::dismissAlert,
                                    onDismissPrintError  = viewModel::dismissPrintError,
                                    onCancel             = viewModel::cancelPayment,
                                    onReissueQr          = viewModel::reissueQr,
                                    onBackWithMonitoring = viewModel::backWithMonitoring,
                                    onDemoConfirm        = viewModel::triggerDemoConfirm,
                                    onPrint = {
                                        // Attempt to print on a real device even in DEMO mode
                                        // When isSdkAvailable=false, the printer wrapper surfaces an error result
                                        ioScope.launch {
                                            val result = printer.printReceipt(payment, viewModel.config)
                                            if (result is PrintResult.Error) {
                                                withContext(Dispatchers.Main) {
                                                    viewModel.setPrintError(result.message)
                                                }
                                            }
                                        }
                                    },
                                    onNewPayment = viewModel::goToCurrencySelect,
                                    onHistory    = viewModel::goToHistory
                                )
                            }
                        }

                        is Screen.History ->
                            HistoryScreen(
                                payments = payments,
                                onBack   = viewModel::goBackFromSub,
                                onPrint  = { p ->
                                    ioScope.launch { printer.printReceipt(p, viewModel.config) }
                                }
                            )

                        is Screen.Settings ->
                            SettingsScreen(
                                config       = viewModel.config,
                                demoMode     = demoMode,
                                onToggleDemo = viewModel::setDemoMode,
                                onBack       = viewModel::goBackFromSub,
                                onSaved      = viewModel::reloadConfig,
                                onLogout     = viewModel::logout
                            )

                        is Screen.Support ->
                            SupportFormScreen(onBack = viewModel::goBackFromSub)

                        is Screen.Terms ->
                            TermsScreen(onBack = viewModel::goBackFromSub)

                        is Screen.About ->
                            AboutScreen(onBack = viewModel::goBackFromSub)
                    }
                }
            }
        }

        // Second-screen synchronization
        // Flicker prevention: skip re-render when the status and paymentId are unchanged from last time
        var lastSecondScreenStatus: String? = null
        var lastSecondScreenPaymentId: String? = null

        mainScope.launch {
            viewModel.paymentState.collect { state ->
                val payment = state.payment ?: return@collect
                val statusKey = "${payment.paymentId}:${payment.status.name}"

                // Skip repeated updates with the same state to prevent flickering
                if (statusKey == lastSecondScreenStatus) return@collect
                lastSecondScreenStatus = statusKey

                ioScope.launch {
                    try {
                        when (payment.status) {
                            PaymentStatus.WAITING_PAYMENT -> {
                                val qr  = QrGenerator.generate(payment.qrPayload, 480)
                                val bmp = secondRdr.renderWaiting(payment, qr)
                                secondMgr.show(bmp)
                            }
                            PaymentStatus.DETECTED ->
                                secondMgr.show(secondRdr.renderDetected(payment))
                            PaymentStatus.CONFIRMED -> {
                                secondMgr.show(secondRdr.renderComplete(payment))
                                delay(8000)
                                secondMgr.clear(secondRdr)
                            }
                            else -> { /* no-op */ }
                        }
                    } catch (e: Exception) {
                        android.util.Log.w("SecondScreen", "render error: ${e.message}")
                    }
                }
            }
        }

        // Clear the second screen on screen transitions
        mainScope.launch {
            viewModel.screen.collect { s ->
                if (s !is Screen.Payment) {
                    ioScope.launch {
                        try { secondMgr.clear(secondRdr) }
                        catch (e: Exception) {
                            android.util.Log.w("SecondScreen", "clear error: ${e.message}")
                        }
                    }
                }
            }
        }
    }

    override fun onStop()    { super.onStop(); secondMgr.restoreMainScreen() }
    override fun onDestroy() {
        super.onDestroy()
        ioScope.cancel()
        mainScope.cancel()
    }
}
