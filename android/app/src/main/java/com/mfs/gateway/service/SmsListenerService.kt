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
import com.mfs.gateway.R
import com.mfs.gateway.data.ConfigStore
import com.mfs.gateway.data.SmsQueueDb
import com.mfs.gateway.network.GatewayApiClient
import com.mfs.gateway.parser.SmsInboxScanner
import com.mfs.gateway.receiver.RestartReceiver
import java.util.concurrent.Executors
import java.util.concurrent.ScheduledExecutorService
import java.util.concurrent.TimeUnit

class SmsListenerService : Service() {

    companion object {
        private const val CHANNEL_ID = "rexarz_gateway_listener"
        private const val ALERT_CHANNEL_ID = "rexarz_order_alerts"
        private const val NOTIFICATION_ID = 1001
        const val ACTION_SYNC_NOW = "com.mfs.gateway.ACTION_SYNC_NOW"
        const val ACTION_REFRESH_NOTIFICATION = "com.mfs.gateway.ACTION_REFRESH_NOTIFICATION"
    }

    private var scheduler: ScheduledExecutorService? = null

    override fun onCreate() {
        super.onCreate()
        createNotificationChannels()
        startForeground(NOTIFICATION_ID, buildNotification())
        SmsSyncDispatcher.flushPending(this)

        scheduler = Executors.newSingleThreadScheduledExecutor().also { exec ->
            exec.execute {
                SmsInboxScanner.scanRecentInbox(applicationContext)
                SmsSyncDispatcher.flushPending(applicationContext)
                sendHeartbeatAndCheckOrders()
            }
            exec.scheduleAtFixedRate({
                SmsInboxScanner.scanRecentInbox(applicationContext)
                if (SmsQueueDb(applicationContext).getPending().isNotEmpty()) {
                    SmsSyncDispatcher.flushPending(applicationContext)
                }
                sendHeartbeatAndCheckOrders()
            }, 60, 60, TimeUnit.SECONDS)
        }
    }

    private fun sendHeartbeatAndCheckOrders() {
        val cfg = ConfigStore(applicationContext)
        if (!cfg.isConfigured()) return
        val unsent = SmsQueueDb(applicationContext).getPending().size
        val pm = getSystemService(Context.POWER_SERVICE) as PowerManager
        val unrestricted = pm.isIgnoringBatteryOptimizations(packageName)

        val ping = GatewayApiClient.sendPing(cfg, true, unsent, unrestricted)
        if (!ping.success) return

        val seenKeys = cfg.getNotifiedOrderKeys()
        val isFirstBaseline = !cfg.hasOrderBaseline
        var changed = false

        for (order in ping.recentOrders) {
            val key = "${order.id}:${order.status}"
            if (seenKeys.contains(key)) continue

            seenKeys.add(key)
            changed = true

            // On initial sync, skip alerting historical paid orders
            if (isFirstBaseline && order.status == "paid") continue

            when (order.status) {
                "pending_verification" -> showOrderNotification(
                    order.id.toInt(),
                    "New Payment Submitted · #${order.orderId}",
                    "${"%.2f".format(order.amount)} BDT via ${order.provider.uppercase()} · TrxID: ${order.trxId}"
                )
                "manual_review" -> showOrderNotification(
                    order.id.toInt(),
                    "Manual Review Needed · #${order.orderId}",
                    "${"%.2f".format(order.amount)} BDT · 30m window expired, tap to verify"
                )
                "paid" -> if (order.verifiedBy == "auto_sms") {
                    showOrderNotification(
                        order.id.toInt(),
                        "Payment Verified · #${order.orderId}",
                        "${"%.2f".format(order.amount)} BDT confirmed via ${order.provider.uppercase()}"
                    )
                }
            }
        }

        if (isFirstBaseline) {
            cfg.hasOrderBaseline = true
        }
        if (changed) {
            cfg.saveNotifiedOrderKeys(seenKeys)
            applicationContext.sendBroadcast(
                Intent(SmsSyncDispatcher.ACTION_QUEUE_UPDATED).setPackage(applicationContext.packageName)
            )
        }
    }

    private fun showOrderNotification(orderId: Int, title: String, body: String) {
        val tapIntent = Intent(this, MainActivity::class.java).apply {
            putExtra(MainActivity.EXTRA_OPEN_TAB, 1)
            flags = Intent.FLAG_ACTIVITY_SINGLE_TOP or Intent.FLAG_ACTIVITY_CLEAR_TOP
        }
        val tapPending = PendingIntent.getActivity(
            this,
            2000 + (orderId % 1000),
            tapIntent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )

        val notif = NotificationCompat.Builder(this, ALERT_CHANNEL_ID)
            .setContentTitle(title)
            .setContentText(body)
            .setStyle(NotificationCompat.BigTextStyle().bigText(body))
            .setSmallIcon(R.drawable.ic_notification_rexarz)
            .setPriority(NotificationCompat.PRIORITY_HIGH)
            .setAutoCancel(true)
            .setContentIntent(tapPending)
            .build()

        getSystemService(NotificationManager::class.java).notify(3000 + (orderId % 1000), notif)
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

    private fun createNotificationChannels() {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            val nm = getSystemService(NotificationManager::class.java)
            nm.createNotificationChannel(
                NotificationChannel(CHANNEL_ID, "Rexarz Pay Listener", NotificationManager.IMPORTANCE_LOW).apply {
                    description = "Keeps bKash, Nagad, Rocket & Upay SMS forwarding active"
                    setShowBadge(false)
                }
            )
            nm.createNotificationChannel(
                NotificationChannel(ALERT_CHANNEL_ID, "Order & Payment Alerts", NotificationManager.IMPORTANCE_HIGH).apply {
                    description = "Notifies when customers submit payments or orders need manual review"
                }
            )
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
            .setSmallIcon(R.drawable.ic_notification_rexarz)
            .setOngoing(true)
            .setOnlyAlertOnce(true)
            .setForegroundServiceBehavior(NotificationCompat.FOREGROUND_SERVICE_IMMEDIATE)
            .setContentIntent(openPending)
            .addAction(0, "Sync Now", syncPending)
            .build()
    }
}
