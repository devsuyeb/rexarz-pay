package com.mfs.gateway.network

import com.mfs.gateway.data.ConfigStore
import com.mfs.gateway.data.QueuedSms
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL
import javax.crypto.Mac
import javax.crypto.spec.SecretKeySpec

data class WebsitePayment(
    val id: Long,
    val orderId: String,
    val amount: Double,
    val provider: String,
    val senderNumber: String,
    val trxId: String,
    val status: String,
    val verifiedBy: String,
    val createdAt: String
)

object GatewayApiClient {

    data class SendResult(val success: Boolean, val matched: Boolean = false, val message: String = "")
    data class PingOrderEvent(
        val id: Long,
        val orderId: String,
        val amount: Double,
        val provider: String,
        val trxId: String,
        val status: String,
        val verifiedBy: String
    )
    data class PingResult(val success: Boolean, val recentOrders: List<PingOrderEvent> = emptyList())
    data class OverviewResult(
        val success: Boolean,
        val payments: List<WebsitePayment> = emptyList(),
        val matchedSmsKeys: Set<String> = emptySet(),
        val message: String = ""
    )

    fun sendSms(config: ConfigStore, sms: QueuedSms): SendResult {
        if (!config.isConfigured()) {
            return SendResult(false, message = "Gateway credentials not configured")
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

        val res = signedRequest(config, "POST", "/api/v1/sms/ingest.php", "", payload)
        if (!res.first) return SendResult(false, message = res.second)

        return try {
            val obj = JSONObject(res.second)
            val data = obj.optJSONObject("data")
            val matched = data?.optBoolean("matched", false) ?: false
            SendResult(true, matched = matched, message = obj.optString("message", "Synced"))
        } catch (_: Exception) {
            SendResult(true, matched = false, message = "Synced")
        }
    }

    fun fetchOverview(config: ConfigStore): OverviewResult {
        if (!config.isConfigured()) {
            return OverviewResult(false, message = "Configure server in Settings first")
        }
        val res = signedRequest(config, "GET", "/api/v1/device/overview.php", "", "")
        if (!res.first) return OverviewResult(false, message = res.second)

        return try {
            val root = JSONObject(res.second)
            val data = root.optJSONObject("data") ?: return OverviewResult(false, message = "Empty response")

            val payments = mutableListOf<WebsitePayment>()
            val pArr = data.optJSONArray("payments")
            if (pArr != null) {
                for (i in 0 until pArr.length()) {
                    val o = pArr.getJSONObject(i)
                    payments.add(
                        WebsitePayment(
                            id = o.optLong("id"),
                            orderId = optStr(o, "merchant_order_id"),
                            amount = o.optDouble("amount", 0.0),
                            provider = optStr(o, "provider"),
                            senderNumber = optStr(o, "sender_number"),
                            trxId = optStr(o, "trx_id"),
                            status = optStr(o, "status"),
                            verifiedBy = optStr(o, "verified_by"),
                            createdAt = optStr(o, "created_at")
                        )
                    )
                }
            }

            val matchedKeys = mutableSetOf<String>()
            val sArr = data.optJSONArray("sms_statuses")
            if (sArr != null) {
                for (i in 0 until sArr.length()) {
                    val o = sArr.getJSONObject(i)
                    if (o.optString("status") == "matched") {
                        matchedKeys.add("${o.optString("provider")}:${o.optString("trx_id")}")
                    }
                }
            }

            OverviewResult(true, payments = payments, matchedSmsKeys = matchedKeys)
        } catch (e: Exception) {
            OverviewResult(false, message = e.message ?: "Parse error")
        }
    }

    fun manualVerify(config: ConfigStore, paymentId: Long, approve: Boolean): SendResult {
        if (!config.isConfigured()) return SendResult(false, message = "Not configured")
        val payload = JSONObject().apply {
            put("payment_id", paymentId)
            put("action", if (approve) "approve" else "reject")
        }.toString()
        val res = signedRequest(config, "POST", "/api/v1/device/verify.php", "", payload)
        return SendResult(res.first, message = res.second)
    }

    fun sendPing(
        config: ConfigStore,
        listenerActive: Boolean,
        unsentCount: Int,
        batteryUnrestricted: Boolean
    ): PingResult {
        if (!config.isConfigured()) return PingResult(false)
        val payload = JSONObject().apply {
            put("listener_active", listenerActive)
            put("unsent_count", unsentCount)
            put("battery_unrestricted", batteryUnrestricted)
        }.toString()
        val res = signedRequest(config, "POST", "/api/v1/device/ping.php", "", payload)
        if (!res.first) return PingResult(false)

        return try {
            val data = JSONObject(res.second).optJSONObject("data")
            val arr = data?.optJSONArray("recent_orders")
            val list = mutableListOf<PingOrderEvent>()
            if (arr != null) {
                for (i in 0 until arr.length()) {
                    val o = arr.getJSONObject(i)
                    list.add(
                        PingOrderEvent(
                            id = o.optLong("id"),
                            orderId = optStr(o, "merchant_order_id"),
                            amount = o.optDouble("amount", 0.0),
                            provider = optStr(o, "provider"),
                            trxId = optStr(o, "trx_id"),
                            status = optStr(o, "status"),
                            verifiedBy = optStr(o, "verified_by")
                        )
                    )
                }
            }
            PingResult(true, list)
        } catch (_: Exception) {
            PingResult(true)
        }
    }

    private fun signedRequest(
        config: ConfigStore,
        method: String,
        path: String,
        query: String,
        body: String
    ): Pair<Boolean, String> {
        val timestamp = (System.currentTimeMillis() / 1000L).toString()
        val signData = if (method == "GET") query else body
        val signature = hmacSha256("$timestamp.$signData", config.deviceSecret)

        return try {
            val fullUrl = if (query.isNotEmpty()) "${config.serverUrl}$path?$query" else "${config.serverUrl}$path"
            val conn = (URL(fullUrl).openConnection() as HttpURLConnection).apply {
                requestMethod = method
                connectTimeout = 10_000
                readTimeout = 10_000
                setRequestProperty("X-Device-Key", config.deviceKey)
                setRequestProperty("X-Timestamp", timestamp)
                setRequestProperty("X-Signature", signature)
                if (method == "POST") {
                    doOutput = true
                    setRequestProperty("Content-Type", "application/json; charset=utf-8")
                }
            }

            if (method == "POST") {
                conn.outputStream.use { os -> os.write(body.toByteArray(Charsets.UTF_8)) }
            }

            val code = conn.responseCode
            val stream = if (code in 200..299) conn.inputStream else conn.errorStream
            val respBody = stream?.bufferedReader()?.readText().orEmpty()
            conn.disconnect()

            Pair(code in 200..299, respBody)
        } catch (e: Exception) {
            Pair(false, e.message ?: "Network error")
        }
    }

    private fun optStr(obj: JSONObject, key: String): String {
        return if (obj.isNull(key)) "" else obj.optString(key, "")
    }

    private fun hmacSha256(data: String, secret: String): String {
        val mac = Mac.getInstance("HmacSHA256")
        mac.init(SecretKeySpec(secret.toByteArray(Charsets.UTF_8), "HmacSHA256"))
        return mac.doFinal(data.toByteArray(Charsets.UTF_8))
            .joinToString("") { "%02x".format(it) }
    }
}
