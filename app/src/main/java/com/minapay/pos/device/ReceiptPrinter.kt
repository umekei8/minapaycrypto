package com.minapay.pos.device

import android.content.Context
import android.graphics.Bitmap
import android.graphics.Canvas
import android.graphics.ColorMatrix
import android.graphics.ColorMatrixColorFilter
import android.graphics.Paint
import android.util.Log
import com.minapay.pos.R
import com.minapay.pos.data.Payment
import com.minapay.pos.data.TerminalConfig
import com.minapay.pos.util.Format

sealed class PrintResult {
    data object Success : PrintResult()
    data class Error(val message: String, val busy: Boolean = false) : PrintResult()
}

/**
 * The Z108 printer through the ZCS SDK (reflection). Prints the receipt (お支払い完了) and the
 * slip for a received but not yet confirmed payment (受付控え). Customer-facing: the
 * merchant's receiving amount and fee rates are never printed.
 */
class ReceiptPrinter(private val context: Context) {
    companion object {
        private const val TAG = "ReceiptPrinter"
        private const val FMT = "com.zcs.sdk.print.PrnStrFormat"

        /** Printer status / result codes of the ZCS SDK (SdkResult; 3 = paper out as the previous app checked). */
        fun describeCode(code: Int): String? = when (code) {
            0 -> "正常"
            3, -1403 -> "用紙切れ"
            -1404 -> "プリンター異常"
            -1405 -> "高温"
            -1406 -> "印刷中"
            -1401 -> "プリンターエラー"
            -1402 -> "パラメーター誤り"
            else -> null
        }

        fun isPaperOut(code: Int) = code == 3 || code == -1403
    }

    fun printPayment(p: Payment, config: TerminalConfig): PrintResult = print { w ->
        val slip = !p.isDone
        w.logo()
        w.center(config.merchant.storeName, 26, bold = true)
        config.merchant.address?.takeIf { it.isNotBlank() }?.let { w.center(it, 20) }
        w.sep()
        if (slip) {
            w.center("受付控え", 28, bold = true)
            w.center("承認の確定前です", 20)
            w.sep()
        }
        if (!p.livemode) {
            w.center("［テスト決済］", 26, bold = true)
            w.sep()
        }
        w.row(Format.dateTime(p.confirmedAt ?: p.detectedAt ?: p.created), config.terminal.deviceNo)
        w.row("決済ID", p.id)
        w.sep()
        val fee = p.platformFee
        if (fee != null && fee.payer == "customer" && fee.amountJpy > 0) {
            w.row("商品代金", Format.yen(p.amountJpy))
            w.row("利用料（税込）", Format.yen(fee.amountJpy))
        }
        w.row("金額", Format.yen(p.totalJpy), bold = true)
        w.row("通貨", p.currency ?: "—")
        w.row("数量", "${Format.crypto(p.cryptoAmount)} ${p.currency ?: ""}")
        w.row("レート", "1 ${p.currency ?: ""} ${Format.rate(p.rateJpy)}")
        w.row("状態", Format.status(p.status))
        p.transactions?.firstOrNull()?.let { w.row("TxID", Format.shortHash(it.txHash)) }
        w.sep()
        w.blank()
        w.center("ありがとうございました", 28, bold = true)
        w.center("みなペイ Crypto", 20)
        w.feed()
    }

    fun printTest(config: TerminalConfig?): PrintResult = print { w ->
        w.logo()
        w.center("テスト印刷", 28, bold = true)
        w.sep()
        config?.let {
            w.row("店舗", it.merchant.storeName)
            w.row("端末", it.terminal.deviceNo)
        }
        w.row("日時", Format.now())
        w.sep()
        w.feed()
    }

    private fun print(block: (Writer) -> Unit): PrintResult = ZcsSdk.serial {
        val first = printOnSdkThread(block)
        // -1006: the device node was left busy; clean up, init again and print once more.
        if (first is PrintResult.Error && first.busy && ZcsSdk.recoverFromBusy()) printOnSdkThread(block) else first
    }

    private fun printOnSdkThread(block: (Writer) -> Unit): PrintResult {
        ZcsSdk.init()
        val p = ZcsSdk.printer() ?: return PrintResult.Error("プリンターを利用できません（ZCS SDK が見つかりません）")
        var w: Writer? = null
        return try {
            val status = p.javaClass.getMethod("getPrinterStatus").invoke(p) as Int
            if (isPaperOut(status)) return PrintResult.Error("用紙がありません")
            if (status == ZcsSdk.DEVICE_BUSY) return PrintResult.Error("印刷できませんでした（コード $status）", busy = true)
            w = Writer(p)
            block(w)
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

    /** Line-by-line receipt writer over the SDK's append/print calls. */
    private inner class Writer(private val p: Any) {
        private val fmtClass = Class.forName(FMT)
        private val aliClass = Class.forName("android.text.Layout\$Alignment")
        private val left = aliClass.enumConstants!![0]
        private val right = aliClass.enumConstants!![1]
        private val center = aliClass.enumConstants!![2]
        private val addStr = p.javaClass.getMethod("setPrintAppendString", String::class.java, fmtClass)
        private val addStrs = p.javaClass.getMethod(
            "setPrintAppendStrings", Array<String>::class.java, IntArray::class.java,
            java.lang.reflect.Array.newInstance(fmtClass, 0).javaClass,
        )
        private val addBmp = runCatching { p.javaClass.getMethod("setPrintAppendBitmap", Bitmap::class.java, aliClass) }.getOrNull()

        private fun fmt(size: Int, ali: Any, bold: Boolean = false): Any {
            val f = fmtClass.getDeclaredConstructor().newInstance()
            fmtClass.getMethod("setTextSize", Int::class.java).invoke(f, size)
            fmtClass.getMethod("setAli", aliClass).invoke(f, ali)
            runCatching {
                val style = fmtClass.getMethod("getStyle").invoke(f)
                Class.forName("com.zcs.sdk.print.PrnTextStyle").getMethod("setFakeBoldText", Boolean::class.java).invoke(style, bold)
            }
            return f
        }

        fun center(t: String, size: Int, bold: Boolean = false) {
            addStr.invoke(p, t, fmt(size, center, bold))
            counted()
        }
        fun blank() = center(" ", 20)
        fun sep() = center("--------------------------------", 24)

        fun row(l: String, r: String, bold: Boolean = false) {
            val arr = java.lang.reflect.Array.newInstance(fmtClass, 2)
            java.lang.reflect.Array.set(arr, 0, fmt(22, left, bold))
            java.lang.reflect.Array.set(arr, 1, fmt(22, right, bold))
            addStrs.invoke(p, arrayOf(l, r), intArrayOf(4, 6), arr)
            counted()
        }

        fun logo() {
            val add = addBmp ?: return
            val bmp = logoBitmap() ?: return
            add.invoke(p, bmp, center)
            flush()
            bmp.recycle()
        }

        fun feed() = repeat(5) { blank() }

        private var lines = 0
        var printed = false

        /** Prints what is buffered. The previous app printed in blocks of about 20 lines; so does this. */
        fun flush() {
            val code = p.javaClass.getMethod("setPrintStart").invoke(p) as Int
            lines = 0
            if (code == 0) printed = true
            if (code != 0) {
                val what = describeCode(code)?.let { "：$it" } ?: ""
                throw PrintFailed(if (isPaperOut(code)) "用紙がありません" else "印刷できませんでした（コード $code$what）", code)
            }
            Thread.sleep(200)
        }

        private fun counted() {
            if (++lines >= 20) flush()
        }
    }

    private fun logoBitmap(): Bitmap? = try {
        val d = context.resources.getDrawable(R.drawable.ic_minapay_logo, null)
        val w = 280
        val h = d.intrinsicHeight * w / d.intrinsicWidth
        val out = Bitmap.createBitmap(w, h, Bitmap.Config.ARGB_8888)
        val c = Canvas(out)
        c.drawColor(android.graphics.Color.WHITE)
        val color = Bitmap.createBitmap(w, h, Bitmap.Config.ARGB_8888)
        d.setBounds(0, 0, w, h)
        d.draw(Canvas(color))
        c.drawBitmap(color, 0f, 0f, Paint().apply { colorFilter = ColorMatrixColorFilter(ColorMatrix().apply { setSaturation(0f) }) })
        color.recycle()
        out
    } catch (_: Throwable) { null }
}
