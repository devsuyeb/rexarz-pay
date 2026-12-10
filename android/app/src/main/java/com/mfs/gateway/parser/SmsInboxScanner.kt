package com.mfs.gateway.parser

import android.Manifest
import android.content.Context
import android.content.pm.PackageManager
import android.provider.Telephony
import androidx.core.content.ContextCompat
import com.mfs.gateway.data.SmsQueueDb
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

object SmsInboxScanner {

    /**
     * Scans recent inbox SMS (default last 2 hours) to recover any missed SMS_RECEIVED broadcasts.
     * Deduplication is handled by SmsQueueDb UNIQUE(provider, trx_id).
     */
    fun scanRecentInbox(context: Context, lookbackMillis: Long = 2L * 60L * 60L * 1000L): Int {
        if (ContextCompat.checkSelfPermission(context, Manifest.permission.READ_SMS) != PackageManager.PERMISSION_GRANTED) {
            return 0
        }

        val cutoff = System.currentTimeMillis() - lookbackMillis
        val db = SmsQueueDb(context)
        val isoFormat = SimpleDateFormat("yyyy-MM-dd HH:mm:ss", Locale.US)
        var added = 0

        try {
            context.contentResolver.query(
                Telephony.Sms.Inbox.CONTENT_URI,
                arrayOf(Telephony.Sms.ADDRESS, Telephony.Sms.BODY, Telephony.Sms.DATE),
                "${Telephony.Sms.DATE} >= ?",
                arrayOf(cutoff.toString()),
                "${Telephony.Sms.DATE} DESC"
            )?.use { cursor ->
                val addrIdx = cursor.getColumnIndexOrThrow(Telephony.Sms.ADDRESS)
                val bodyIdx = cursor.getColumnIndexOrThrow(Telephony.Sms.BODY)
                val dateIdx = cursor.getColumnIndexOrThrow(Telephony.Sms.DATE)

                var checked = 0
                while (cursor.moveToNext() && checked < 250) {
                    checked++
                    val sender = cursor.getString(addrIdx) ?: continue
                    val body = cursor.getString(bodyIdx) ?: continue
                    val timestamp = cursor.getLong(dateIdx)

                    val parsed = MfsSmsParser.parse(sender, body) ?: continue
                    val rowId = db.enqueue(parsed, isoFormat.format(Date(timestamp)))
                    if (rowId != -1L) {
                        added++
                    }
                }
            }
        } catch (_: Exception) {
        }
        return added
    }
}
