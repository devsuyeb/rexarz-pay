package com.mfs.gateway.service

import android.content.Context
import android.content.Intent
import androidx.core.content.ContextCompat
import com.mfs.gateway.data.ConfigStore
import com.mfs.gateway.data.SmsQueueDb
import com.mfs.gateway.network.GatewayApiClient
import java.util.concurrent.Executors

object SmsSyncDispatcher {
    const val ACTION_QUEUE_UPDATED = "com.mfs.gateway.QUEUE_UPDATED"
    private val executor = Executors.newSingleThreadExecutor()

    fun flushPending(context: Context, onComplete: ((Int, Int) -> Unit)? = null) {
        val appContext = context.applicationContext
        executor.execute {
            val config = ConfigStore(appContext)
            val db = SmsQueueDb(appContext)
            val pending = db.getPending()
            var sent = 0
            var failed = 0

            for (item in pending) {
                val res = GatewayApiClient.sendSms(config, item)
                if (res.success) {
                    db.markSent(item.id, res.matched)
                    sent++
                } else {
                    failed++
                }
            }

            appContext.sendBroadcast(Intent(ACTION_QUEUE_UPDATED).setPackage(appContext.packageName))
            if (config.listenerEnabled) {
                try {
                    ContextCompat.startForegroundService(
                        appContext,
                        Intent(appContext, SmsListenerService::class.java).apply {
                            action = SmsListenerService.ACTION_REFRESH_NOTIFICATION
                        }
                    )
                } catch (_: Exception) {
                }
            }
            onComplete?.invoke(sent, failed)
        }
    }
}
