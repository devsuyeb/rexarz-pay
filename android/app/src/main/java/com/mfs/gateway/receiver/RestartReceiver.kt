package com.mfs.gateway.receiver

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import androidx.core.content.ContextCompat
import com.mfs.gateway.data.ConfigStore
import com.mfs.gateway.service.SmsListenerService
import com.mfs.gateway.service.SmsSyncDispatcher

class RestartReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        if (!ConfigStore(context).listenerEnabled) return

        when (intent.action) {
            SmsListenerService.ACTION_SYNC_NOW -> {
                SmsSyncDispatcher.flushPending(context)
            }
            else -> {
                ContextCompat.startForegroundService(
                    context,
                    Intent(context, SmsListenerService::class.java)
                )
            }
        }
    }
}
