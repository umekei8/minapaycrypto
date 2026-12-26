package com.minapay.pos.data

import android.content.Context
import com.google.gson.Gson

/**
 * The terminal token and the last config, in app-private storage (not backed up).
 * The merchant's password is never stored.
 */
class Session(context: Context) {
    private val prefs = context.getSharedPreferences("terminal", Context.MODE_PRIVATE)
    private val gson = Gson()

    var token: String?
        get() = prefs.getString("token", null)
        private set(v) { prefs.edit().putString("token", v).apply() }

    var config: TerminalConfig?
        get() = prefs.getString("config", null)?.let { runCatching { gson.fromJson(it, TerminalConfig::class.java) }.getOrNull() }
        set(v) { prefs.edit().putString("config", v?.let(gson::toJson)).apply() }

    /** Language of the customer display and receipts (ja / en); kept across payments and restarts. */
    var customerLang: String
        get() = prefs.getString("customer_lang", "ja") ?: "ja"
        set(v) { prefs.edit().putString("customer_lang", v).apply() }

    /** Print position of this terminal's printer in mm (negative: to the left); kept across logins. */
    var printShiftMm: Int
        get() = prefs.getInt("print_shift_mm_v4", 0)
        set(v) { prefs.edit().putInt("print_shift_mm_v4", v).apply() }

    /** 用紙幅 80mm: print at the 80 mm width even when the printer does not report it; kept across logins. */
    var paper80mm: Boolean
        get() = prefs.getBoolean("paper_80mm", false)
        set(v) { prefs.edit().putBoolean("paper_80mm", v).apply() }

    fun save(token: String, config: TerminalConfig) {
        this.token = token
        this.config = config
    }

    fun clear() {
        val lang = customerLang
        val shift = printShiftMm
        val wide = paper80mm
        prefs.edit().clear().apply()
        paper80mm = wide
        customerLang = lang
        printShiftMm = shift
    }
}
