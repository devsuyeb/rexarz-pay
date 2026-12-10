package com.mfs.gateway.data

import android.content.Context
import org.json.JSONObject

class ConfigStore(context: Context) {
    private val prefs = context.getSharedPreferences("mfs_gateway_prefs", Context.MODE_PRIVATE)

    var serverUrl: String
        get() = prefs.getString("server_url", "") ?: ""
        set(value) = prefs.edit().putString("server_url", value.trim().trimEnd('/')).apply()

    var deviceKey: String
        get() = prefs.getString("device_key", "") ?: ""
        set(value) = prefs.edit().putString("device_key", value.trim()).apply()

    var deviceSecret: String
        get() = prefs.getString("device_secret", "") ?: ""
        set(value) = prefs.edit().putString("device_secret", value.trim()).apply()

    var listenerEnabled: Boolean
        get() = prefs.getBoolean("listener_enabled", false)
        set(value) = prefs.edit().putBoolean("listener_enabled", value).apply()

    var hasOrderBaseline: Boolean
        get() = prefs.getBoolean("has_order_baseline", false)
        set(value) = prefs.edit().putBoolean("has_order_baseline", value).apply()

    fun getNotifiedOrderKeys(): MutableSet<String> {
        return prefs.getStringSet("notified_order_keys", emptySet())?.toMutableSet() ?: mutableSetOf()
    }

    fun saveNotifiedOrderKeys(keys: Set<String>) {
        // Keep only the latest 100 entries to prevent unbounded preference growth
        val trimmed = if (keys.size > 100) keys.toList().takeLast(100).toSet() else keys
        prefs.edit().putStringSet("notified_order_keys", trimmed).apply()
    }

    fun isConfigured(): Boolean =
        serverUrl.isNotBlank() && deviceKey.isNotBlank() && deviceSecret.isNotBlank()

    fun applyPairingJson(rawJson: String): Boolean {
        return try {
            val obj = JSONObject(rawJson)
            val url = obj.optString("server_url", "").trim().trimEnd('/')
            val key = obj.optString("device_key", "").trim()
            val secret = obj.optString("device_secret", "").trim()
            if (url.isBlank() || key.isBlank() || secret.isBlank()) return false
            serverUrl = url
            deviceKey = key
            deviceSecret = secret
            true
        } catch (_: Exception) {
            false
        }
    }
}
