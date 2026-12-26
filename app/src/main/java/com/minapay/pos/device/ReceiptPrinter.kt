package com.minapay.pos.device

import android.content.Context
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Canvas
import android.graphics.Color
import android.graphics.Typeface
import android.text.Layout
import android.text.StaticLayout
import android.text.TextPaint
import android.util.Log
import com.minapay.pos.R
import com.minapay.pos.data.Payment
import com.minapay.pos.data.TerminalConfig
import com.minapay.pos.util.Format
import com.minapay.pos.util.Lang

sealed class PrintResult {
    data object Success : PrintResult()
    data class Error(val message: String, val busy: Boolean = false) : PrintResult()
}

/** One line of a receipt; the same list is printed and drawn as a preview. */
/** Text sizes (dots) on the 384-dot line: the details are small so the amounts stand out. */
const val ROW_SIZE = 22
const val SMALL_SIZE = 19
const val BIG_SIZE = 30

sealed class ReceiptLine {
    data object Logo : ReceiptLine()
    data class Text(val text: String, val size: Int, val bold: Boolean = false) : ReceiptLine()
    /** A label and a value; [size] is the value's size (the label stays at the row size). */
    data class Row(val left: String, val right: String, val bold: Boolean = false, val size: Int = ROW_SIZE) : ReceiptLine()
    data object Separator : ReceiptLine()
    data object Blank : ReceiptLine()
}

/**
 * Receipt content. Customer-facing: the merchant's receiving amount and fee rates are never
 * printed; the platform fee appears only when the customer pays it.
 */
object Receipts {
    fun payment(p: Payment, config: TerminalConfig, lang: Lang = Lang.JA): List<ReceiptLine> = buildList {
        val t = lang::t
        val slip = !p.isDone
        repeat(TOP_LINES) { add(ReceiptLine.Blank) }
        add(ReceiptLine.Logo)
        add(ReceiptLine.Blank)
        storeHeader(config)
        add(ReceiptLine.Separator)
        if (slip) {
            add(ReceiptLine.Text(t("受付控え", "Transfer receipt"), 28, bold = true))
            add(ReceiptLine.Text(if (p.status == "underpaid") t("お支払いは完了していません", "Payment not complete") else t("承認の確定前です", "Not yet confirmed"), 20))
            add(ReceiptLine.Separator)
        }
        if (!p.livemode) {
            add(ReceiptLine.Text(t("［テスト決済］", "[TEST PAYMENT]"), 26, bold = true))
            add(ReceiptLine.Separator)
        }
        add(ReceiptLine.Row(t("日時", "Date"), Format.dateTime(p.confirmedAt ?: p.detectedAt ?: p.created), size = SMALL_SIZE))
        add(ReceiptLine.Row(t("端末", "Terminal"), config.terminal.deviceNo, size = SMALL_SIZE))
        add(ReceiptLine.Row(t("決済ID", "Payment ID"), p.id, size = SMALL_SIZE))
        add(ReceiptLine.Separator)
        val fee = p.platformFee
        if (fee != null && fee.payer == "customer" && fee.amountJpy > 0) {
            add(ReceiptLine.Row(t("商品代金", "Price"), Format.yen(p.amountJpy)))
            add(ReceiptLine.Row(t("利用料（税込）", "Fee (incl. tax)"), Format.yen(fee.amountJpy)))
            add(ReceiptLine.Row(t("お支払い合計", "Total"), Format.yen(p.totalJpy), bold = true, size = BIG_SIZE))
        } else {
            add(ReceiptLine.Row(t("金額", "Amount"), Format.yen(p.totalJpy), bold = true, size = BIG_SIZE))
        }
        add(ReceiptLine.Separator)
        add(ReceiptLine.Row(t("通貨", "Currency"), p.currency ?: "—", bold = true))
        add(ReceiptLine.Row(t("数量", "Quantity"), "${Format.crypto(p.cryptoAmount)} ${p.currency ?: ""}", bold = true))
        add(ReceiptLine.Row(t("レート", "Rate"), "1 ${p.currency ?: ""} ${Format.rate(p.rateJpy)}", size = SMALL_SIZE))
        if (p.status == "overpaid" || p.status == "underpaid") {
            add(ReceiptLine.Row(t("受取数量", "Received"), "${Format.crypto(p.receivedAmount)} ${p.currency ?: ""}"))
            p.excess?.let { add(ReceiptLine.Row(t("超過分", "Excess"), "${Format.crypto(it)} ${p.currency ?: ""}")) }
            p.shortfall?.let { add(ReceiptLine.Row(t("不足分", "Shortfall"), "${Format.crypto(it)} ${p.currency ?: ""}", bold = true)) }
        }
        add(ReceiptLine.Row(t("状態", "Status"), Format.status(p.status, lang), bold = true))
        p.transactions?.firstOrNull()?.let { add(ReceiptLine.Row("TxID", Format.shortHash(it.txHash), size = SMALL_SIZE)) }
        add(ReceiptLine.Separator)
        add(ReceiptLine.Blank)
        add(ReceiptLine.Text(t("ありがとうございました", "Thank you"), 28, bold = true))
        repeat(FEED_LINES) { add(ReceiptLine.Blank) }
    }

    fun test(config: TerminalConfig?, now: String = Format.now()): List<ReceiptLine> = buildList {
        repeat(TOP_LINES) { add(ReceiptLine.Blank) }
        add(ReceiptLine.Logo)
        add(ReceiptLine.Blank)
        config?.let { storeHeader(it) }
        add(ReceiptLine.Separator)
        add(ReceiptLine.Text("テスト印刷", 28, bold = true))
        add(ReceiptLine.Separator)
        config?.let { add(ReceiptLine.Row("端末", it.terminal.deviceNo)) }
        add(ReceiptLine.Row("日時", now))
        add(ReceiptLine.Separator)
        repeat(FEED_LINES) { add(ReceiptLine.Blank) }
    }

    /** Under the logo: the store name (large), then the address and the phone number (small). */
    private fun MutableList<ReceiptLine>.storeHeader(config: TerminalConfig) {
        add(ReceiptLine.Text(config.receiptStoreName, 28, bold = true))
        config.merchant.address?.takeIf { it.isNotBlank() }?.let { add(ReceiptLine.Text(it, SMALL_SIZE)) }
        config.merchant.phone?.takeIf { it.isNotBlank() }?.let { add(ReceiptLine.Text("TEL $it", SMALL_SIZE)) }
    }

    /** Blank lines before the logo (top margin). */
    private const val TOP_LINES = 2

    /** Blank lines after the last line, so the text clears the tear-off edge. */
    private const val FEED_LINES = 5
}

/**
 * The Z108 printer through the ZCS SDK (reflection). The SDK draws every appended string
 * itself (a StaticLayout per string on a 384-dot line, TextPaint with the format's size,
 * Typeface.create(DEFAULT, style.ordinal), letter spacing -0.05) and prints the bitmaps on
 * setPrintStart. [preview] draws the same way, so it shows what the paper will look like.
 */
class ReceiptPrinter(private val context: Context) {
    /**
     * Moves the whole print this many mm to the right (negative: to the left), set in the
     * terminal's settings when a printer's head sits off the middle of the paper.
     */
    @Volatile var shiftMm: Int = 0

    /**
     * 用紙幅 80mm, set in the terminal's settings: print 576-dot lines even when the printer does not
     * report itself as an 80 mm one (is80MMPrinter false on some units with an 80 mm head).
     */
    @Volatile var force80mm: Boolean = false

    /** Whether this app put the printer in the 80 mm type, so it is put back when that is turned off. */
    @Volatile private var setWide = false

    companion object {
        private const val TAG = "ReceiptPrinter"
        private const val FMT = "com.zcs.sdk.print.PrnStrFormat"
        private const val STYLE = "com.zcs.sdk.print.PrnTextStyle"

        /** Dots per line of the 58 mm printer (the SDK's default width). */
        const val PAPER_DOTS = 384
        private const val LOGO_DOTS = 320
        /**
         * Every line is laid out as columns of the 384-dot line (the SDK splits it by weight:
         * width = weight / sum × 384). A blank column on each side keeps text off the paper edge:
         * 2 of 48 = 16 dots, about 2 mm, on the left and on the right. These are the weights the
         * printer is known to take; with the print position in the middle they are sent unchanged.
         */
        private const val WEIGHT_MARGIN = 2
        private const val WEIGHT_ROW_LEFT = 19
        private const val WEIGHT_ROW_RIGHT = 25
        private const val WEIGHT_TEXT = 44
        private const val SEPARATOR = "------------------------------"

        /** 1 mm on the 58 mm printer (8 dots per mm). */
        const val DOTS_PER_MM = 8
        /** How far the print can be moved to either side, in mm. */
        const val MAX_SHIFT_MM = 12

        /** Column widths in dots, computed as the SDK does. */
        fun columnDots(weights: IntArray): IntArray = weights.sum().let { sum -> IntArray(weights.size) { (weights[it].toFloat() / sum * PAPER_DOTS).toInt() } }

        /** Dots per line of an 80 mm printer, which the SDK uses once it is switched to that width. */
        const val WIDE_DOTS = 576

        /**
         * Weights for a line moved [mm] to the right (negative: to the left), on a 58 mm line or a
         * [wide] (80 mm) one. On 58 mm in the middle these are the usual weights. Otherwise they are
         * counted in half millimetres (96 = 48 mm, 144 = 72 mm; small whole numbers like the usual
         * ones): each 2 mm margin gives way by the shift, never below half a mm.
         */
        private fun shifted(mm: Int, wide: Boolean, usual: IntArray, inner: (Int) -> IntArray): IntArray {
            if (mm == 0 && !wide) return usual
            val total = if (wide) WIDE_DOTS / 4 else PAPER_DOTS / 4
            val left = (4 + 2 * mm).coerceAtLeast(1)
            val right = (4 - 2 * mm).coerceAtLeast(1)
            return intArrayOf(left, *inner(total - left - right), right)
        }

        fun textWeights(mm: Int, wide: Boolean = false) = shifted(mm, wide, intArrayOf(WEIGHT_MARGIN, WEIGHT_TEXT, WEIGHT_MARGIN)) { intArrayOf(it) }

        fun rowWeights(mm: Int, wide: Boolean = false) = shifted(mm, wide, intArrayOf(WEIGHT_MARGIN, WEIGHT_ROW_LEFT, WEIGHT_ROW_RIGHT, WEIGHT_MARGIN)) { w ->
            val l = w * WEIGHT_ROW_LEFT / (WEIGHT_ROW_LEFT + WEIGHT_ROW_RIGHT)
            intArrayOf(l, w - l)
        }

        /** Lines sent per setPrintStart, as the earlier app did (about 20). */
        private const val LINES_PER_BLOCK = 20

        /** Printer status / result codes of the ZCS SDK (SdkResult; 3 = paper out as the previous app checked). */
        fun describeCode(code: Int): String? = when (code) {
            0 -> "正常"
            3, -1403 -> "用紙切れ"
            -1404 -> "プリンター異常"
            -1405 -> "高温"
            -1406 -> "印刷中"
            -1401 -> "プリンターエラー"
            -1402 -> "パラメーター誤り"
            ZcsSdk.DEVICE_BUSY -> "端末内部の装置を開けません"
            else -> null
        }

        fun isPaperOut(code: Int) = code == 3 || code == -1403
    }

    fun printPayment(p: Payment, config: TerminalConfig, lang: Lang = Lang.JA): PrintResult = print(Receipts.payment(p, config, lang))

    fun printTest(config: TerminalConfig?): PrintResult = print(Receipts.test(config))

    /**
     * 印刷の詳細テスト: runs the printer step by step with the plainest SDK calls (paper feed only, one
     * line of text, a black bar) and returns what the SDK answered to each, with the time it took,
     * so a printer that prints nothing can be told apart from an app that sends nothing.
     */
    fun probe(): List<Pair<String, String>> = ZcsSdk.serial {
        val out = mutableListOf<Pair<String, String>>()
        ZcsSdk.init()
        out += "SDK初期化" to ZcsSdk.lastInit
        val p = ZcsSdk.printer() ?: return@serial out.apply { add("プリンター" to "取得できません") }
        fun step(name: String, block: () -> Any?) {
            val t0 = android.os.SystemClock.elapsedRealtime()
            val r = try {
                when (val v = block()) {
                    is Int -> "結果コード $v" + (describeCode(v)?.let { "（$it）" } ?: "")
                    null -> "完了"
                    else -> v.toString()
                }
            } catch (e: Throwable) { "例外 ${ZcsSdk.describe(e)}" }
            out += name to "$r　${android.os.SystemClock.elapsedRealtime() - t0} ms"
        }
        fun m(n: String, vararg t: Class<*>) = p.javaClass.getMethod(n, *t)
        step("状態") { m("getPrinterStatus").invoke(p) }
        step("プリンター情報") {
            val buf = ByteArray(64)
            val code = m("getPrnInfo", ByteArray::class.java).invoke(p, buf) as Int
            "結果コード $code / " + buf.take(16).joinToString(" ") { "%02X".format(it) }
        }
        step("80mm判定") { m("is80MMPrinter").invoke(p) }
        step("①紙送りだけ") { m("setPrintLine", Int::class.java).invoke(p, 60) }
        step("②文字1行") {
            val fmtClass = Class.forName(FMT)
            val f = fmtClass.getDeclaredConstructor().newInstance()
            fmtClass.getMethod("setTextSize", Int::class.java).invoke(f, 28)
            m("setPrintAppendString", String::class.java, fmtClass).invoke(p, "PRINT TEST 印刷テスト", f)
            m("setPrintStart").invoke(p)
        }
        step("③黒い帯") {
            m("setPrintAppendBitmap", Bitmap::class.java, Layout.Alignment::class.java).invoke(p, blackBar(), Layout.Alignment.ALIGN_CENTER)
            m("setPrintStart").invoke(p)
        }
        step("待機1") { waitIdle(p) }
        // The previous app's way, on a thread of its own: one text line and a black bar, then print.
        step("⑤旧アプリの手順") {
            var r: Any? = null
            val t = Thread {
                r = try {
                    val fmtClass = Class.forName(FMT)
                    val f = fmtClass.getDeclaredConstructor().newInstance()
                    fmtClass.getMethod("setTextSize", Int::class.java).invoke(f, 30)
                    m("setPrintAppendString", String::class.java, fmtClass).invoke(p, "OLD WAY 旧手順", f)
                    m("setPrintAppendBitmap", Bitmap::class.java, Layout.Alignment::class.java).invoke(p, blackBar(), Layout.Alignment.ALIGN_CENTER)
                    m("setPrintStart").invoke(p)
                } catch (e: Throwable) { "例外 ${ZcsSdk.describe(e)}" }
            }
            t.start(); t.join(15_000)
            r
        }
        step("待機2") { waitIdle(p) }
        // Back to the normal (58 mm) print type: the type is kept by the printer, and a label or 80 mm
        // type left by another app would change how the printer handles the lines it gets.
        // No switch to the 58 mm type here: it stays in the printer, and on an 80 mm unit every
        // receipt then came out small and to one side.
        // Print density: the SDK takes 0 (light) to 6 (dark) and keeps it in the printer; neither this
        // app nor the previous one ever set it, so a low value left by another app would stay.
        step("⑧濃度を最大(6)に") { m("setPrintGray", Byte::class.java).invoke(p, 6.toByte()) }
        step("⑨濃度6で黒い帯") { printBar(p, "GRAY 6 濃度最大") }
        step("待機4") { waitIdle(p) }
        step("⑩速度を低速に") {
            val speed = Class.forName("com.zcs.sdk.print.PrnSpeedTypeEnum").getField("LOW_SPEED").get(null)
            m("setPrintSpeed", speed.javaClass).invoke(p, speed)
        }
        step("⑪低速で黒い帯") { printBar(p, "LOW SPEED 低速") }
        step("待機5") { waitIdle(p) }
        step("⑫紙送り") { m("setPrintLine", Int::class.java).invoke(p, 100) }
        out
    }

    private fun printBar(p: Any, label: String): Any? {
        val fmtClass = Class.forName(FMT)
        val f = fmtClass.getDeclaredConstructor().newInstance()
        fmtClass.getMethod("setTextSize", Int::class.java).invoke(f, 30)
        p.javaClass.getMethod("setPrintAppendString", String::class.java, fmtClass).invoke(p, label, f)
        p.javaClass.getMethod("setPrintAppendBitmap", Bitmap::class.java, Layout.Alignment::class.java).invoke(p, blackBar(), Layout.Alignment.ALIGN_CENTER)
        return p.javaClass.getMethod("setPrintStart").invoke(p)
    }

    private fun blackBar(): Bitmap = Bitmap.createBitmap(PAPER_DOTS, 48, Bitmap.Config.ARGB_8888).apply { eraseColor(Color.BLACK) }

    /** Waits (at most 10 s) while the printer answers -1406 (printing); returns its last status. */
    private fun waitIdle(p: Any): String {
        val get = p.javaClass.getMethod("getPrinterStatus")
        var st = get.invoke(p) as Int
        var n = 0
        while (st == -1406 && n < 100) { Thread.sleep(100); st = get.invoke(p) as Int; n++ }
        return "状態 $st" + (describeCode(st)?.let { "（$it）" } ?: "") + "　${n * 100} ms 待機"
    }

    private fun print(lines: List<ReceiptLine>): PrintResult = ZcsSdk.serial {
        val first = printOnSdkThread(lines)
        // -1006: the device node was left busy; clean up, init again and print once more.
        if (first is PrintResult.Error && first.busy && ZcsSdk.recoverFromBusy()) printOnSdkThread(lines) else first
    }

    private fun printOnSdkThread(lines: List<ReceiptLine>): PrintResult {
        ZcsSdk.init()
        val p = ZcsSdk.printer() ?: return PrintResult.Error("プリンターを利用できません（ZCS SDK が見つかりません）")
        var w: Writer? = null
        return try {
            val status = p.javaClass.getMethod("getPrinterStatus").invoke(p) as Int
            if (isPaperOut(status)) return PrintResult.Error("用紙がありません")
            if (status == ZcsSdk.DEVICE_BUSY) return PrintResult.Error("印刷できませんでした（コード $status）", busy = true)
            // An 80 mm printer prints a 384-dot line small and to one side: switch the SDK to the
            // 80 mm width (576 dots) and draw everything 1.5 times as large. When the printer does
            // not say it is one, 用紙幅 80mm in the settings forces the same.
            val reports80 = try { p.javaClass.getMethod("is80MMPrinter").invoke(p) == true } catch (_: Throwable) { false }
            val wide = reports80 || force80mm
            if (wide) {
                // The SDK's own switch: sets the printer's 80 mm type and, when the printer then says
                // it is an 80 mm one, the 576-dot line. Some units were left in the 58 mm type by an
                // earlier 印刷の詳細テスト (its step ⑥, since removed), which this puts back.
                p.javaClass.getMethod("setPrinterWidthType", Boolean::class.java).invoke(p, true)
                val now80 = try { p.javaClass.getMethod("is80MMPrinter").invoke(p) == true } catch (_: Throwable) { false }
                if (!now80) p.javaClass.getMethod("forceAppend80mmContent").invoke(p)
                setWide = true
            } else if (setWide) {
                p.javaClass.getMethod("setPrinterWidthType", Boolean::class.java).invoke(p, false)
                setWide = false
            }
            w = Writer(p, wide)
            lines.forEach(w::add)
            w.flush()
            PrintResult.Success
        } catch (e: PrintFailed) {
            // Retry only when nothing came out yet, so a receipt is never printed twice.
            PrintResult.Error(e.message ?: "印刷できませんでした", busy = e.code == ZcsSdk.DEVICE_BUSY && w?.printed != true)
        } catch (e: Throwable) {
            val why = ZcsSdk.describe(e)
            Log.e(TAG, "print failed: $why")
            PrintResult.Error("印刷できませんでした（$why）")
        }
    }

    private class PrintFailed(message: String, val code: Int) : Exception(message)

    /** Appends lines through the SDK's append calls and prints them in blocks. */
    private inner class Writer(private val p: Any, private val wide: Boolean) {
        private val lineDots = if (wide) WIDE_DOTS else PAPER_DOTS
        private val scale = lineDots.toFloat() / PAPER_DOTS
        private val fmtClass = Class.forName(FMT)
        private val styleClass = Class.forName(STYLE)
        private val aliClass = Layout.Alignment::class.java
        private val addStr = p.javaClass.getMethod("setPrintAppendString", String::class.java, fmtClass)
        private val addStrs = p.javaClass.getMethod(
            "setPrintAppendStrings", Array<String>::class.java, IntArray::class.java,
            java.lang.reflect.Array.newInstance(fmtClass, 0).javaClass,
        )
        private val addBmp = p.javaClass.getMethod("setPrintAppendBitmap", Bitmap::class.java, aliClass)
        private val setStyle = fmtClass.getMethod("setStyle", styleClass)
        private val bold = styleClass.getField("BOLD").get(null)
        private val normal = styleClass.getField("NORMAL").get(null)

        private var lines = 0
        var printed = false

        private fun fmt(size: Int, ali: Layout.Alignment, isBold: Boolean): Any {
            val f = fmtClass.getDeclaredConstructor().newInstance()
            fmtClass.getMethod("setTextSize", Int::class.java).invoke(f, Math.round(size * scale))
            fmtClass.getMethod("setAli", aliClass).invoke(f, ali)
            setStyle.invoke(f, if (isBold) bold else normal)
            return f
        }

        fun add(line: ReceiptLine) {
            when (line) {
                ReceiptLine.Logo -> {
                    val logo = receiptLogo(context, Math.round(LOGO_DOTS * scale)) ?: return
                    // In the middle: the logo as before. Moved: the logo with blank space on one side,
                    // still narrower than the line, so the centred bitmap lands where it should.
                    val pad = (kotlin.math.abs(shiftMm) * DOTS_PER_MM * 2).coerceAtMost(lineDots - 8 - logo.width)
                    val bmp = if (shiftMm == 0 || pad <= 0) logo else Bitmap.createBitmap(logo.width + pad, logo.height, Bitmap.Config.ARGB_8888).also {
                        Canvas(it).apply {
                            drawColor(Color.WHITE)
                            drawBitmap(logo, if (shiftMm > 0) pad.toFloat() else 0f, 0f, null)
                        }
                        logo.recycle()
                    }
                    addBmp.invoke(p, bmp, Layout.Alignment.ALIGN_CENTER)
                    flush()
                    bmp.recycle()
                    return
                }
                is ReceiptLine.Text -> padded(line.text, line.size, line.bold)
                is ReceiptLine.Row -> columns(
                    arrayOf(" ", line.left, line.right, " "),
                    rowWeights(shiftMm, wide),
                    listOf(
                        fmt(line.size, Layout.Alignment.ALIGN_NORMAL, false),
                        fmt(labelSize(line), Layout.Alignment.ALIGN_NORMAL, line.bold),
                        fmt(line.size, Layout.Alignment.ALIGN_OPPOSITE, line.bold),
                        fmt(line.size, Layout.Alignment.ALIGN_NORMAL, false),
                    ),
                )
                ReceiptLine.Separator -> padded(SEPARATOR, 24, false)
                ReceiptLine.Blank -> addStr.invoke(p, " ", fmt(20, Layout.Alignment.ALIGN_CENTER, false))
            }
            if (++lines >= LINES_PER_BLOCK) flush()
        }

        /** Centered text between the side margins. */
        private fun padded(text: String, size: Int, isBold: Boolean) = columns(
            arrayOf(" ", text, " "),
            textWeights(shiftMm, wide),
            listOf(
                fmt(size, Layout.Alignment.ALIGN_NORMAL, false),
                fmt(size, Layout.Alignment.ALIGN_CENTER, isBold),
                fmt(size, Layout.Alignment.ALIGN_NORMAL, false),
            ),
        )

        private fun columns(texts: Array<String>, weights: IntArray, formats: List<Any>) {
            val arr = java.lang.reflect.Array.newInstance(fmtClass, formats.size)
            formats.forEachIndexed { i, f -> java.lang.reflect.Array.set(arr, i, f) }
            addStrs.invoke(p, texts, weights, arr)
        }

        /** Prints what is buffered and checks the SDK's answer. */
        fun flush() {
            val code = p.javaClass.getMethod("setPrintStart").invoke(p) as Int
            lines = 0
            if (code != 0) {
                val what = describeCode(code)?.let { "：$it" } ?: ""
                throw PrintFailed(if (isPaperOut(code)) "用紙がありません" else "印刷できませんでした（コード $code$what）", code)
            }
            printed = true
            Thread.sleep(200)
        }
    }

    /** Draws [lines] the way the SDK renders them, one dot per pixel (384 wide). */
    fun preview(lines: List<ReceiptLine>): Bitmap {
        val parts = lines.map { line ->
            when (line) {
                ReceiptLine.Logo -> receiptLogo(context)
                is ReceiptLine.Text -> columnsBitmap(
                    listOf(line.text), textWeights(0), line.size,
                    listOf(Layout.Alignment.ALIGN_CENTER), line.bold,
                )
                is ReceiptLine.Row -> columnsBitmap(
                    listOf(line.left, line.right), rowWeights(0), line.size,
                    listOf(Layout.Alignment.ALIGN_NORMAL, Layout.Alignment.ALIGN_OPPOSITE), line.bold, sizes = listOf(labelSize(line), line.size),
                )
                ReceiptLine.Separator -> columnsBitmap(
                    listOf(SEPARATOR), textWeights(0), 24,
                    listOf(Layout.Alignment.ALIGN_CENTER), false,
                )
                ReceiptLine.Blank -> layoutBitmap(" ", 20, Layout.Alignment.ALIGN_CENTER, false, PAPER_DOTS)
            }
        }.filterNotNull()
        val out = Bitmap.createBitmap(PAPER_DOTS, parts.sumOf { it.height }.coerceAtLeast(1), Bitmap.Config.ARGB_8888)
        val c = Canvas(out)
        c.drawColor(Color.WHITE)
        var y = 0f
        for (b in parts) {
            c.drawBitmap(b, ((PAPER_DOTS - b.width) / 2).toFloat(), y, null)
            y += b.height
        }
        return out
    }

    /** The label of a row: the row size, or the value's size when that is smaller. */
    private fun labelSize(line: ReceiptLine.Row) = minOf(line.size, ROW_SIZE)

    private fun layout(text: String, size: Int, ali: Layout.Alignment, bold: Boolean, width: Int): StaticLayout {
        val paint = TextPaint().apply {
            color = Color.BLACK
            textSize = size.toFloat()
            typeface = Typeface.create(Typeface.DEFAULT, if (bold) Typeface.BOLD else Typeface.NORMAL)
            letterSpacing = -0.05f
            isAntiAlias = true
        }
        @Suppress("DEPRECATION")
        return StaticLayout(text, paint, width, ali, 1f, 0f, false)
    }

    /** Inner columns between the two margin columns, as the SDK lays them out side by side. */
    private fun columnsBitmap(
        texts: List<String>, weights: IntArray, size: Int, alis: List<Layout.Alignment>, bold: Boolean,
        sizes: List<Int> = texts.map { size },
    ): Bitmap {
        val dots = columnDots(weights)
        val layouts = texts.mapIndexed { i, t -> layout(t, sizes[i], alis[i], bold, dots[i + 1]) }
        val height = layouts.maxOf { it.height }
        val b = Bitmap.createBitmap(PAPER_DOTS, maxOf(height, 1), Bitmap.Config.ARGB_8888)
        Canvas(b).apply {
            drawColor(Color.WHITE)
            var x = dots[0]
            layouts.forEachIndexed { i, l ->
                save(); translate(x.toFloat(), 0f); l.draw(this); restore()
                x += dots[i + 1]
            }
        }
        return b
    }

    private fun layoutBitmap(text: String, size: Int, ali: Layout.Alignment, bold: Boolean, width: Int): Bitmap {
        val l = layout(text, size, ali, bold, width)
        val b = Bitmap.createBitmap(width, maxOf(l.height, 1), Bitmap.Config.ARGB_8888)
        Canvas(b).apply { drawColor(Color.WHITE); l.draw(this) }
        return b
    }
}

/**
 * The みなペイ Crypto logo for the thermal printer: trimmed to its drawn area, scaled to
 * [width] dots and reduced to pure black and white (a thermal head has no grey; light colours
 * such as the yellow and green letters would otherwise vanish). White stays white, so the
 * "m" inside the red square stays readable.
 */
fun receiptLogo(context: Context, width: Int = 320): Bitmap? = try {
    val src = BitmapFactory.decodeResource(context.resources, R.drawable.ic_minapay_logo)
    val px = IntArray(src.width * src.height).also { src.getPixels(it, 0, src.width, 0, 0, src.width, src.height) }
    fun ink(c: Int): Boolean {
        if (Color.alpha(c) < 128) return false
        val lum = 0.299 * Color.red(c) + 0.587 * Color.green(c) + 0.114 * Color.blue(c)
        return lum < 235
    }
    var x0 = src.width; var y0 = src.height; var x1 = -1; var y1 = -1
    for (y in 0 until src.height) for (x in 0 until src.width) {
        if (ink(px[y * src.width + x])) { if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y }
    }
    if (x1 < x0) null else {
        val cropped = Bitmap.createBitmap(src, x0, y0, x1 - x0 + 1, y1 - y0 + 1)
        val h = cropped.height * width / cropped.width
        val scaled = Bitmap.createScaledBitmap(cropped, width, h, true)
        val sp = IntArray(width * h).also { scaled.getPixels(it, 0, width, 0, 0, width, h) }
        for (i in sp.indices) sp[i] = if (ink(sp[i])) Color.BLACK else Color.WHITE
        val out = Bitmap.createBitmap(width, h, Bitmap.Config.ARGB_8888)
        out.setPixels(sp, 0, width, 0, 0, width, h)
        if (cropped !== src) cropped.recycle()
        if (scaled !== cropped) scaled.recycle()
        src.recycle()
        out
    }
} catch (_: Throwable) { null }
