package com.minapay.pos.device

import android.annotation.SuppressLint
import android.content.Context
import android.provider.Settings

object DeviceInfo {
    /**
     * The serial the server registers the terminal under. The Z108's own serial number when the
     * SDK gives it; otherwise the Android ID (development devices), marked so it is recognisable.
     */
    @SuppressLint("HardwareIds")
    fun serial(context: Context): String =
        ZcsSdk.serialNumber()
            ?: ("ANDROID-" + (Settings.Secure.getString(context.contentResolver, Settings.Secure.ANDROID_ID) ?: "unknown"))
}
