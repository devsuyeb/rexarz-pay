package com.mfs.gateway.service

import android.app.AlarmManager
import android.app.Notification
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.Service
import android.content.Context
import android.content.Intent
import android.os.Build
import android.os.IBinder
import android.os.PowerManager
import android.os.SystemClock
import androidx.core.app.NotificationCompat
import com.mfs.gateway.MainActivity
import com.mfs.gateway.data.ConfigStore
import com.mfs.gateway.data.SmsQueueDb
import com.mfs.gateway.network.GatewayApiClient
import com.mfs.gateway.receiver.RestartReceiver
import java.util.concurrent.Executors
import java.util.concurrent.ScheduledExecutorService
import java.util.concurrent.TimeUnit

class SmsListenerService : Service() {

    companion object {
        private const val CHANNEL_ID = "rexarz_gateway_listener"
        private const val NOTIFICATION_ID = 1001
        const val ACTION_SYNC_NOW = "com.mfs.gateway.ACTION_SYNC_NOW"
        const val ACTION_REFRESH_NOTIFICATION = "com.mfs.gateway.ACTION_REFRESH_NOTIFICATION"
    }

    private var scheduler: ScheduledExecutorService? = null
    private var tickCount = 0

    override fun onCreate() {
        super.onCreate()
        createNotificationChannel()
        startForeground(NOTIFICATION_ID, buildNotification())
        SmsSyncDispatcher.flushPending(this)

        scheduler = Executors.newSingleThreadScheduledExecutor().also { exec ->
            exec.execute { sendHeartbeatPing(true) }
            exec.scheduleAtFixedRate({
                tickCount++
                if (SmsQueueDb(applicationContext).getPending().isNotEmpty()) {
                    SmsSyncDispatcher.flushPending(applicationContext)
                }
                if (tickCount % 3 == 0) {
                    sendHeartbeatPing(true)
                }
            }, 60, 60, TimeUnit.SECONDS)
        }
    }

    private fun sendHeartbeatPing(active: Boolean) {
        val cfg = ConfigStore(applicationContext)
        if (!cfg.isConfigured()) return
        val unsent = SmsQueueDb(applicationContext).getPending().size
        val pm = getSystemService(Context.POWER_SERVICE) as PowerManager
        val unrestricted = pm.isIgnoringBatteryOptimizations(packageName)
        GatewayApiClient.sendPing(cfg, active, unsent, unrestricted)
    }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        if (intent?.action == ACTION_REFRESH_NOTIFICATION) {
            getSystemService(NotificationManager::class.java).notify(NOTIFICATION_ID, buildNotification())
        }
        return START_STICKY
    }

    override fun onTaskRemoved(rootIntent: Intent?) {
        if (ConfigStore(this).listenerEnabled) {
            val restartIntent = Intent(this, RestartReceiver::class.java).apply {
                action = "com.mfs.gateway.RESTART_SERVICE"
            }
            val pending = PendingIntent.getBroadcast(
                this,
                2001,
                restartIntent,
                PendingIntent.FLAG_ONE_SHOT or PendingIntent.FLAG_IMMUTABLE
            )
            val alarm = getSystemService(Context.ALARM_SERVICE) as AlarmManager
            alarm.setAndAllowWhileIdle(
                AlarmManager.ELAPSED_REALTIME_WAKEUP,
                SystemClock.elapsedRealtime() + 1500L,
                pending
            )
        }
        super.onTaskRemoved(rootIntent)
    }

    override fun onDestroy() {
        scheduler?.shutdownNow()
        super.onDestroy()
    }

    override fun onBind(intent: Intent?): IBinder? = null

    private fun createNotificationChannel() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            val channel = NotificationChannel(
                CHANNEL_ID,
                "Rexarz Pay Listener",
                NotificationManager.IMPORTANCE_LOW
            ).apply {
                description = "Keeps bKash, Nagad, Rocket & Upay SMS forwarding active"
                setShowBadge(false)
            }
            getSystemService(NotificationManager::class.java).createNotificationChannel(channel)
        }
    }

    private fun buildNotification(): Notification {
        val openIntent = Intent(this, MainActivity::class.java)
        val openPending = PendingIntent.getActivity(this, 0, openIntent, PendingIntent.FLAG_IMMUTABLE)

        val syncIntent = Intent(this, RestartReceiver::class.java).apply { action = ACTION_SYNC_NOW }
        val syncPending = PendingIntent.getBroadcast(
            this,
            1002,
            syncIntent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )

        val db = SmsQueueDb(this)
        val allCount = db.getAll(200).size
        val unsentCount = db.getPending().size

        return NotificationCompat.Builder(this, CHANNEL_ID)
            .setContentTitle("Rexarz Pay Active")
            .setContentText("Collected: $allCount · Unsent: $unsentCount")
            .setSmallIcon(android.R.drawable.stat_notify_sync)
            .setOngoing(true)
            .setOnlyAlertOnce(true)
            .setForegroundServiceBehavior(NotificationCompat.FOREGROUND_SERVICE_IMMEDIATE)
            .setContentIntent(openPending)
            .addAction(0, "Sync Now", syncPending)
            .build()
    }
}
