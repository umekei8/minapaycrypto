package com.minapay.pos.device

import android.content.Context
import android.graphics.Bitmap
import android.graphics.Canvas
import android.graphics.Color
import android.graphics.Paint
import android.graphics.RectF
import com.minapay.pos.R
import com.minapay.pos.util.Format
import com.minapay.pos.util.Lang

/**
 * What the customer display (480×480 square) shows. Customer-facing: never the merchant's
 * receiving amount, fee rates or wallet text. The platform fee appears only when the customer
 * pays it, as a line of the price breakdown.
 */
sealed class CustomerView {
    abstract val lang: Lang
    data class Idle(val storeName: String, val currencies: List<String>, override val lang: Lang = Lang.JA) : CustomerView()
    data class Input(val price: Price, val currency: String?, val estimate: String?, override val lang: Lang = Lang.JA) : CustomerView()
    data class Qr(val price: Price, val currency: String, val cryptoAmount: String, val qr: Bitmap, val hint: String, override val lang: Lang = Lang.JA) : CustomerView()
    data class Received(val currency: String, val cryptoAmount: String, override val lang: Lang = Lang.JA) : CustomerView()
    data class Done(val currency: String, val cryptoAmount: String, override val lang: Lang = Lang.JA) : CustomerView()
    data class Short(val currency: String, val missing: String, override val lang: Lang = Lang.JA) : CustomerView()
}

/** Price as the customer sees it. [feeJpy] > 0 only when the customer pays the platform fee. */
data class Price(val amountJpy: Long, val feeJpy: Long, val totalJpy: Long)

class CustomerDisplay(private val context: Context) {
    private companion object {
        /**
         * The customer screen is a 480×480 square: the SDK scales a bitmap so that it covers
         * 480×480 and the panel shows that square (an 800×1280 picture lost its lower part).
         */
        const val W = 480
        const val H = 480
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
     * Draws and shows [view]; repeated identical views are skipped. The bitmap is drawn at the
     * panel's 480×480 and sent as JPEG (the "large screen" path, as the earlier app did).
     * The answer code is kept for the diagnosis screen.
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
            if (!ZcsSdk.retryInitIfDue()) {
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
            is CustomerView.Received -> view.lang.let { l ->
                result(c, view.currency, view.cryptoAmount, "◔", BLUE, l.t("送金を受け付けました", "Transfer received"),
                    listOf(l.t("ブロックチェーンの承認を確認中です。", "Waiting for blockchain confirmation."), l.t("このままお帰りいただけます。", "You may leave now.")))
            }
            is CustomerView.Short -> view.lang.let { l ->
                result(c, view.currency, view.missing, "!", RED, l.t("送金額が不足しています", "Amount is short"),
                    listOf(l.t("上の数量ちょうどを追加で送金してください。", "Please send exactly the amount above."), l.t("お支払いはまだ完了していません。", "Payment is not complete yet.")))
            }
            is CustomerView.Done -> result(c, view.currency, view.cryptoAmount, "✓", GREEN, view.lang.t("お支払い完了", "Payment complete"),
                if (view.lang == Lang.EN) listOf("Thank you") else listOf("ありがとうございました", "Thank you"))
        }
        return bmp
    }

    private fun paint(color: Int, size: Float, bold: Boolean = false, align: Paint.Align = Paint.Align.CENTER) =
        Paint(Paint.ANTI_ALIAS_FLAG).apply { this.color = color; textSize = size; textAlign = align; isFakeBoldText = bold }

    private fun Canvas.center(t: String, y: Float, color: Int, size: Float, bold: Boolean = false) = drawText(t, W / 2f, y, paint(color, size, bold))

    private fun header(c: Canvas) {
        c.drawRect(0f, 0f, W.toFloat(), 52f, Paint().apply { color = RED })
        c.drawRoundRect(RectF(W / 2f - 110f, 7f, W / 2f + 110f, 45f), 8f, 8f, Paint(Paint.ANTI_ALIAS_FLAG).apply { color = Color.WHITE })
        logo(c, W / 2f, 26f, 206f, 34f)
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

    /** The logo with its near-white background made transparent and its margins trimmed. */
    private val logoBitmap: Bitmap? by lazy {
        try {
            val src = android.graphics.BitmapFactory.decodeResource(context.resources, R.drawable.ic_minapay_logo)
            val px = IntArray(src.width * src.height).also { src.getPixels(it, 0, src.width, 0, 0, src.width, src.height) }
            var x0 = src.width; var y0 = src.height; var x1 = -1; var y1 = -1
            for (y in 0 until src.height) for (x in 0 until src.width) {
                val i = y * src.width + x
                val p = px[i]
                if (Color.alpha(p) < 16 || (Color.red(p) > 235 && Color.green(p) > 235 && Color.blue(p) > 235)) {
                    px[i] = Color.TRANSPARENT
                } else {
                    if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y
                }
            }
            if (x1 < x0) null else {
                val full = Bitmap.createBitmap(src.width, src.height, Bitmap.Config.ARGB_8888).apply { setPixels(px, 0, src.width, 0, 0, src.width, src.height) }
                Bitmap.createBitmap(full, x0, y0, x1 - x0 + 1, y1 - y0 + 1)
            }
        } catch (_: Throwable) { null }
    }

    private fun logo(c: Canvas, cx: Float, cy: Float, maxW: Float, maxH: Float) {
        val b = logoBitmap ?: return drawable(c, R.drawable.ic_minapay_logo, cx, cy, maxW, maxH)
        val scale = minOf(maxW / b.width, maxH / b.height)
        val w = b.width * scale
        val h = b.height * scale
        c.drawBitmap(b, null, RectF(cx - w / 2, cy - h / 2, cx + w / 2, cy + h / 2), Paint(Paint.FILTER_BITMAP_FLAG or Paint.ANTI_ALIAS_FLAG))
    }

    private fun coin(c: Canvas, code: String, cx: Float, cy: Float, size: Float) {
        val id = coinIcon(code) ?: return
        drawable(c, id, cx, cy, size, size)
    }

    /** Coin icon + amount + code on one centred line, shrunk to fit the width. */
    private fun amountLine(c: Canvas, code: String, amount: String, y: Float, size: Float) {
        val text = "$amount $code"
        var s = size
        var p = paint(INK, s, true, Paint.Align.LEFT)
        while (s > 14f && s * 0.9f + 10f + p.measureText(text) > W - 24f) {
            s -= 1f
            p = paint(INK, s, true, Paint.Align.LEFT)
        }
        val icon = s * 0.9f
        val total = icon + 10f + p.measureText(text)
        val x = W / 2f - total / 2f
        coin(c, code, x + icon / 2f, y - s * 0.35f, icon)
        c.drawText(text, x + icon + 10f, y, p)
    }

    /** Breakdown shown only when the customer pays the platform fee. Returns the y below it. */
    private fun feeRows(c: Canvas, price: Price, top: Float, size: Float, lang: Lang): Float {
        var y = top
        fun row(label: String, value: String, bold: Boolean, sz: Float) {
            c.drawText(label, 60f, y, paint(if (bold) INK else MID, sz, bold, Paint.Align.LEFT))
            c.drawText(value, W - 60f, y, paint(if (bold) INK else MID, sz, bold, Paint.Align.RIGHT))
            y += sz + 8f
        }
        row(lang.t("商品代金", "Price"), Format.yen(price.amountJpy), false, size)
        row(lang.t("利用料（税込）", "Fee (incl. tax)"), Format.yen(price.feeJpy), false, size)
        c.drawLine(60f, y - size * 0.45f, W - 60f, y - size * 0.45f, Paint().apply { color = LINE; strokeWidth = 1.5f })
        y += size * 0.75f
        row(lang.t("お支払い合計", "Total"), Format.yen(price.totalJpy), true, size * 1.35f)
        return y
    }

    /** Logo, Welcome and the accepted coins, centred on the square. */
    private fun idle(c: Canvas, v: CustomerView.Idle) {
        val coins = v.currencies.isNotEmpty()
        // Block: logo 130 high, gap, "Welcome", gap, coins 44 high. Centred vertically.
        val block = 130f + 24f + 44f + (if (coins) 34f + 44f else 0f)
        var y = (H - block) / 2f
        logo(c, W / 2f, y + 65f, W * 0.86f, 130f)
        y += 130f + 24f
        c.center("Welcome", y + 36f, INK, 46f, true)
        y += 44f + 34f
        if (coins) {
            val size = 44f
            val gap = 16f
            val total = v.currencies.size * size + (v.currencies.size - 1) * gap
            var x = W / 2f - total / 2f + size / 2f
            v.currencies.forEach { coin(c, it, x, y + size / 2f, size); x += size + gap }
        }
        c.center("\u00A9GANECCI", H - 18f, LIGHT, 18f)
    }

    private fun input(c: Canvas, v: CustomerView.Input) {
        header(c)
        var y: Float
        if (v.price.feeJpy > 0) {
            c.center(v.lang.t("お支払い金額", "Amount to pay"), 100f, MID, 22f)
            y = feeRows(c, v.price, 150f, 24f, v.lang) + 20f
        } else {
            c.center(v.lang.t("お支払い金額", "Amount to pay"), 120f, MID, 24f)
            c.center(Format.yen(v.price.totalJpy), 210f, INK, 72f, true)
            y = 260f
        }
        if (v.currency != null) {
            amountLine(c, v.currency, v.estimate?.let(Format::crypto) ?: "—", y + 50f, 36f)
            c.center(v.lang.t("目安の数量です（QR表示時に確定）", "Estimate (fixed when the QR code appears)"), y + 90f, LIGHT, 18f)
        }
    }

    /** QR on top; the amount in yen and the exact coin amount below it. */
    private fun qr(c: Canvas, v: CustomerView.Qr) {
        val fee = v.price.feeJpy > 0
        val size = if (fee) 230f else 270f
        val left = (W - size) / 2f
        val top = 10f
        c.drawBitmap(v.qr, null, RectF(left, top, left + size, top + size), Paint().apply { isFilterBitmap = false })
        var y = top + size + 26f
        if (fee) {
            y = feeRows(c, v.price, y, 17f, v.lang) + 6f
        } else {
            c.center(v.lang.t(Format.yen(v.price.totalJpy) + " のお支払い", "Pay " + Format.yen(v.price.totalJpy)), y + 8f, INK, 30f, true)
            y += 50f
        }
        amountLine(c, v.currency, Format.crypto(v.cryptoAmount), y + 24f, 32f)
        c.center(v.hint, y + 62f, MID, 18f)
    }

    private fun result(c: Canvas, code: String, amount: String, mark: String, color: Int, title: String, lines: List<String>) {
        header(c)
        c.center(mark, 200f, color, 120f, true)
        c.center(title, 270f, INK, 36f, true)
        amountLine(c, code, Format.crypto(amount), 340f, 32f)
        lines.forEachIndexed { i, t -> c.center(t, 390f + i * 30f, MID, 20f) }
    }
}

fun coinIcon(code: String): Int? = when (code) {
    "BTC" -> R.drawable.ic_btc
    "ETH" -> R.drawable.ic_eth
    "SOL" -> R.drawable.ic_sol
    "XRP" -> R.drawable.ic_xrp
    "JPYC" -> R.drawable.ic_jpyc
    "USDC" -> R.drawable.ic_usdc
    else -> null
}
