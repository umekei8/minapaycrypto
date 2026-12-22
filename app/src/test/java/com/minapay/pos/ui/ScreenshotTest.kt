package com.minapay.pos.ui

import android.graphics.Bitmap
import androidx.compose.runtime.Composable
import android.graphics.Canvas
import android.view.View
import androidx.activity.ComponentActivity
import androidx.compose.ui.test.junit4.createAndroidComposeRule
import androidx.test.core.app.ApplicationProvider
import com.minapay.pos.data.ChainTx
import com.minapay.pos.data.Confirmations
import com.minapay.pos.data.CurrencyInfo
import com.minapay.pos.data.MerchantInfo
import com.minapay.pos.data.PayTo
import com.minapay.pos.data.Payment
import com.minapay.pos.data.PlatformFee
import com.minapay.pos.data.Quote
import com.minapay.pos.data.QuoteLine
import com.minapay.pos.data.TerminalConfig
import com.minapay.pos.data.TerminalInfo
import com.minapay.pos.data.WalletInfo
import com.minapay.pos.device.CustomerDisplay
import com.minapay.pos.device.CustomerView
import com.minapay.pos.util.QrGenerator
import org.junit.Assume.assumeTrue
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.RobolectricTestRunner
import org.robolectric.annotation.Config
import org.robolectric.annotation.GraphicsMode
import java.io.File

/**
 * Renders every screen and customer display state to PNG files for design review.
 * Runs only when SCREENSHOT_DIR is set (e.g. SCREENSHOT_DIR=/tmp/shots ./gradlew testStagingDebugUnitTest).
 * Sample data only; nothing is sent anywhere.
 */
@RunWith(RobolectricTestRunner::class)
@GraphicsMode(GraphicsMode.Mode.NATIVE)
@Config(sdk = [35], qualifiers = "w360dp-h720dp-xhdpi")
class ScreenshotTest {
    @get:Rule val compose = createAndroidComposeRule<ComponentActivity>()

    private val out = System.getenv("SCREENSHOT_DIR")?.let(::File)

    private val config = TerminalConfig(
        TerminalInfo("T-00228", "Z108-0001"), MerchantInfo("M-0001", "喫茶みなと", "東京都港区海岸1-2-3", "03-1234-5678"), "normal", "merchant",
        listOf("BTC" to 8, "ETH" to 6, "SOL" to 4, "XRP" to 4, "JPYC" to 2, "USDC" to 4).map { (c, d) ->
            CurrencyInfo(c, c, null, d, 1, WalletInfo("addr"))
        },
    )

    private fun quote(payer: String) = Quote(
        3240, PlatformFee(payer, if (payer == "customer") 231 else 0), if (payer == "customer") 3471 else 3240,
        mapOf("BTC" to QuoteLine("15000000", if (payer == "customer") "0.00023140" else "0.00021600")),
    )

    private fun payment(status: String, payer: String = "merchant", current: Int = 0) = Payment(
        id = "pay_8Hk2Lm4Qx9", status = status, amountJpy = 3240, totalJpy = if (payer == "customer") 3471 else 3240,
        currency = "BTC", cryptoAmount = if (payer == "customer") "0.00023147" else "0.00021607", rateJpy = "15000000",
        network = "bitcoin", payTo = PayTo("bc1qexample"), paymentUri = "bitcoin:bc1qexample?amount=0.00021607",
        receivedAmount = if (status == "underpaid") "0.00020000" else null, confirmations = Confirmations(current, 3),
        mode = "normal", platformFee = PlatformFee(payer, if (payer == "customer") 231 else 0),
        expiresAt = java.time.OffsetDateTime.now().plusMinutes(14).plusSeconds(32).toString(),
        detectedAt = null, confirmedAt = null, created = "2026-12-10T12:04:00+09:00",
        transactions = listOf(ChainTx("9f3c4d2e1a0b8c7d6e5f4a3b2c1d0e9fa81e", "0.00021607", current)),
    )

    private fun shot(name: String, state: UiState) {
        val dir = out
        assumeTrue("set SCREENSHOT_DIR to render", dir != null)
        val vm = AppViewModel(ApplicationProvider.getApplicationContext(), background = false)
        // The QR countdown ticks forever: render one frame instead of waiting for idle.
        compose.mainClock.autoAdvance = false
        compose.setContent { MinaPayTheme { screen(state, vm) } }
        compose.mainClock.advanceTimeBy(100)
        val root = compose.activity.findViewById<View>(android.R.id.content)
        val bmp = Bitmap.createBitmap(root.width, root.height, Bitmap.Config.ARGB_8888)
        root.draw(Canvas(bmp))
        save(bmp, File(dir, "$name.png"))
    }

    @Composable
    private fun screen(s: UiState, vm: AppViewModel) = when (s.screen) {
        Screen.Login -> LoginScreen(s, vm)
        Screen.ActivationKey -> ActivationKeyScreen(s, vm)
        Screen.Ready -> ReadyScreen(s, vm)
        Screen.Amount -> AmountScreen(s, vm)
        Screen.Qr -> QrScreen(s, vm)
        Screen.Result -> ResultScreen(s, vm)
        Screen.History -> HistoryScreen(s, vm)
        Screen.Settings -> SettingsScreen(s, vm)
        Screen.Blocked -> BlockedScreen(s, vm)
    }

    private fun save(b: Bitmap, f: File) {
        f.parentFile?.mkdirs()
        f.outputStream().use { b.compress(Bitmap.CompressFormat.PNG, 100, it) }
    }

    private val qr by lazy { QrGenerator.generate("bitcoin:bc1qexample?amount=0.00021607", 600) }

    @Test fun s01_login() = shot("01_login", UiState(screen = Screen.Login, login = "M-0001"))
    @Test fun s02_key() = shot("02_activation_key", UiState(screen = Screen.ActivationKey))
    @Test fun s03_ready() = shot("03_ready", UiState(screen = Screen.Ready, config = config))
    @Test fun s04_amount() = shot("04_amount", UiState(screen = Screen.Amount, config = config, amount = "3240", currency = "BTC", quote = quote("merchant")))
    @Test fun s05_amountCustomerFee() = shot("05_amount_customer_fee", UiState(screen = Screen.Amount, config = config.copy(platformFeePayer = "customer"), amount = "3240", currency = "BTC", quote = quote("customer")))
    @Test fun s06_qr() = shot("06_qr", UiState(screen = Screen.Qr, config = config, payment = payment("awaiting_payment"), qr = qr))
    @Test fun s07_received() = shot("07_received", UiState(screen = Screen.Result, config = config, payment = payment("detected", current = 1)))
    @Test fun s08_done() = shot("08_done", UiState(screen = Screen.Result, config = config, payment = payment("confirmed", current = 3)))
    @Test fun s09_underpaid() = shot("09_underpaid", UiState(screen = Screen.Result, config = config, payment = payment("underpaid")))
    @Test fun s10_expired() = shot("10_expired", UiState(screen = Screen.Result, config = config, payment = payment("expired")))
    @Test fun s11_history() = shot("11_history", UiState(screen = Screen.History, config = config, history = listOf(
        payment("detected", current = 1), payment("confirmed", current = 3).copy(id = "pay_2", currency = "XRP", cryptoAmount = "10.8012"),
        payment("expired").copy(id = "pay_3"), payment("canceled").copy(id = "pay_4", currency = "JPYC", cryptoAmount = "3240.07"),
    ), historyMore = true))
    @Test fun s12_settings() = shot("12_settings", UiState(screen = Screen.Settings, config = config))
    @Test fun s13_blocked() = shot("13_blocked", UiState(screen = Screen.Blocked, config = config, error = "この加盟店は現在停止中のため、決済を作成できません。"))

    @Test fun customerDisplay() {
        val dir = out
        assumeTrue("set SCREENSHOT_DIR to render", dir != null)
        val d = CustomerDisplay(ApplicationProvider.getApplicationContext())
        val codes = config.currencies.map { it.code }
        val plain = AppViewModel.priceOf(quote("merchant"))
        val withFee = AppViewModel.priceOf(quote("customer"))
        val views = listOf(
            "c1_idle" to CustomerView.Idle("喫茶みなと", codes),
            "c2_input" to CustomerView.Input(plain, "BTC", "0.00021600"),
            "c3_input_customer_fee" to CustomerView.Input(withFee, "BTC", "0.00023140"),
            "c4_qr" to CustomerView.Qr(plain, "BTC", "0.00021607", qr, "端数まで正確に送金してください"),
            "c5_qr_customer_fee" to CustomerView.Qr(withFee, "BTC", "0.00023147", qr, "端数まで正確に送金してください"),
            "c6_received" to CustomerView.Received("BTC", "0.00021607"),
            "c7_done" to CustomerView.Done("BTC", "0.00021607"),
        )
        views.forEach { (name, v) -> save(d.render(v), File(dir, "$name.png")) }
    }

    @Test fun receipts() {
        val dir = out
        assumeTrue("set SCREENSHOT_DIR to render", dir != null)
        val printer = com.minapay.pos.device.ReceiptPrinter(ApplicationProvider.getApplicationContext())
        val done = payment("confirmed", current = 3).copy(confirmedAt = "2026-12-10T12:06:10+09:00")
        val doneFee = payment("confirmed", payer = "customer", current = 3).copy(confirmedAt = "2026-12-10T12:06:10+09:00")
        val slip = payment("detected", current = 1).copy(detectedAt = "2026-12-10T12:05:02+09:00")
        val feeConfig = config.copy(platformFeePayer = "customer")
        listOf(
            "r1_receipt" to com.minapay.pos.device.Receipts.payment(done, config),
            "r2_receipt_customer_fee" to com.minapay.pos.device.Receipts.payment(doneFee, feeConfig),
            "r3_slip" to com.minapay.pos.device.Receipts.payment(slip, config),
            "r4_test" to com.minapay.pos.device.Receipts.test(config, "2026/12/10 12:00"),
        ).forEach { (name, lines) -> save(printer.preview(lines), File(dir, "$name.png")) }
    }
}
