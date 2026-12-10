package com.mfs.gateway.parser

data class ParsedSms(
    val provider: String,
    val trxId: String,
    val amount: Double,
    val senderNumber: String?,
    val txType: String,
    val rawSender: String,
    val rawBody: String
)

object MfsSmsParser {

    private val OFFICIAL_SENDERS = mapOf(
        "bkash" to "bkash",
        "nagad" to "nagad",
        "16216" to "rocket",
        "rocket" to "rocket",
        "dbbl" to "rocket",
        "upay" to "upay"
    )

    private val AMOUNT_REGEX = Regex(
        """(?:Tk|BDT)\s*([\d,]+(?:\.\d{1,2})?)""",
        RegexOption.IGNORE_CASE
    )
    private val TRX_REGEX = Regex(
        """(?:TrxID|TxnId|Transaction\s*ID|Txn\s*ID)\s*[:\-]?\s*([A-Za-z0-9]+)""",
        RegexOption.IGNORE_CASE
    )
    private val SENDER_REGEX = Regex(
        """(?:from|Sender)\s*[:\-]?\s*(\+?8801\d{9}|01\d{9})""",
        RegexOption.IGNORE_CASE
    )

    fun parse(rawSender: String, rawBody: String): ParsedSms? {
        val normalizedSender = rawSender.trim().lowercase()
        val provider = OFFICIAL_SENDERS.entries.firstOrNull { (key, _) ->
            normalizedSender == key || normalizedSender.contains(key)
        }?.value ?: return null

        // Ignore outgoing/sent confirmations or OTP messages
        val lowerBody = rawBody.lowercase()
        val isIncoming = lowerBody.contains("received") ||
            lowerBody.contains("cash in") ||
            lowerBody.contains("credited") ||
            lowerBody.contains("payment")
        if (!isIncoming || lowerBody.contains("otp") || lowerBody.contains("verification code")) {
            return null
        }

        val amountMatch = AMOUNT_REGEX.find(rawBody) ?: return null
        val amount = amountMatch.groupValues[1].replace(",", "").toDoubleOrNull() ?: return null
        if (amount <= 0.0) return null

        val trxMatch = TRX_REGEX.find(rawBody) ?: return null
        val trxId = trxMatch.groupValues[1].trim().uppercase()
        if (trxId.length < 5) return null

        val senderNumber = SENDER_REGEX.find(rawBody)?.groupValues?.get(1)?.let { cleanPhone(it) }

        val txType = when {
            lowerBody.contains("payment") -> "payment"
            lowerBody.contains("cash in") -> "cash_in"
            lowerBody.contains("received") -> "send_money"
            else -> "unknown"
        }

        return ParsedSms(
            provider = provider,
            trxId = trxId,
            amount = amount,
            senderNumber = senderNumber,
            txType = txType,
            rawSender = rawSender.trim(),
            rawBody = rawBody.trim()
        )
    }

    private fun cleanPhone(raw: String): String {
        val digits = raw.filter { it.isDigit() }
        return if (digits.startsWith("880") && digits.length >= 13) {
            "0" + digits.substring(3)
        } else {
            digits
        }
    }
}
