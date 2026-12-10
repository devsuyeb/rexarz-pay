package com.mfs.gateway

import android.Manifest
import android.content.ClipboardManager
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import android.os.Bundle
import android.widget.Button
import android.widget.EditText
import android.widget.Toast
import androidx.activity.result.contract.ActivityResultContracts
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import com.google.android.material.appbar.MaterialToolbar
import com.google.android.material.materialswitch.MaterialSwitch
import com.mfs.gateway.data.ConfigStore
import com.mfs.gateway.service.SmsListenerService

class SettingsActivity : AppCompatActivity() {

    private lateinit var config: ConfigStore
    private lateinit var switchListener: MaterialSwitch
    private lateinit var etServerUrl: EditText
    private lateinit var etDeviceKey: EditText
    private lateinit var etDeviceSecret: EditText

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

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_settings)

        config = ConfigStore(this)

        findViewById<MaterialToolbar>(R.id.toolbar).setNavigationOnClickListener { finish() }

        switchListener = findViewById(R.id.switchListener)
        etServerUrl = findViewById(R.id.etServerUrl)
        etDeviceKey = findViewById(R.id.etDeviceKey)
        etDeviceSecret = findViewById(R.id.etDeviceSecret)

        loadConfigFields()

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

        switchListener.isChecked = config.listenerEnabled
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
            val serviceIntent = Intent(this, SmsListenerService::class.java)
            if (isChecked) {
                ContextCompat.startForegroundService(this, serviceIntent)
            } else {
                stopService(serviceIntent)
            }
        }
    }

    private fun loadConfigFields() {
        etServerUrl.setText(config.serverUrl)
        etDeviceKey.setText(config.deviceKey)
        etDeviceSecret.setText(config.deviceSecret)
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
}
