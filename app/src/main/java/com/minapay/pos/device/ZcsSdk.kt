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
            Log.i(TAG, "sdkInit status=$status")
        } catch (e: Throwable) {
            Log.w(TAG, "sdkInit failed: ${e.javaClass.simpleName}")
        }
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
