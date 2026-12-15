package com.minapay.pos.util

import java.math.BigDecimal
import java.text.NumberFormat
import java.time.Instant
import java.time.OffsetDateTime
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.util.Locale

object Format {
    private val tokyo = ZoneId.of("Asia/Tokyo")
    private val dateTime = DateTimeFormatter.ofPattern("yyyy-MM-dd HH:mm").withZone(tokyo)
    private val time = DateTimeFormatter.ofPattern("HH:mm").withZone(tokyo)
    private val day = DateTimeFormatter.ofPattern("yyyy-MM-dd").withZone(tokyo)

    fun yen(v: Long): String = "¥" + NumberFormat.getIntegerInstance(Locale.JAPAN).format(v)

    /** Exact crypto amount without trailing zeros ("10.2010" → "10.201"). Same value as the QR. */
    fun crypto(v: String?): String = v?.let {
        runCatching { BigDecimal(it).stripTrailingZeros().toPlainString() }.getOrDefault(it)
    } ?: "—"

    /** Rate in yen per coin: whole yen above ¥100, otherwise two decimals. */
    fun rate(v: String?): String {
        val d = v?.toBigDecimalOrNull() ?: return "—"
        val nf = NumberFormat.getNumberInstance(Locale.JAPAN).apply {
            maximumFractionDigits = if (d >= BigDecimal(100)) 0 else 2
            minimumFractionDigits = 0
        }
        return "¥" + nf.format(d)
    }

    fun instant(iso: String?): Instant? = iso?.let { runCatching { OffsetDateTime.parse(it).toInstant() }.getOrNull() }

    fun dateTime(iso: String?): String = instant(iso)?.let(dateTime::format) ?: "—"
    fun time(iso: String?): String = instant(iso)?.let(time::format) ?: "—"
    fun day(iso: String?): String = instant(iso)?.let(day::format) ?: ""
    fun now(): String = dateTime.format(Instant.now())

    fun status(s: String, lang: Lang): String = if (lang == Lang.JA) status(s) else when (s) {
        "requires_currency" -> "No currency"
        "awaiting_payment" -> "Awaiting transfer"
        "detected" -> "Confirming"
        "confirmed" -> "Completed"
        "underpaid" -> "Underpaid"
        "overpaid" -> "Overpaid"
        "expired" -> "Expired"
        "canceled" -> "Canceled"
        "failed" -> "Failed"
        else -> s
    }

    fun status(s: String): String = when (s) {
        "requires_currency" -> "通貨未選択"
        "awaiting_payment" -> "送金待ち"
        "detected" -> "承認待ち"
        "confirmed" -> "完了"
        "underpaid" -> "不足"
        "overpaid" -> "超過入金"
        "expired" -> "期限切れ"
        "canceled" -> "取消"
        "failed" -> "失敗"
        else -> s
    }

    fun mode(m: String?): String = when (m) {
        "speed" -> "スピード"
        "normal" -> "ノーマル"
        "security" -> "セキュリティ"
        else -> m ?: "—"
    }

    /** "9f3c4d…a81e" */
    fun shortHash(h: String?): String = when {
        h == null -> "—"
        h.length <= 14 -> h
        else -> h.take(6) + "…" + h.takeLast(4)
    }
}
