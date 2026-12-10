package com.mfs.gateway.receiver

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.provider.Telephony
import com.mfs.gateway.data.ConfigStore
import com.mfs.gateway.data.SmsQueueDb
import com.mfs.gateway.parser.MfsSmsParser
import com.mfs.gateway.service.SmsSyncDispatcher
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

class SmsReceiver : BroadcastReceiver() {

    override fun onReceive(context: Context, intent: Intent) {
        if (intent.action != Telephony.Sms.Intents.SMS_RECEIVED_ACTION) return

        val config = ConfigStore(context)
        if (!config.listenerEnabled) return

        val messages = Telephony.Sms.Intents.getMessagesFromIntent(intent)
        if (messages.isNullOrEmpty()) return

        // Group multipart SMS by originating address
        val grouped = linkedMapOf<String, StringBuilder>()
        for (msg in messages) {
            val sender = msg.displayOriginatingAddress ?: msg.originatingAddress ?: continue
            grouped.getOrPut(sender) { StringBuilder() }.append(msg.displayMessageBody ?: "")
        }

        val db = SmsQueueDb(context)
        val isoFormat = SimpleDateFormat("yyyy-MM-dd HH:mm:ss", Locale.US)
        var added = false

        for ((sender, bodyBuilder) in grouped) {
            val parsed = MfsSmsParser.parse(sender, bodyBuilder.toString()) ?: continue
            val rowId = db.enqueue(parsed, isoFormat.format(Date()))
            if (rowId != -1L) {
                added = true
            }
        }

        if (added) {
            SmsSyncDispatcher.flushPending(context)
        }
    }
}
