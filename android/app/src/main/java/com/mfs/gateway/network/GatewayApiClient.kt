package com.mfs.gateway.network

import com.mfs.gateway.data.ConfigStore
import com.mfs.gateway.data.QueuedSms
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL
import javax.crypto.Mac
import javax.crypto.spec.SecretKeySpec

object GatewayApiClient {

    data class SendResult(val success: Boolean, val message: String)

    fun sendSms(config: ConfigStore, sms: QueuedSms): SendResult {
        if (!config.isConfigured()) {
            return SendResult(false, "Gateway credentials not configured")
        }

        val payload = JSONObject().apply {
            put("provider", sms.provider)
            put("trx_id", sms.trxId)
            put("amount", sms.amount)
            if (!sms.senderNumber.isNullOrBlank()) {
                put("sender_number", sms.senderNumber)
            }
            put("tx_type", sms.txType)
            put("raw_sender", sms.rawSender)
            put("raw_body", sms.rawBody)
            put("received_at", sms.receivedAt)
        }.toString()

        val timestamp = (System.currentTimeMillis() / 1000L).toString()
        val signature = hmacSha256("$timestamp.$payload", config.deviceSecret)

        return try {
            val url = URL("${config.serverUrl}/api/v1/sms/ingest.php")
            val conn = (url.openConnection() as HttpURLConnection).apply {
                requestMethod = "POST"
                connectTimeout = 10_000
                readTimeout = 10_000
                doOutput = true
                setRequestProperty("Content-Type", "application/json; charset=utf-8")
                setRequestProperty("X-Device-Key", config.deviceKey)
                setRequestProperty("X-Timestamp", timestamp)
                setRequestProperty("X-Signature", signature)
            }

            conn.outputStream.use { os ->
                os.write(payload.toByteArray(Charsets.UTF_8))
            }

            val code = conn.responseCode
            val stream = if (code in 200..299) conn.inputStream else conn.errorStream
            val body = stream?.bufferedReader()?.readText().orEmpty()
            conn.disconnect()

            if (code in 200..299) {
                SendResult(true, "Synced ($code)")
            } else {
                SendResult(false, "HTTP $code: $body")
            }
        } catch (e: Exception) {
            SendResult(false, e.message ?: "Network error")
        }
    }

    private fun hmacSha256(data: String, secret: String): String {
        val mac = Mac.getInstance("HmacSHA256")
        mac.init(SecretKeySpec(secret.toByteArray(Charsets.UTF_8), "HmacSHA256"))
        return mac.doFinal(data.toByteArray(Charsets.UTF_8))
            .joinToString("") { "%02x".format(it) }
    }
}
