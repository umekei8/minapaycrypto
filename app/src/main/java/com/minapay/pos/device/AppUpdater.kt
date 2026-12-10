package com.minapay.pos.device

import android.app.PendingIntent
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.pm.PackageInstaller
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import android.provider.Settings
import android.util.Log
import com.minapay.pos.BuildConfig
import com.minapay.pos.MainActivity
import com.minapay.pos.data.AppRelease
import java.io.File
import java.security.MessageDigest

/**
 * Self-update: the APK the operator published is downloaded, checked (SHA-256, same package, higher
 * version) and handed to Android's PackageInstaller. Android itself refuses an APK signed with a
 * different key. On Android 12+ the update may go through without a confirmation once this app is
 * its own installer; otherwise Android asks the clerk once.
 */
class AppUpdater(private val context: Context) {
    companion object {
        private const val TAG = "AppUpdater"
        const val ACTION_STATUS = "com.minapay.pos.UPDATE_STATUS"
    }

    fun isNewer(r: AppRelease?): Boolean = r != null && r.versionCode > BuildConfig.VERSION_CODE

    /** Whether this app may install packages ("install unknown apps" allowed for it). */
    fun canInstall(): Boolean = context.packageManager.canRequestPackageInstalls()

    /** Opens the system setting that allows this app to install updates. */
    fun openInstallPermissionSettings() {
        context.startActivity(
            Intent(Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES, Uri.parse("package:${context.packageName}"))
                .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK),
        )
    }

    fun target(r: AppRelease): File = File(context.cacheDir, "update-${r.versionCode}.apk")

    /** Returns null when the file is fine, otherwise why it must not be installed. */
    fun verify(r: AppRelease, file: File): String? {
        val digest = MessageDigest.getInstance("SHA-256")
        file.inputStream().use { input ->
            val buf = ByteArray(64 * 1024)
            while (true) {
                val n = input.read(buf)
                if (n < 0) break
                digest.update(buf, 0, n)
            }
        }
        val hex = digest.digest().joinToString("") { "%02x".format(it) }
        if (!hex.equals(r.sha256, ignoreCase = true)) return "ダウンロードしたファイルが壊れています。もう一度お試しください。"
        val info = context.packageManager.getPackageArchiveInfo(file.path, 0) ?: return "更新ファイルを読み取れません。"
        if (info.packageName != context.packageName) return "この端末のアプリ（${if (BuildConfig.FLAVOR == "staging") "ステージング" else "本番"}）用の更新ファイルではありません。"
        if (info.longVersionCode <= BuildConfig.VERSION_CODE) return "更新ファイルの版がこのアプリより新しくありません。"
        return null
    }

    fun install(file: File) {
        val installer = context.packageManager.packageInstaller
        val params = PackageInstaller.SessionParams(PackageInstaller.SessionParams.MODE_FULL_INSTALL).apply {
            setAppPackageName(context.packageName)
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) setRequireUserAction(PackageInstaller.SessionParams.USER_ACTION_NOT_REQUIRED)
        }
        val id = installer.createSession(params)
        installer.openSession(id).use { session ->
            file.inputStream().use { input ->
                session.openWrite("base.apk", 0, file.length()).use { out ->
                    input.copyTo(out)
                    session.fsync(out)
                }
            }
            val intent = Intent(context, UpdateStatusReceiver::class.java).setAction(ACTION_STATUS)
            val flags = PendingIntent.FLAG_UPDATE_CURRENT or (if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) PendingIntent.FLAG_MUTABLE else 0)
            session.commit(PendingIntent.getBroadcast(context, id, intent, flags).intentSender)
        }
    }

    fun cleanUp() {
        context.cacheDir.listFiles { f -> f.name.startsWith("update-") && f.name.endsWith(".apk") }?.forEach { it.delete() }
    }
}

/** Results of the install session: Android may ask the clerk to confirm. */
class UpdateStatusReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        when (val status = intent.getIntExtra(PackageInstaller.EXTRA_STATUS, PackageInstaller.STATUS_FAILURE)) {
            PackageInstaller.STATUS_PENDING_USER_ACTION -> {
                @Suppress("DEPRECATION")
                val confirm = intent.getParcelableExtra<Intent>(Intent.EXTRA_INTENT)
                confirm?.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)?.let(context::startActivity)
            }
            PackageInstaller.STATUS_SUCCESS -> Log.i("AppUpdater", "update installed")
            else -> {
                Log.w("AppUpdater", "update failed: status=$status")
                UpdateEvents.failed(status, intent.getStringExtra(PackageInstaller.EXTRA_STATUS_MESSAGE))
            }
        }
    }
}

/** Starts the app again after it replaced itself. */
class PackageReplacedReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        if (intent.action != Intent.ACTION_MY_PACKAGE_REPLACED) return
        runCatching {
            context.startActivity(Intent(context, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
        }
    }
}

/** Install failures, for the screen. */
object UpdateEvents {
    @Volatile var listener: ((String) -> Unit)? = null

    fun failed(status: Int, message: String?) {
        val text = when (status) {
            PackageInstaller.STATUS_FAILURE_ABORTED -> "更新を取り消しました。"
            PackageInstaller.STATUS_FAILURE_CONFLICT, PackageInstaller.STATUS_FAILURE_INCOMPATIBLE ->
                "更新できませんでした。署名が違うため、いま入っているアプリから更新できない可能性があります（運営にお問い合わせください）。"
            PackageInstaller.STATUS_FAILURE_STORAGE -> "端末の空き容量が足りないため更新できませんでした。"
            else -> "更新できませんでした（$status）。"
        }
        Log.w("AppUpdater", "install message: ${message ?: "-"}")
        listener?.invoke(text)
    }
}
