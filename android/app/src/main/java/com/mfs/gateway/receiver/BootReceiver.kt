package com.mfs.gateway.receiver

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import androidx.core.content.ContextCompat
import com.mfs.gateway.data.ConfigStore
import com.mfs.gateway.service.SmsListenerService

class BootReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        val action = intent.action
        if ((action == Intent.ACTION_BOOT_COMPLETED || action == Intent.ACTION_MY_PACKAGE_REPLACED) &&
            ConfigStore(context).listenerEnabled
        ) {
            ContextCompat.startForegroundService(
                context,
                Intent(context, SmsListenerService::class.java)
            )
        }
    }
}
