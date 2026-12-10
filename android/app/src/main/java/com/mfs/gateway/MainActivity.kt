package com.mfs.gateway

import android.Manifest
import android.content.BroadcastReceiver
import android.content.ClipboardManager
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.content.pm.PackageManager
import android.os.Build
import android.os.Bundle
import android.widget.Button
import android.widget.EditText
import android.widget.TextView
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import com.google.android.material.materialswitch.MaterialSwitch
import com.mfs.gateway.data.ConfigStore
import com.mfs.gateway.data.SmsQueueDb
import com.mfs.gateway.service.SmsListenerService
import com.mfs.gateway.service.SmsSyncDispatcher

class MainActivity : AppCompatActivity() {

    private lateinit var config: ConfigStore
    private lateinit var db: SmsQueueDb

    private lateinit var tvStatus: TextView
    private lateinit var switchListener: MaterialSwitch
    private lateinit var etServerUrl: EditText
    private lateinit var etDeviceKey: EditText
    private lateinit var etDeviceSecret: EditText
    private lateinit var tvRecentLogs: TextView

    private val permissionLauncher = registerForActivityResult(
        ActivityResultContracts.RequestMultiplePermissions()
    ) { results ->
        val granted = results.values.all { it }
        Toast.makeText(
            this,
            if (granted) "Permissions granted" else "SMS permission is required",
            Toast.LENGTH_SHORT
        ).show()
    }

    private val queueReceiver = object : BroadcastReceiver() {
        override fun onReceive(context: Context?, intent: Intent?) {
            refreshLogs()
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_main)

        config = ConfigStore(this)
        db = SmsQueueDb(this)

        tvStatus = findViewById(R.id.tvStatus)
        switchListener = findViewById(R.id.switchListener)
        etServerUrl = findViewById(R.id.etServerUrl)
        etDeviceKey = findViewById(R.id.etDeviceKey)
        etDeviceSecret = findViewById(R.id.etDeviceSecret)
        tvRecentLogs = findViewById(R.id.tvRecentLogs)

        loadConfigFields()
        refreshLogs()

        findViewById<Button>(R.id.btnPermissions).setOnClickListener { requestNeededPermissions() }

        findViewById<Button>(R.id.btnPasteJson).setOnClickListener {
            val clipboard = getSystemService(Context.CLIPBOARD_SERVICE) as ClipboardManager
            val text = clipboard.primaryClip?.getItemAt(0)?.text?.toString().orEmpty()
            if (config.applyPairingJson(text)) {
                loadConfigFields()
                Toast.makeText(this, "Pairing config applied", Toast.LENGTH_SHORT).show()
            } else {
                Toast.makeText(this, "Clipboard does not contain valid pairing JSON", Toast.LENGTH_SHORT).show()
            }
        }

        findViewById<Button>(R.id.btnSaveConfig).setOnClickListener {
            config.serverUrl = etServerUrl.text.toString()
            config.deviceKey = etDeviceKey.text.toString()
            config.deviceSecret = etDeviceSecret.text.toString()
            Toast.makeText(this, "Config saved", Toast.LENGTH_SHORT).show()
        }

        findViewById<Button>(R.id.btnRetryPending).setOnClickListener {
            SmsSyncDispatcher.flushPending(this) { sent, failed ->
                runOnUiThread {
                    Toast.makeText(this, "Synced: $sent, Failed: $failed", Toast.LENGTH_SHORT).show()
                    refreshLogs()
                }
            }
        }

        switchListener.isChecked = config.listenerEnabled
        updateListenerState(config.listenerEnabled)

        switchListener.setOnCheckedChangeListener { _, isChecked ->
            if (isChecked && !hasSmsPermissions()) {
                switchListener.isChecked = false
                requestNeededPermissions()
                return@setOnCheckedChangeListener
            }
            if (isChecked && !config.isConfigured()) {
                switchListener.isChecked = false
                Toast.makeText(this, "Save server pairing config first", Toast.LENGTH_SHORT).show()
                return@setOnCheckedChangeListener
            }
            config.listenerEnabled = isChecked
            updateListenerState(isChecked)
        }
    }

    override fun onStart() {
        super.onStart()
        val filter = IntentFilter(SmsSyncDispatcher.ACTION_QUEUE_UPDATED)
        ContextCompat.registerReceiver(this, queueReceiver, filter, ContextCompat.RECEIVER_NOT_EXPORTED)
        refreshLogs()
    }

    override fun onStop() {
        super.onStop()
        unregisterReceiver(queueReceiver)
    }

    private fun loadConfigFields() {
        etServerUrl.setText(config.serverUrl)
        etDeviceKey.setText(config.deviceKey)
        etDeviceSecret.setText(config.deviceSecret)
    }

    private fun updateListenerState(enabled: Boolean) {
        val intent = Intent(this, SmsListenerService::class.java)
        if (enabled) {
            ContextCompat.startForegroundService(this, intent)
            tvStatus.text = "Listener Active (bKash, Nagad, Rocket, Upay)"
        } else {
            stopService(intent)
            tvStatus.text = "Listener Stopped"
        }
    }

    private fun hasSmsPermissions(): Boolean {
        return ContextCompat.checkSelfPermission(this, Manifest.permission.RECEIVE_SMS) == PackageManager.PERMISSION_GRANTED &&
            ContextCompat.checkSelfPermission(this, Manifest.permission.READ_SMS) == PackageManager.PERMISSION_GRANTED
    }

    private fun requestNeededPermissions() {
        val perms = mutableListOf(
            Manifest.permission.RECEIVE_SMS,
            Manifest.permission.READ_SMS
        )
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            perms.add(Manifest.permission.POST_NOTIFICATIONS)
        }
        permissionLauncher.launch(perms.toTypedArray())
    }

    private fun refreshLogs() {
        val logs = db.getRecent(20)
        if (logs.isEmpty()) {
            tvRecentLogs.text = "No SMS captured yet."
            return
        }
        tvRecentLogs.text = logs.joinToString("\n\n") { item ->
            "[${item.status}] ${item.provider.uppercase()} | ${item.amount} BDT | ${item.trxId}\n${item.receivedAt}"
        }
    }
}
