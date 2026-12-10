package com.mfs.gateway.data

import android.content.ContentValues
import android.content.Context
import android.database.sqlite.SQLiteDatabase
import android.database.sqlite.SQLiteOpenHelper
import com.mfs.gateway.parser.ParsedSms

data class QueuedSms(
    val id: Long,
    val provider: String,
    val trxId: String,
    val amount: Double,
    val senderNumber: String?,
    val txType: String,
    val rawSender: String,
    val rawBody: String,
    val receivedAt: String,
    val status: String
)

class SmsQueueDb(context: Context) : SQLiteOpenHelper(context, "mfs_sms_queue.db", null, 1) {

    override fun onCreate(db: SQLiteDatabase) {
        db.execSQL(
            """
            CREATE TABLE sms_queue (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                provider TEXT NOT NULL,
                trx_id TEXT NOT NULL,
                amount REAL NOT NULL,
                sender_number TEXT,
                tx_type TEXT NOT NULL,
                raw_sender TEXT NOT NULL,
                raw_body TEXT NOT NULL,
                received_at TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT 'PENDING',
                UNIQUE(provider, trx_id)
            )
            """.trimIndent()
        )
    }

    override fun onUpgrade(db: SQLiteDatabase, oldVersion: Int, newVersion: Int) = Unit

    fun enqueue(sms: ParsedSms, receivedAtIso: String): Long {
        val cv = ContentValues().apply {
            put("provider", sms.provider)
            put("trx_id", sms.trxId)
            put("amount", sms.amount)
            put("sender_number", sms.senderNumber)
            put("tx_type", sms.txType)
            put("raw_sender", sms.rawSender)
            put("raw_body", sms.rawBody)
            put("received_at", receivedAtIso)
            put("status", "PENDING")
        }
        return writableDatabase.insertWithOnConflict("sms_queue", null, cv, SQLiteDatabase.CONFLICT_IGNORE)
    }

    fun getPending(): List<QueuedSms> = queryRows("status = ?", arrayOf("PENDING"), 50)

    fun getRecent(limit: Int = 30): List<QueuedSms> = queryRows(null, null, limit)

    fun markSent(id: Long) {
        val cv = ContentValues().apply { put("status", "SENT") }
        writableDatabase.update("sms_queue", cv, "id = ?", arrayOf(id.toString()))
    }

    private fun queryRows(where: String?, args: Array<String>?, limit: Int): List<QueuedSms> {
        val list = mutableListOf<QueuedSms>()
        readableDatabase.query(
            "sms_queue",
            null,
            where,
            args,
            null,
            null,
            "id DESC",
            limit.toString()
        ).use { c ->
            while (c.moveToNext()) {
                list.add(
                    QueuedSms(
                        id = c.getLong(c.getColumnIndexOrThrow("id")),
                        provider = c.getString(c.getColumnIndexOrThrow("provider")),
                        trxId = c.getString(c.getColumnIndexOrThrow("trx_id")),
                        amount = c.getDouble(c.getColumnIndexOrThrow("amount")),
                        senderNumber = c.getString(c.getColumnIndexOrThrow("sender_number")),
                        txType = c.getString(c.getColumnIndexOrThrow("tx_type")),
                        rawSender = c.getString(c.getColumnIndexOrThrow("raw_sender")),
                        rawBody = c.getString(c.getColumnIndexOrThrow("raw_body")),
                        receivedAt = c.getString(c.getColumnIndexOrThrow("received_at")),
                        status = c.getString(c.getColumnIndexOrThrow("status"))
                    )
                )
            }
        }
        return list
    }
}
