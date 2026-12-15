package com.minapay.pos.util

/**
 * Language of what the customer sees (customer display, QR hint, printed receipt). The clerk's
 * own screens stay Japanese. Chosen by the clerk with the 日本語 / English switch and remembered.
 */
enum class Lang(val code: String) {
    JA("ja"), EN("en");

    fun t(ja: String, en: String): String = if (this == EN) en else ja

    companion object {
        fun of(code: String?): Lang = entries.firstOrNull { it.code == code } ?: JA
    }
}
