package com.minapay.pos.device

import android.util.Log

/**
 * The ZCS SmartPos SDK, reached through reflection so the app also runs where the SDK
 * is missing (emulator, other devices). Every call degrades to "not available".
 */
object ZcsSdk {
    private const val TAG = "ZcsSdk"
    private const val SDK_OK = 0

    @Volatile private var initialized = false

    /** Result of the last sdkInit (0 = OK), or why it could not run; for the diagnosis screen. */
    @Volatile var lastInit: String = "未実行"
        private set

    private fun driverManager(): Any? = try {
        Class.forName("com.zcs.sdk.DriverManager").getMethod("getInstance").invoke(null)
    } catch (_: Throwable) { null }

    fun sys(): Any? = driverManager()?.let { dm ->
        try { dm.javaClass.getMethod("getBaseSysDevice").invoke(dm) } catch (_: Throwable) { null }
    }

    fun printer(): Any? = driverManager()?.let { dm ->
        try { dm.javaClass.getMethod("getPrinter").invoke(dm) } catch (_: Throwable) { null }
    }

    fun executor(): java.util.concurrent.ExecutorService? = driverManager()?.let { dm ->
        try { dm.javaClass.getMethod("getSingleThreadExecutor").invoke(dm) as java.util.concurrent.ExecutorService } catch (_: Throwable) { null }
    }

    val isAvailable: Boolean get() = driverManager() != null

    @Synchronized
    fun init() {
        if (initialized) return
        val sys = sys() ?: return
        try {
            var status = sys.javaClass.getMethod("sdkInit").invoke(sys) as Int
            if (status != SDK_OK) {
                sys.javaClass.getMethod("sysPowerOn").invoke(sys)
                Thread.sleep(1000)
                status = sys.javaClass.getMethod("sdkInit").invoke(sys) as Int
            }
            initialized = status == SDK_OK
            lastInit = if (initialized) "OK" else "エラー $status"
            Log.i(TAG, "sdkInit status=$status")
        } catch (e: Throwable) {
            lastInit = "例外 ${describe(e)}"
            Log.w(TAG, "sdkInit failed: ${describe(e)}")
        }
    }

    /** "ClassName: message" of the real cause (reflection wraps SDK exceptions). */
    fun describe(e: Throwable): String {
        val c = (e as? java.lang.reflect.InvocationTargetException)?.targetException ?: e.cause?.takeIf { e is java.lang.reflect.InvocationTargetException } ?: e
        return c.javaClass.simpleName + (c.message?.let { ": " + it.take(120) } ?: "")
    }

    /** What the diagnosis screen shows: SDK, init, printer status, serial, customer display. */
    fun diagnose(): List<Pair<String, String>> {
        init()
        val out = mutableListOf<Pair<String, String>>()
        out += "ZCS SDK" to if (isAvailable) "あり" else "なし（Z108以外の端末）"
        out += "SDK初期化" to lastInit
        val p = printer()
        out += "プリンター" to if (p == null) "取得できません" else try {
            val st = p.javaClass.getMethod("getPrinterStatus").invoke(p) as Int
            "状態コード $st" + (ReceiptPrinter.describeCode(st)?.let { "（$it）" } ?: "")
        } catch (e: Throwable) { "例外 ${describe(e)}" }
        out += "シリアル" to (serialNumber() ?: "取得できません")
        val sys = sys()
        out += "お客様側画面" to if (sys == null) "なし" else try {
            if (sys.javaClass.getMethod("isLargeSecondScreenSupport").invoke(sys) as Boolean) "大画面あり" else "大画面なし"
        } catch (e: Throwable) { "例外 ${describe(e)}" }
        return out
    }

    /** Hardware serial number, or null when the SDK cannot give one. */
    fun serialNumber(): String? {
        init()
        val sys = sys() ?: return null
        return try {
            val out = arrayOf("")
            val status = sys.javaClass.getMethod("getSN", Array<String>::class.java).invoke(sys, out) as Int
            out[0].trim().takeIf { status == SDK_OK && it.isNotEmpty() }
        } catch (_: Throwable) { null }
    }
}
