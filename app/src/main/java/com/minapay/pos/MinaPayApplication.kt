package com.minapay.pos

import android.app.Application
import com.minapay.pos.device.ZcsSdk

class MinaPayApplication : Application() {
    override fun onCreate() {
        super.onCreate()
        ZcsSdk.appContext = applicationContext
        // Only does something on a ZCS device; elsewhere the device features stay off.
        Thread { ZcsSdk.init() }.start()
    }
}
