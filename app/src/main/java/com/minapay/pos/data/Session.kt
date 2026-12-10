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

    fun save(token: String, config: TerminalConfig) {
        this.token = token
        this.config = config
    }

    fun clear() = prefs.edit().clear().apply()
}
