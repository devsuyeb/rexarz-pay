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
    val status: String,
    val verified: Boolean
)

class SmsQueueDb(context: Context) : SQLiteOpenHelper(context, "mfs_sms_queue.db", null, 2) {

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
                verified INTEGER NOT NULL DEFAULT 0,
                UNIQUE(provider, trx_id)
            )
            """.trimIndent()
        )
    }

    override fun onUpgrade(db: SQLiteDatabase, oldVersion: Int, newVersion: Int) {
        if (oldVersion < 2) {
            db.execSQL("ALTER TABLE sms_queue ADD COLUMN verified INTEGER NOT NULL DEFAULT 0")
        }
    }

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
            put("verified", 0)
        }
        return writableDatabase.insertWithOnConflict("sms_queue", null, cv, SQLiteDatabase.CONFLICT_IGNORE)
    }

    fun getPending(): List<QueuedSms> = queryRows("status = ?", arrayOf("PENDING"), 100)

    fun getAll(limit: Int = 100): List<QueuedSms> = queryRows(null, null, limit)

    fun markSent(id: Long, verified: Boolean = false) {
        val cv = ContentValues().apply {
            put("status", "SENT")
            if (verified) put("verified", 1)
        }
        writableDatabase.update("sms_queue", cv, "id = ?", arrayOf(id.toString()))
    }

    fun markVerifiedByTrx(provider: String, trxId: String, isVerified: Boolean) {
        val cv = ContentValues().apply { put("verified", if (isVerified) 1 else 0) }
        writableDatabase.update("sms_queue", cv, "provider = ? AND trx_id = ?", arrayOf(provider, trxId))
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
            "received_at DESC, id DESC",
            limit.toString()
        ).use { c ->
            val vIdx = c.getColumnIndex("verified")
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
                        status = c.getString(c.getColumnIndexOrThrow("status")),
                        verified = vIdx >= 0 && c.getInt(vIdx) == 1
                    )
                )
            }
        }
        return list
    }
}
