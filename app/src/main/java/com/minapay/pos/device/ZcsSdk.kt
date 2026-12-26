package com.minapay.pos.device

import android.util.Log

/**
 * The ZCS SmartPos SDK, reached through reflection so the app also runs where the SDK
 * is missing (emulator, other devices). Every call degrades to "not available".
 */
object ZcsSdk {
    private const val TAG = "ZcsSdk"
    private const val SDK_OK = 0
    /** Native answer when /dev/share_int_dev cannot be opened ("openShareIntDev DEVICE_BUSY"). */
    const val DEVICE_BUSY = -1006

    @Volatile private var initialized = false
    val isInitialized: Boolean get() = initialized

    /** Result of the last customer display update, for the diagnosis screen. */
    @Volatile var lastDisplay: String = "未実行"

    @Volatile private var largeScreen: Boolean? = null

    /** Whether the large colour customer screen answers (asked once after a successful init; SDK thread). */
    fun largeSecondScreen(): Boolean {
        largeScreen?.let { return it }
        if (!initialized) return false
        val sys = sys() ?: return false
        val v = try { sys.javaClass.getMethod("isLargeSecondScreenSupport").invoke(sys) as Boolean } catch (_: Throwable) { false }
        largeScreen = v
        return v
    }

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

    /** The SDK executor's thread, recorded by the jobs this object queues. */
    @Volatile private var sdkThread: Thread? = null

    /**
     * Runs [block] on the SDK's single thread and waits for it. The native library opens its
     * device for each command and answers -1006 (DEVICE_BUSY) to a second command that starts
     * before the first one ended, so every SDK call of this app goes through here.
     */
    fun <T> serial(block: () -> T): T {
        val ex = executor()
        if (ex == null || Thread.currentThread() === sdkThread) return block()
        return try {
            ex.submit(java.util.concurrent.Callable {
                sdkThread = Thread.currentThread()
                block()
            }).get()
        } catch (e: java.util.concurrent.ExecutionException) {
            throw e.cause ?: e
        }
    }

    fun init() {
        if (initialized || sys() == null) return
        serial { initOnSdkThread() }
    }

    /**
     * Queues sdkInit as the first job of the SDK thread, before any screen can queue a
     * customer display update (the earlier app initialized before its first screen, too).
     */
    fun startInit() {
        if (sys() == null) return
        executor()?.execute { sdkThread = Thread.currentThread(); initOnSdkThread() } ?: Thread { init() }.start()
    }

    @Volatile private var lastAttempt = 0L

    /**
     * For callers that run often (customer display): when the init failed, tries again at most
     * every 30 s, so the screen recovers once the device is free. SDK thread only.
     */
    fun retryInitIfDue(): Boolean {
        if (initialized) return true
        val now = android.os.SystemClock.elapsedRealtime()
        if (now - lastAttempt < 30_000) return false
        initOnSdkThread()
        return initialized
    }

    /**
     * Other installed apps that contain the ZCS SDK library: when the device node is busy
     * (EBUSY), one of them holds it. Reads each app's APK index only.
     */
    fun otherSdkApps(): List<String> {
        val c = appContext ?: return emptyList()
        val pm = c.packageManager
        return try {
            @Suppress("DEPRECATION")
            pm.getInstalledApplications(0).filter { it.packageName != c.packageName }.mapNotNull { ai ->
                val inLibDir = ai.nativeLibraryDir?.let { java.io.File(it, "libSmartPosJni.so").exists() } == true
                val inApk = !inLibDir && try {
                    java.util.zip.ZipFile(ai.sourceDir).use { z -> z.entries().asSequence().any { it.name.endsWith("/libSmartPosJni.so") } }
                } catch (_: Throwable) { false }
                if (inLibDir || inApk) {
                    val label = try { pm.getApplicationLabel(ai).toString() } catch (_: Throwable) { "" }
                    "$label（${ai.packageName}）"
                } else null
            }
        } catch (_: Throwable) { emptyList() }
    }

    /** Descriptors of this process that point at the SDK's shared device node. */
    fun shareDevFds(): List<Int> = try {
        java.io.File("/proc/self/fd").listFiles().orEmpty().mapNotNull { f ->
            val target = try { android.system.Os.readlink(f.path) } catch (_: Throwable) { null }
            if (target == SHARE_DEV) f.name.toIntOrNull() else null
        }
    } catch (_: Throwable) { emptyList() }

    /**
     * The native library keeps one descriptor of /dev/share_int_dev in a global and closes it
     * after each command. Two commands that overlapped (earlier builds called the SDK from two
     * threads) can leave a descriptor nobody closes; the node then stays busy and every
     * command answers -1006 until the process ends. Runs on the SDK thread only, between
     * commands, so any open descriptor of the node is such a leftover.
     */
    private fun closeLeftoverFds(): Int {
        var n = 0
        for (fd in shareDevFds()) {
            try { android.os.ParcelFileDescriptor.adoptFd(fd).close(); n++ } catch (_: Throwable) {}
        }
        if (n > 0) Log.w(TAG, "closed $n leftover descriptor(s) of the shared device")
        return n
    }

    /** Called by the printer etc. after a -1006 answer, on the SDK thread: clean up and init again. */
    fun recoverFromBusy(): Boolean {
        closeLeftoverFds()
        initialized = false
        initOnSdkThread()
        return initialized
    }

    private fun initOnSdkThread() {
        if (initialized) return
        lastAttempt = android.os.SystemClock.elapsedRealtime()
        val sys = sys() ?: return
        try {
            var status = sys.javaClass.getMethod("sdkInit").invoke(sys) as Int
            if (status == DEVICE_BUSY && closeLeftoverFds() > 0) {
                status = sys.javaClass.getMethod("sdkInit").invoke(sys) as Int
            }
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
        out += "アプリが開いたまま" to shareDevFds().size.let { if (it == 0) "なし" else "$it 件" }
        out += "SDKを使う他のアプリ" to otherSdkApps().let { if (it.isEmpty()) "なし" else it.joinToString("\n") + "\n（使用中のときは、このアプリを強制停止かアンインストールしてください）" }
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
        out += "プリンター幅（プリンターの答え）" to if (p == null) "取得できません" else try {
            if (p.javaClass.getMethod("is80MMPrinter").invoke(p) == true) "80mm" else "80mmではない"
        } catch (e: Throwable) { "例外 ${describe(e)}" }
        out += "アプリ版" to "${com.minapay.pos.BuildConfig.VERSION_NAME}（${com.minapay.pos.BuildConfig.VERSION_CODE}）"
        out += "シリアル" to (serialNumber() ?: "取得できません")
        val sys = sys()
        out += "お客様側画面" to if (sys == null) "なし" else if (!initialized) "SDK初期化の失敗で確認できません" else try {
            largeScreen = null
            if (largeSecondScreen()) "大画面あり" else "大画面なし（SDKの応答）"
        } catch (e: Throwable) { "例外 ${describe(e)}" }
        out += "お客様側の最後の表示" to lastDisplay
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
