package com.minapay.pos.device

import android.content.Context
import android.graphics.Bitmap
import android.graphics.Canvas
import android.graphics.Color
import android.graphics.Paint
import android.graphics.RectF
import com.minapay.pos.R
import com.minapay.pos.util.Format

/**
 * What the customer display (800×1280, portrait) shows. Customer-facing: never the merchant's
 * receiving amount, fee rates or wallet text. The platform fee appears only when the customer
 * pays it, as a line of the price breakdown.
 */
sealed class CustomerView {
    data class Idle(val storeName: String, val currencies: List<String>) : CustomerView()
    data class Input(val price: Price, val currency: String?, val estimate: String?) : CustomerView()
    data class Qr(val price: Price, val currency: String, val cryptoAmount: String, val qr: Bitmap, val hint: String) : CustomerView()
    data class Received(val currency: String, val cryptoAmount: String) : CustomerView()
    data class Done(val currency: String, val cryptoAmount: String) : CustomerView()
}

/** Price as the customer sees it. [feeJpy] > 0 only when the customer pays the platform fee. */
data class Price(val amountJpy: Long, val feeJpy: Long, val totalJpy: Long)

class CustomerDisplay(private val context: Context) {
    private companion object {
        const val W = 800
        const val H = 1280
        val INK = Color.parseColor("#1E2027")
        val MID = Color.parseColor("#5A5D6C")
        val LIGHT = Color.parseColor("#9B9EAC")
        val RED = Color.parseColor("#E31E52")
        val GREEN = Color.parseColor("#16A34A")
        val BLUE = Color.parseColor("#2563EB")
        val LINE = Color.parseColor("#DDDDDD")
    }

    @Volatile private var last: CustomerView? = null

    /**
     * Draws and shows [view]; repeated identical views are skipped. The SDK scales the bitmap to
     * fit 480×480 (keeping its proportions) and sends it as JPEG (the "large screen" path, as the
     * earlier app did). The answer code is kept for the diagnosis screen.
     */
    fun show(view: CustomerView) {
        if (view == last) return
        last = view
        val sys = ZcsSdk.sys() ?: return
        val executor = ZcsSdk.executor() ?: return
        val bmp = render(view)
        executor.execute {
            // Never before a successful sdkInit; the queue starts with it (ZcsSdk.startInit).
            // When skipped, forget the view so the next update sends it again.
            if (!ZcsSdk.isInitialized) {
                if (last == view) last = null
                return@execute
            }
            ZcsSdk.lastDisplay = try {
                val code = sys.javaClass.getMethod("showBitmapOnSecondaryScreen", Bitmap::class.java, Boolean::class.java)
                    .invoke(sys, bmp, true) as Int
                if (code != 0 && last == view) last = null
                "結果コード $code"
            } catch (e: Throwable) {
                if (last == view) last = null
                "例外 ${ZcsSdk.describe(e)}"
            }
        }
    }

    /** Hands the display back to the system (app in the background), as the previous app did. */
    fun release() {
        last = null
        val sys = ZcsSdk.sys() ?: return
        ZcsSdk.executor()?.execute {
            if (ZcsSdk.isInitialized) runCatching { sys.javaClass.getMethod("showLcdMainScreen").invoke(sys) }
        }
    }

    fun render(view: CustomerView): Bitmap {
        val bmp = Bitmap.createBitmap(W, H, Bitmap.Config.ARGB_8888)
        val c = Canvas(bmp)
        c.drawColor(Color.WHITE)
        when (view) {
            is CustomerView.Idle -> idle(c, view)
            is CustomerView.Input -> input(c, view)
            is CustomerView.Qr -> qr(c, view)
            is CustomerView.Received -> result(c, view.currency, view.cryptoAmount, "◔", BLUE, "送金を受け付けました",
                listOf("ブロックチェーンの承認を確認中です。", "このままお帰りいただけます。"))
            is CustomerView.Done -> result(c, view.currency, view.cryptoAmount, "✓", GREEN, "お支払い完了", listOf("ありがとうございました"))
        }
        return bmp
    }

    private fun paint(color: Int, size: Float, bold: Boolean = false, align: Paint.Align = Paint.Align.CENTER) =
        Paint(Paint.ANTI_ALIAS_FLAG).apply { this.color = color; textSize = size; textAlign = align; isFakeBoldText = bold }

    private fun Canvas.center(t: String, y: Float, color: Int, size: Float, bold: Boolean = false) = drawText(t, W / 2f, y, paint(color, size, bold))

    private fun header(c: Canvas) {
        c.drawRect(0f, 0f, W.toFloat(), 96f, Paint().apply { color = RED })
        drawable(c, R.drawable.ic_minapay_logo, W / 2f, 48f, 360f, 72f)
    }

    private fun drawable(c: Canvas, id: Int, cx: Float, cy: Float, maxW: Float, maxH: Float) {
        try {
            val d = context.resources.getDrawable(id, null)
            val scale = minOf(maxW / d.intrinsicWidth, maxH / d.intrinsicHeight)
            val w = d.intrinsicWidth * scale
            val h = d.intrinsicHeight * scale
            d.setBounds((cx - w / 2).toInt(), (cy - h / 2).toInt(), (cx + w / 2).toInt(), (cy + h / 2).toInt())
            d.draw(c)
        } catch (_: Throwable) {
        }
    }

    private fun coin(c: Canvas, code: String, cx: Float, cy: Float, size: Float) {
        val id = coinIcon(code) ?: return
        drawable(c, id, cx, cy, size, size)
    }

    /** Coin icon + amount + code on one centred line. */
    private fun amountLine(c: Canvas, code: String, amount: String, y: Float, size: Float) {
        val text = "$amount $code"
        val p = paint(INK, size, true, Paint.Align.LEFT)
        val icon = size * 0.9f
        val total = icon + 14f + p.measureText(text)
        val x = W / 2f - total / 2f
        coin(c, code, x + icon / 2f, y - size * 0.35f, icon)
        c.drawText(text, x + icon + 14f, y, p)
    }

    /** Breakdown shown only when the customer pays the platform fee. Returns the next y. */
    private fun feeRows(c: Canvas, price: Price, top: Float): Float {
        var y = top
        fun row(label: String, value: String, bold: Boolean, size: Float) {
            c.drawText(label, 120f, y, paint(if (bold) INK else MID, size, bold, Paint.Align.LEFT))
            c.drawText(value, W - 120f, y, paint(if (bold) INK else MID, size, bold, Paint.Align.RIGHT))
            y += size + 22f
        }
        row("商品代金", Format.yen(price.amountJpy), false, 32f)
        row("利用料（税込）", Format.yen(price.feeJpy), false, 32f)
        c.drawLine(120f, y - 38f, W - 120f, y - 38f, Paint().apply { color = LINE; strokeWidth = 2f })
        y += 12f
        row("お支払い合計", Format.yen(price.totalJpy), true, 40f)
        return y
    }

    private fun idle(c: Canvas, v: CustomerView.Idle) {
        drawable(c, R.drawable.ic_minapay_logo, W / 2f, 470f, W * 0.7f, 220f)
        c.center("いらっしゃいませ", 680f, INK, 52f, true)
        c.center("暗号資産でお支払いいただけます", 750f, MID, 32f)
        val size = 72f
        val gap = 24f
        val total = v.currencies.size * size + (v.currencies.size - 1).coerceAtLeast(0) * gap
        var x = W / 2f - total / 2f + size / 2f
        v.currencies.forEach { coin(c, it, x, 860f, size); x += size + gap }
        c.center(v.storeName, H - 80f, LIGHT, 28f)
    }

    private fun input(c: Canvas, v: CustomerView.Input) {
        header(c)
        c.center("お支払い金額", 300f, MID, 36f)
        c.center(Format.yen(v.price.totalJpy), 420f, INK, 110f, true)
        var y = 520f
        if (v.price.feeJpy > 0) y = feeRows(c, v.price, y + 10f) + 10f
        if (v.currency != null) {
            amountLine(c, v.currency, v.estimate?.let(Format::crypto) ?: "—", y + 90f, 60f)
            c.center("目安の数量です（QR表示時に確定）", y + 160f, LIGHT, 28f)
        }
    }

    private fun qr(c: Canvas, v: CustomerView.Qr) {
        header(c)
        var y = 170f
        if (v.price.feeJpy > 0) {
            y = feeRows(c, v.price, y)
        } else {
            c.center(Format.yen(v.price.totalJpy) + " のお支払い", y, MID, 36f)
            y += 30f
        }
        amountLine(c, v.currency, Format.crypto(v.cryptoAmount), y + 70f, 56f)
        val size = (H - (y + 110f) - 170f).coerceAtMost(620f)
        val left = (W - size) / 2f
        val top = y + 110f
        c.drawBitmap(v.qr, null, RectF(left, top, left + size, top + size), Paint().apply { isFilterBitmap = false })
        c.center("スマホのウォレットで読み取ってください", top + size + 60f, INK, 32f, true)
        c.center(v.hint, top + size + 110f, MID, 28f)
    }

    private fun result(c: Canvas, code: String, amount: String, mark: String, color: Int, title: String, lines: List<String>) {
        header(c)
        c.center(mark, 480f, color, 200f, true)
        c.center(title, 620f, INK, 56f, true)
        amountLine(c, code, Format.crypto(amount), 740f, 52f)
        lines.forEachIndexed { i, t -> c.center(t, 840f + i * 50f, MID, 32f) }
    }
}

fun coinIcon(code: String): Int? = when (code) {
    "BTC" -> R.drawable.ic_btc
    "ETH" -> R.drawable.ic_eth
    "SOL" -> R.drawable.ic_sol
    "XRP" -> R.drawable.ic_xrp
    "JPYC" -> R.drawable.ic_jpyc
    else -> null
}
