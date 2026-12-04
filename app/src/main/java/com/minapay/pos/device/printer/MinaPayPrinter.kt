package com.minapay.pos.device.printer

import android.content.Context
import android.graphics.*
import android.util.Log
import com.minapay.pos.R
import com.minapay.pos.data.model.DemoConfig
import com.minapay.pos.data.model.Payment
import java.text.SimpleDateFormat
import java.util.*

private const val TAG = "MinaPayPrinter"

sealed class PrintResult {
    object Success : PrintResult()
    data class Error(val message: String) : PrintResult()
}

class MinaPayPrinter(private val context: Context) {

    private var printer: Any? = null
    val isSdkAvailable: Boolean

    private val FMT  = "com.zcs.sdk.print.PrnStrFormat"
    private val ALI  = "android.text.Layout\$Alignment"
    private val PAPER_OUT = 3

    init {
        isSdkAvailable = try {
            val dm = Class.forName("com.zcs.sdk.DriverManager")
                .getMethod("getInstance").invoke(null)
            printer = dm.javaClass.getMethod("getPrinter").invoke(dm)
            Log.i(TAG, "ZCS Printer OK")
            true
        } catch (e: Exception) { Log.w(TAG, "SDK N/A: ${e.message}"); false }
    }

    private fun logoBitmap(): Bitmap? = try {
        val src = context.resources.getDrawable(R.drawable.ic_minapay_logo, null)
        val lw  = 250
        val lh  = src.intrinsicHeight * lw / src.intrinsicWidth
        val bmp = Bitmap.createBitmap(lw, lh, Bitmap.Config.ARGB_8888)
        src.setBounds(0, 0, lw, lh); src.draw(Canvas(bmp))
        val gray = Bitmap.createBitmap(lw, lh, Bitmap.Config.ARGB_8888)
        Canvas(gray).drawBitmap(bmp, 0f, 0f, Paint().apply {
            colorFilter = ColorMatrixColorFilter(ColorMatrix().also { it.setSaturation(0f) })
        })
        bmp.recycle()
        gray
    } catch (e: Exception) { Log.w(TAG, "Logo: ${e.message}"); null }

    fun printReceipt(payment: Payment, config: DemoConfig): PrintResult {
        if (!isSdkAvailable || printer == null)
            return PrintResult.Error("プリンターSDKが利用できません")

        return try {
            val p        = printer!!
            val fmtClass = Class.forName(FMT)
            val aliClass = Class.forName(ALI)

            val status = p.javaClass.getMethod("getPrinterStatus").invoke(p) as Int
            if (status == PAPER_OUT) return PrintResult.Error("用紙がありません")

            val aliN = aliClass.enumConstants!![0]  // ALIGN_NORMAL   = left
            val aliR = aliClass.enumConstants!![1]  // ALIGN_OPPOSITE = right
            val aliC = aliClass.enumConstants!![2]  // ALIGN_CENTER   = center

            fun fmt(size: Int, ali: Any, bold: Boolean = false): Any {
                val f = fmtClass.newInstance()
                fmtClass.getMethod("setTextSize", Int::class.java).invoke(f, size)
                fmtClass.getMethod("setAli", aliClass).invoke(f, ali)
                try {
                    val st = Class.forName("com.zcs.sdk.print.PrnTextStyle")
                    val s  = fmtClass.getMethod("getStyle").invoke(f)
                    st.getMethod("setFakeBoldText", Boolean::class.java).invoke(s, bold)
                } catch (_: Exception) {}
                return f
            }

            // All output uses addStr (single full-width line)
            // Alignment is controlled via aliC (center), aliN (left), aliR (right)
            val addStr  = p.javaClass.getMethod(
                "setPrintAppendString", String::class.java, fmtClass)
            val fArrCls = java.lang.reflect.Array.newInstance(fmtClass, 0).javaClass
            val addStrs = p.javaClass.getMethod(
                "setPrintAppendStrings", Array<String>::class.java, IntArray::class.java, fArrCls)
            val addBmp = try {
                p.javaClass.getMethod("setPrintAppendBitmap", Bitmap::class.java, aliClass)
            } catch (_: Exception) { null }
            val doPrint = { p.javaClass.getMethod("setPrintStart").invoke(p) }

            // Font definitions
            val fBigC  = fmt(30, aliC, true)   // large, center
            val fHdrC  = fmt(26, aliC, true)   // header, center
            val fCtrN  = fmt(24, aliC)         // center, normal
            val fCtrS  = fmt(20, aliC)         // center, small
            val fSepF  = fmt(16, aliC)         // separator only (center, full width)
            val fLeft  = fmt(24, aliN)         // left
            val fLeftB = fmt(24, aliN, true)   // left, bold
            val fRight = fmt(24, aliR)         // right
            val fRightB= fmt(24, aliR, true)   // right, bold
            val fSmall = fmt(20, aliN)         // left, small

            fun s(t: String, f: Any) = addStr.invoke(p, t, f)
            fun br()  = s("", fCtrS)

            // Two-column print (left: label, right: value on the same line)
            fun fArr(vararg fs: Any): Any {
                val arr = java.lang.reflect.Array.newInstance(fmtClass, fs.size)
                fs.forEachIndexed { i, v -> java.lang.reflect.Array.set(arr, i, v) }
                return arr
            }
            fun row(left: String, right: String,
                    lf: Any = fLeft, rf: Any = fRight) {
                addStrs.invoke(p, arrayOf(left, right), intArrayOf(5, 5), fArr(lf, rf))
            }
            fun rowB(left: String, right: String) = row(left, right, fLeftB, fRightB)
            fun sep() = s("==================================================", fSepF)  // full-width 48 chars
            fun sep2()= s("--------------------------------------------------", fSepF)  // full-width 48 chars

            val date = SimpleDateFormat("yyyy/MM/dd  HH:mm", Locale.JAPAN)
                .format(Date(payment.confirmedAt ?: System.currentTimeMillis()))
            val sym  = payment.cryptoCurrency.symbol
            val name = payment.cryptoCurrency.displayName
            val total= payment.fiatAmount + payment.operatorFeeJpy

            val feeR  = java.math.BigDecimal("6.5")
                .divide(java.math.BigDecimal("106.5"), 8, java.math.RoundingMode.HALF_UP)
            val cFee  = payment.cryptoAmount.multiply(feeR)
                .setScale(8, java.math.RoundingMode.HALF_UP)
            val cNet  = payment.cryptoAmount.subtract(cFee)
                .setScale(8, java.math.RoundingMode.HALF_UP)

            // ═══════════════════════════════════════
            // Block 1: Header (all single-column, centered)
            br()
            val logo = logoBitmap()
            if (logo != null && addBmp != null) {
                try { addBmp.invoke(p, logo, aliC) }
                catch (_: Exception) { s("みなペイ Crypto POS", fBigC) }
                logo.recycle()
            } else {
                s("みなペイ Crypto POS", fBigC)
            }
            br()
            sep()                              // === (single-column, full-width, centered)
            s("領  収  書", fBigC)             // (single-column, full-width, centered)
            sep()                              // === (single-column, full-width, centered)
            br()
            // Date/time (centered)
            s(date, fCtrN)
            br()
            // Store info (left-aligned)
            s("加盟店：${config.merchantName}", fLeft)
            s("端末ID：${config.terminalId}", fSmall)
            br()

            doPrint(); Thread.sleep(200)

            // ═══════════════════════════════════════
            // Block 2: Crypto asset
            sep2()
            s("お支払い暗号資産", fHdrC)        // (single-column, centered)
            br()
            s(payment.cryptoAmount.stripTrailingZeros().toPlainString(), fBigC)  // (single-column, centered, large)
            s("$sym  ($name)", fCtrN)           // (single-column, centered)
            br()
            sep2()
            // Breakdown (label left, value right → use right-aligned font via addStr)
            row("加盟店受取",   cNet.stripTrailingZeros().toPlainString() + " $sym")
            br()
            row("手数料 (6.5%)", "+${cFee.stripTrailingZeros().toPlainString()} $sym")
            sep2()
            rowB("送金合計", "${payment.cryptoAmount.stripTrailingZeros().toPlainString()} $sym")
            br()

            doPrint(); Thread.sleep(200)

            // ═══════════════════════════════════════
            // Block 3: Reference price & transaction info
            sep()
            s("参考価格（円換算）", fHdrC)       // (single-column, centered)
            s("※決済時レートによる参考価格です", fCtrS)
            br()
            row("商品金額",      "¥${"%,d".format(payment.fiatAmount)}")
            br()
            row("手数料 (6.5%)", "+¥${"%,d".format(payment.operatorFeeJpy)}")
            sep2()
            rowB("お客様合計",   "¥${"%,d".format(total)}")
            br()
            sep()
            br()
            s("取引情報", fHdrC)                // (single-column, centered)
            br()
            s("Transaction ID", fSmall)
            s(payment.txHash ?: "---", fSmall)
            br()
            row("確認数", "${payment.confirmations} 承認")
            br()
            sep()

            if (payment.isDemoConfirmed) {
                br()
                s("[ D E M O  M O D E ]", fHdrC)  // (single-column, centered)
                s("実際の決済ではありません", fCtrS)
                br()
                sep()
            }

            doPrint(); Thread.sleep(200)

            // ═══════════════════════════════════════
            // Block 4: Footer (all single-column, centered)
            br(); br()
            s("ありがとうございました", fBigC)   // (single-column, centered)
            br()
            s("みなペイ Crypto", fCtrS)         // (single-column, centered)
            br(); br(); br(); br(); br(); br()

            doPrint()
            Log.i(TAG, "Print success")
            PrintResult.Success

        } catch (e: Exception) {
            Log.e(TAG, "Print error: ${e.javaClass.simpleName}: ${e.message}", e)
            PrintResult.Error("印字エラー: ${e.message}")
        }
    }
}
