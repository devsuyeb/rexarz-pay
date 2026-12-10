package com.mfs.gateway.receiver

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import androidx.core.content.ContextCompat
import com.mfs.gateway.data.ConfigStore
import com.mfs.gateway.service.SmsListenerService

class BootReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        if (intent.action == Intent.ACTION_BOOT_COMPLETED && ConfigStore(context).listenerEnabled) {
            ContextCompat.startForegroundService(
                context,
                Intent(context, SmsListenerService::class.java)
            )
        }
    }
}
