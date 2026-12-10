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

    private val onSdkThread = ThreadLocal<Boolean>()

    /**
     * Runs [block] on the SDK's single thread and waits for it. The native library opens its
     * device for each command and answers -1006 (DEVICE_BUSY) to a second command that starts
     * before the first one ended, so every SDK call of this app goes through here.
     */
    fun <T> serial(block: () -> T): T {
        val ex = executor()
        if (ex == null || onSdkThread.get() == true) return block()
        return try {
            ex.submit(java.util.concurrent.Callable {
                onSdkThread.set(true)
                try { block() } finally { onSdkThread.set(false) }
            }).get()
        } catch (e: java.util.concurrent.ExecutionException) {
            throw e.cause ?: e
        }
    }

    fun init() {
        if (initialized || sys() == null) return
        serial { initOnSdkThread() }
    }

    private fun initOnSdkThread() {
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
    fun diagnose(): List<Pair<String, String>> = serial { diagnoseOnSdkThread() }

    private fun diagnoseOnSdkThread(): List<Pair<String, String>> {
        init()
        val out = mutableListOf<Pair<String, String>>()
        out += "ZCS SDK" to if (isAvailable) "あり" else "なし（Z108以外の端末）"
        out += "SDK初期化" to lastInit + if (lastInit.contains("-1006")) "（共有デバイスを開けません）" else ""
        out += "共有デバイス" to shareDevice()
        out += "Android" to "${android.os.Build.VERSION.RELEASE}（API ${android.os.Build.VERSION.SDK_INT}）${android.os.Build.MODEL}"
        out += "アプリのグループ" to groups()
        out += "Androidの画面" to displays()
        if (android.os.Build.VERSION.SDK_INT <= 32) {
            out += "ストレージ権限" to if (storageGranted()) "許可済み" else "未許可"
        }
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

    private const val SHARE_DEV = "/dev/share_int_dev"

    /**
     * The SDK opens this node for every command; when the open fails it retries for 2 s and
     * returns -1006 (DEVICE_BUSY). Opening it here shows why: EBUSY means another app holds it,
     * EACCES means this app is not allowed to use it.
     */
    fun shareDevice(): String {
        val f = java.io.File(SHARE_DEV)
        if (!f.exists()) return "なし"
        val st = try {
            val s = android.system.Os.stat(SHARE_DEV)
            "権限 %o uid %d gid %d".format(s.st_mode and 0x1ff, s.st_uid, s.st_gid)
        } catch (e: Throwable) { "stat ${describe(e)}" }
        val ctx = try {
            String(android.system.Os.getxattr(SHARE_DEV, "security.selinux")).trimEnd('\u0000')
        } catch (_: Throwable) { "" }
        val open = try {
            val fd = android.system.Os.open(SHARE_DEV, android.system.OsConstants.O_RDWR, 0)
            android.system.Os.close(fd)
            "開けます"
        } catch (e: android.system.ErrnoException) {
            when (e.errno) {
                android.system.OsConstants.EBUSY -> "使用中（EBUSY：他のアプリが使用）"
                android.system.OsConstants.EACCES -> "許可なし（EACCES）"
                android.system.OsConstants.EPERM -> "許可なし（EPERM）"
                else -> android.system.OsConstants.errnoName(e.errno) ?: "errno ${e.errno}"
            }
        } catch (e: Throwable) { describe(e) }
        return listOf(open, st, ctx).filter { it.isNotEmpty() }.joinToString(" / ")
    }

    /**
     * Displays Android itself knows. A second entry means the customer screen could be driven
     * with an Android Presentation instead of the SDK.
     */
    private fun displays(): String {
        val c = appContext ?: return "不明"
        return try {
            val dm = c.getSystemService(android.hardware.display.DisplayManager::class.java)
            val pres = dm.getDisplays(android.hardware.display.DisplayManager.DISPLAY_CATEGORY_PRESENTATION).map { it.displayId }.toSet()
            dm.displays.joinToString("\n") { d ->
                val m = android.util.DisplayMetrics().also { @Suppress("DEPRECATION") d.getRealMetrics(it) }
                "#${d.displayId} ${d.name} ${m.widthPixels}×${m.heightPixels}" +
                    (if (d.displayId in pres) " 外部表示可" else "")
            }.ifEmpty { "なし" }
        } catch (e: Throwable) { "例外 ${describe(e)}" }
    }

    /** Supplementary groups of this process (device nodes are often limited to a group). */
    private fun groups(): String = try {
        java.io.File("/proc/self/status").readLines().firstOrNull { it.startsWith("Groups:") }
            ?.substringAfter(":")?.trim()?.ifEmpty { "なし" } ?: "不明"
    } catch (_: Throwable) { "不明" }

    @Volatile var appContext: android.content.Context? = null

    fun storageGranted(): Boolean {
        val c = appContext ?: return false
        return c.checkSelfPermission(android.Manifest.permission.WRITE_EXTERNAL_STORAGE) ==
            android.content.pm.PackageManager.PERMISSION_GRANTED
    }

    /** True when asking for the storage permission might help (old Android, not yet granted). */
    fun storageMayHelp(): Boolean = android.os.Build.VERSION.SDK_INT <= 32 && !storageGranted()

    /** Hardware serial number, or null when the SDK cannot give one. */
    fun serialNumber(): String? = if (sys() == null) null else serial { serialOnSdkThread() }

    private fun serialOnSdkThread(): String? {
        init()
        val sys = sys() ?: return null
        return try {
            val out = arrayOf("")
            val status = sys.javaClass.getMethod("getSN", Array<String>::class.java).invoke(sys, out) as Int
            out[0].trim().takeIf { status == SDK_OK && it.isNotEmpty() }
        } catch (_: Throwable) { null }
    }
}
