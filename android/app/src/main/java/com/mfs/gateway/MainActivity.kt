package com.mfs.gateway

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.graphics.Color
import android.os.Bundle
import android.view.View
import android.widget.Button
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import com.google.android.material.appbar.MaterialToolbar
import com.google.android.material.card.MaterialCardView
import com.google.android.material.chip.Chip
import com.google.android.material.chip.ChipGroup
import com.google.android.material.tabs.TabLayout
import com.mfs.gateway.data.ConfigStore
import com.mfs.gateway.data.QueuedSms
import com.mfs.gateway.data.SmsQueueDb
import com.mfs.gateway.network.GatewayApiClient
import com.mfs.gateway.network.WebsitePayment
import com.mfs.gateway.service.SmsListenerService
import com.mfs.gateway.service.SmsSyncDispatcher
import java.util.concurrent.Executors

class MainActivity : AppCompatActivity() {

    private lateinit var config: ConfigStore
    private lateinit var db: SmsQueueDb
    private lateinit var toolbar: MaterialToolbar
    private lateinit var tabLayout: TabLayout
    private lateinit var filterChipGroup: ChipGroup
    private lateinit var btnSyncPending: Button
    private lateinit var listContainer: LinearLayout

    private val ioExecutor = Executors.newSingleThreadExecutor()

    private var activeTab = 0 // 0 = SMS Logs, 1 = Payments
    private var smsFilter = "all" // all | sent | not_sent | verified | unverified
    private var paymentFilter = "all" // all | pending | paid
    private var cachedPayments: List<WebsitePayment> = emptyList()

    private val queueReceiver = object : BroadcastReceiver() {
        override fun onReceive(context: Context?, intent: Intent?) {
            renderList()
            refreshServerOverview()
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_main)

        config = ConfigStore(this)
        db = SmsQueueDb(this)

        toolbar = findViewById(R.id.toolbar)
        tabLayout = findViewById(R.id.tabLayout)
        filterChipGroup = findViewById(R.id.filterChipGroup)
        btnSyncPending = findViewById(R.id.btnSyncPending)
        listContainer = findViewById(R.id.listContainer)

        toolbar.setOnMenuItemClickListener { item ->
            when (item.itemId) {
                R.id.action_settings -> {
                    startActivity(Intent(this, SettingsActivity::class.java))
                    true
                }
                R.id.action_refresh -> {
                    refreshServerOverview()
                    true
                }
                else -> false
            }
        }

        btnSyncPending.setOnClickListener {
            SmsSyncDispatcher.flushPending(this) { sent, failed ->
                runOnUiThread {
                    Toast.makeText(this, "Synced: $sent, Failed: $failed", Toast.LENGTH_SHORT).show()
                    renderList()
                    refreshServerOverview()
                }
            }
        }

        tabLayout.addOnTabSelectedListener(object : TabLayout.OnTabSelectedListener {
            override fun onTabSelected(tab: TabLayout.Tab) {
                activeTab = tab.position
                rebuildFilterChips()
                renderList()
                if (activeTab == 1) refreshServerOverview()
            }
            override fun onTabUnselected(tab: TabLayout.Tab) = Unit
            override fun onTabReselected(tab: TabLayout.Tab) = Unit
        })

        rebuildFilterChips()
    }

    override fun onStart() {
        super.onStart()
        val filter = IntentFilter(SmsSyncDispatcher.ACTION_QUEUE_UPDATED)
        ContextCompat.registerReceiver(this, queueReceiver, filter, ContextCompat.RECEIVER_NOT_EXPORTED)

        if (config.listenerEnabled) {
            ContextCompat.startForegroundService(this, Intent(this, SmsListenerService::class.java))
            toolbar.subtitle = "Listener Active · bKash, Nagad, Rocket, Upay"
        } else {
            toolbar.subtitle = "Listener Stopped (Open Settings)"
        }

        renderList()
        refreshServerOverview()
    }

    override fun onStop() {
        super.onStop()
        unregisterReceiver(queueReceiver)
    }

    private fun rebuildFilterChips() {
        filterChipGroup.removeAllViews()
        if (activeTab == 0) {
            btnSyncPending.visibility = View.VISIBLE
            val options = listOf(
                "all" to "All",
                "sent" to "Sent",
                "not_sent" to "Not Sent",
                "verified" to "Verified",
                "unverified" to "Unverified"
            )
            addChips(options, smsFilter) { selected ->
                smsFilter = selected
                renderList()
            }
        } else {
            btnSyncPending.visibility = View.GONE
            val options = listOf(
                "all" to "All",
                "pending" to "Pending / Review",
                "paid" to "Paid"
            )
            addChips(options, paymentFilter) { selected ->
                paymentFilter = selected
                renderList()
            }
        }
    }

    private fun addChips(options: List<Pair<String, String>>, current: String, onSelect: (String) -> Unit) {
        for ((key, label) in options) {
            val chip = Chip(this).apply {
                text = label
                isCheckable = true
                isChecked = (key == current)
                setOnClickListener { onSelect(key) }
            }
            filterChipGroup.addView(chip)
        }
    }

    private fun refreshServerOverview() {
        if (!config.isConfigured()) return
        ioExecutor.execute {
            val res = GatewayApiClient.fetchOverview(config)
            if (res.success) {
                for (key in res.matchedSmsKeys) {
                    val parts = key.split(":", limit = 2)
                    if (parts.size == 2) {
                        db.markVerifiedByTrx(parts[0], parts[1], true)
                    }
                }
                cachedPayments = res.payments
                runOnUiThread { renderList() }
            }
        }
    }

    private fun renderList() {
        listContainer.removeAllViews()
        if (activeTab == 0) {
            renderSmsList()
        } else {
            renderPaymentsList()
        }
    }

    private fun renderSmsList() {
        val all = db.getAll(100)
        val filtered = all.filter { sms ->
            when (smsFilter) {
                "sent" -> sms.status == "SENT"
                "not_sent" -> sms.status != "SENT"
                "verified" -> sms.verified
                "unverified" -> !sms.verified
                else -> true
            }
        }

        if (filtered.isEmpty()) {
            addEmptyState("No SMS matching filter.")
            return
        }

        for (sms in filtered) {
            addSmsCard(sms)
        }
    }

    private fun renderPaymentsList() {
        if (!config.isConfigured()) {
            addEmptyState("Configure server in Settings to load website payments.")
            return
        }
        val filtered = cachedPayments.filter { p ->
            when (paymentFilter) {
                "pending" -> p.status in listOf("awaiting_payment", "pending_verification", "manual_review")
                "paid" -> p.status == "paid"
                else -> true
            }
        }

        if (filtered.isEmpty()) {
            addEmptyState("No website payments found.")
            return
        }

        for (p in filtered) {
            addPaymentCard(p)
        }
    }

    private fun addSmsCard(sms: QueuedSms) {
        val card = createCard()
        val box = createCardContent()

        val title = TextView(this).apply {
            text = "${sms.provider.uppercase()} · ${"%.2f".format(sms.amount)} BDT"
            textSize = 15f
            setTypeface(typeface, android.graphics.Typeface.BOLD)
        }
        val trxLine = TextView(this).apply {
            text = "TrxID: ${sms.trxId}" + (if (!sms.senderNumber.isNullOrBlank()) " · From: ${sms.senderNumber}" else "")
            textSize = 13f
        }
        val syncText = if (sms.status == "SENT") "Sent" else "Not Sent"
        val verifyText = if (sms.verified) "Verified" else "Unverified"
        val meta = TextView(this).apply {
            text = "$syncText · $verifyText · ${sms.receivedAt}"
            textSize = 12f
            setTextColor(if (sms.verified) Color.parseColor("#16A34A") else Color.parseColor("#94A3B8"))
        }

        box.addView(title)
        box.addView(trxLine)
        box.addView(meta)
        card.addView(box)
        listContainer.addView(card)
    }

    private fun addPaymentCard(p: WebsitePayment) {
        val card = createCard()
        val box = createCardContent()

        val title = TextView(this).apply {
            text = "#${p.orderId} · ${"%.2f".format(p.amount)} BDT"
            textSize = 15f
            setTypeface(typeface, android.graphics.Typeface.BOLD)
        }
        val detail = TextView(this).apply {
            val prov = if (p.provider.isNotBlank()) p.provider.uppercase() else "-"
            val trx = if (p.trxId.isNotBlank()) p.trxId else "-"
            val snd = if (p.senderNumber.isNotBlank()) " · ${p.senderNumber}" else ""
            text = "$prov · TrxID: $trx$snd"
            textSize = 13f
        }
        val statusLine = TextView(this).apply {
            val by = if (p.verifiedBy.isNotBlank()) " (${p.verifiedBy})" else ""
            text = "Status: ${p.status.replace('_', ' ')}$by · ${p.createdAt}"
            textSize = 12f
            setTextColor(
                when (p.status) {
                    "paid" -> Color.parseColor("#16A34A")
                    "rejected", "expired" -> Color.parseColor("#DC2626")
                    else -> Color.parseColor("#D97706")
                }
            )
        }

        box.addView(title)
        box.addView(detail)
        box.addView(statusLine)

        if (p.status in listOf("awaiting_payment", "pending_verification", "manual_review")) {
            val actions = LinearLayout(this).apply {
                orientation = LinearLayout.HORIZONTAL
                setPadding(0, 12, 0, 0)
            }
            val btnApprove = Button(this).apply {
                text = "Manual Verify"
                setOnClickListener { performManualVerify(p.id, true) }
            }
            val btnReject = Button(this, null, com.google.android.material.R.attr.materialButtonOutlinedStyle).apply {
                text = "Reject"
                setOnClickListener { performManualVerify(p.id, false) }
            }
            actions.addView(btnApprove)
            actions.addView(btnReject)
            box.addView(actions)
        }

        card.addView(box)
        listContainer.addView(card)
    }

    private fun performManualVerify(paymentId: Long, approve: Boolean) {
        ioExecutor.execute {
            val res = GatewayApiClient.manualVerify(config, paymentId, approve)
            runOnUiThread {
                Toast.makeText(
                    this,
                    if (res.success) (if (approve) "Payment verified" else "Payment rejected") else "Failed: ${res.message}",
                    Toast.LENGTH_SHORT
                ).show()
                refreshServerOverview()
            }
        }
    }

    private fun createCard(): MaterialCardView {
        return MaterialCardView(this).apply {
            layoutParams = LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT,
                LinearLayout.LayoutParams.WRAP_CONTENT
            ).apply { setMargins(0, 0, 0, 16) }
            radius = 24f
            strokeWidth = 2
        }
    }

    private fun createCardContent(): LinearLayout {
        return LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(28, 24, 28, 24)
        }
    }

    private fun addEmptyState(message: String) {
        val tv = TextView(this).apply {
            text = message
            textSize = 14f
            setPadding(12, 32, 12, 32)
        }
        listContainer.addView(tv)
    }
}
