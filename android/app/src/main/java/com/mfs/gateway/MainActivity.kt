package com.mfs.gateway

import android.Manifest
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.content.pm.PackageManager
import android.content.res.ColorStateList
import android.os.Bundle
import android.view.Gravity
import android.view.View
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.core.content.ContextCompat
import com.google.android.material.appbar.MaterialToolbar
import com.google.android.material.button.MaterialButton
import com.google.android.material.card.MaterialCardView
import com.google.android.material.chip.Chip
import com.google.android.material.chip.ChipGroup
import com.google.android.material.tabs.TabLayout
import com.mfs.gateway.data.ConfigStore
import com.mfs.gateway.data.QueuedSms
import com.mfs.gateway.data.SmsQueueDb
import com.mfs.gateway.network.GatewayApiClient
import com.mfs.gateway.network.WebsitePayment
import com.mfs.gateway.parser.SmsInboxScanner
import com.mfs.gateway.service.SmsListenerService
import com.mfs.gateway.service.SmsSyncDispatcher
import java.util.concurrent.Executors

class MainActivity : AppCompatActivity() {

    companion object {
        const val EXTRA_OPEN_TAB = "extra_open_tab"
    }

    private lateinit var config: ConfigStore
    private lateinit var db: SmsQueueDb
    private lateinit var toolbar: MaterialToolbar
    private lateinit var viewStatusDot: View
    private lateinit var tvStatCollected: TextView
    private lateinit var tvStatUnsent: TextView
    private lateinit var tvStatPending: TextView
    private lateinit var tabLayout: TabLayout
    private lateinit var filterChipGroup: ChipGroup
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
        viewStatusDot = findViewById(R.id.viewStatusDot)
        tvStatCollected = findViewById(R.id.tvStatCollected)
        tvStatUnsent = findViewById(R.id.tvStatUnsent)
        tvStatPending = findViewById(R.id.tvStatPending)
        tabLayout = findViewById(R.id.tabLayout)
        filterChipGroup = findViewById(R.id.filterChipGroup)
        listContainer = findViewById(R.id.listContainer)

        toolbar.setOnMenuItemClickListener { item ->
            when (item.itemId) {
                R.id.action_settings -> {
                    startActivity(Intent(this, SettingsActivity::class.java))
                    true
                }
                R.id.action_refresh -> {
                    triggerManualReload()
                    true
                }
                else -> false
            }
        }

        findViewById<MaterialCardView>(R.id.cardStatUnsent).setOnClickListener {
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
        handleTabIntent(intent)
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        handleTabIntent(intent)
    }

    private fun handleTabIntent(intent: Intent?) {
        val targetTab = intent?.getIntExtra(EXTRA_OPEN_TAB, -1) ?: -1
        if (targetTab in 0..1 && tabLayout.selectedTabPosition != targetTab) {
            tabLayout.getTabAt(targetTab)?.select()
        }
    }

    override fun onStart() {
        super.onStart()
        val filter = IntentFilter(SmsSyncDispatcher.ACTION_QUEUE_UPDATED)
        ContextCompat.registerReceiver(this, queueReceiver, filter, ContextCompat.RECEIVER_NOT_EXPORTED)

        if (config.listenerEnabled) {
            ContextCompat.startForegroundService(this, Intent(this, SmsListenerService::class.java))
            viewStatusDot.backgroundTintList = ColorStateList.valueOf(ContextCompat.getColor(this, R.color.rexarz_green))
        } else {
            viewStatusDot.backgroundTintList = ColorStateList.valueOf(ContextCompat.getColor(this, R.color.rexarz_red))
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
            val options = listOf(
                "all" to "All",
                "pending" to "Pending",
                "paid" to "Paid"
            )
            addChips(options, paymentFilter) { selected ->
                paymentFilter = selected
                renderList()
            }
        }
    }

    private fun addChips(options: List<Pair<String, String>>, current: String, onSelect: (String) -> Unit) {
        val checkedColor = ContextCompat.getColor(this, R.color.rexarz_orange)
        val surfaceColor = ContextCompat.getColor(this, R.color.rexarz_surface)
        val borderColor = ContextCompat.getColor(this, R.color.rexarz_border)
        val textColor = ContextCompat.getColor(this, R.color.rexarz_text)

        for ((key, label) in options) {
            val isSelected = (key == current)
            val chip = Chip(this).apply {
                text = label
                isCheckable = true
                isChecked = isSelected
                setTextColor(textColor)
                chipStrokeWidth = 2f
                chipStrokeColor = ColorStateList.valueOf(if (isSelected) checkedColor else borderColor)
                chipBackgroundColor = ColorStateList.valueOf(if (isSelected) checkedColor else surfaceColor)
                setOnClickListener {
                    onSelect(key)
                    rebuildFilterChips()
                }
            }
            filterChipGroup.addView(chip)
        }
    }

    private fun triggerManualReload() {
        val hasReadSms = ContextCompat.checkSelfPermission(
            this,
            Manifest.permission.READ_SMS
        ) == PackageManager.PERMISSION_GRANTED

        ioExecutor.execute {
            val found = if (hasReadSms) {
                SmsInboxScanner.scanRecentInbox(this, 30L * 24L * 60L * 60L * 1000L)
            } else {
                0
            }
            SmsSyncDispatcher.flushPending(this) { sent, _ ->
                refreshServerOverview()
                runOnUiThread {
                    renderList()
                    val msg = when {
                        !hasReadSms -> "Refreshed · Grant SMS permission in Settings for inbox scan"
                        found > 0 -> "Synced · $found new SMS found"
                        sent > 0 -> "Synced · $sent pending SMS sent"
                        else -> "Refreshed · Up to date"
                    }
                    Toast.makeText(this, msg, Toast.LENGTH_SHORT).show()
                }
            }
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

    private fun updateStats(allSms: List<QueuedSms>) {
        tvStatCollected.text = allSms.size.toString()
        tvStatUnsent.text = allSms.count { it.status != "SENT" }.toString()
        tvStatPending.text = cachedPayments.count {
            it.status in listOf("awaiting_payment", "pending_verification", "manual_review")
        }.toString()
    }

    private fun renderList() {
        val allSms = db.getAll(100)
        updateStats(allSms)

        listContainer.removeAllViews()
        if (activeTab == 0) {
            renderSmsList(allSms)
        } else {
            renderPaymentsList()
        }
    }

    private fun renderSmsList(all: List<QueuedSms>) {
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
            addEmptyState("No SMS captured yet", "Incoming bKash, Nagad, Rocket, and Upay SMS will appear here.")
            return
        }

        for (sms in filtered) {
            addSmsCard(sms)
        }
    }

    private fun renderPaymentsList() {
        if (!config.isConfigured()) {
            addEmptyState("Server not paired", "Open Settings to paste your Pairing JSON.")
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
            addEmptyState("No payments found", "Orders created on your website will appear here.")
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
            setTextColor(ContextCompat.getColor(context, R.color.rexarz_text))
            setTypeface(typeface, android.graphics.Typeface.BOLD)
        }
        val trxLine = TextView(this).apply {
            text = "TrxID: ${sms.trxId}" + (if (!sms.senderNumber.isNullOrBlank()) " · ${sms.senderNumber}" else "")
            textSize = 13f
            setPadding(0, 4, 0, 4)
            setTextColor(ContextCompat.getColor(context, R.color.rexarz_text_muted))
        }
        val syncText = if (sms.status == "SENT") "Sent" else "Not Sent"
        val verifyText = if (sms.verified) "Verified" else "Unverified"
        val meta = TextView(this).apply {
            text = "$syncText · $verifyText · ${sms.receivedAt}"
            textSize = 12f
            setTextColor(
                ContextCompat.getColor(
                    context,
                    if (sms.verified) R.color.rexarz_green else R.color.rexarz_text_muted
                )
            )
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
            setTextColor(ContextCompat.getColor(context, R.color.rexarz_text))
            setTypeface(typeface, android.graphics.Typeface.BOLD)
        }
        val detail = TextView(this).apply {
            text = if (p.provider.isBlank() && p.trxId.isBlank()) {
                "No TrxID submitted"
            } else {
                val prov = if (p.provider.isNotBlank()) p.provider.uppercase() else "-"
                val trx = if (p.trxId.isNotBlank()) p.trxId else "-"
                val snd = if (p.senderNumber.isNotBlank()) " · ${p.senderNumber}" else ""
                "$prov · TrxID: $trx$snd"
            }
            textSize = 13f
            setPadding(0, 4, 0, 4)
            setTextColor(ContextCompat.getColor(context, R.color.rexarz_text_muted))
        }
        val statusLine = TextView(this).apply {
            val by = if (p.verifiedBy.isNotBlank()) " (${p.verifiedBy})" else ""
            text = "${p.status.replace('_', ' ').uppercase()}$by · ${p.createdAt}"
            textSize = 12f
            setTextColor(
                ContextCompat.getColor(
                    context,
                    when (p.status) {
                        "paid" -> R.color.rexarz_green
                        "rejected", "expired" -> R.color.rexarz_red
                        else -> R.color.rexarz_text_muted
                    }
                )
            )
        }

        box.addView(title)
        box.addView(detail)
        box.addView(statusLine)

        if (p.status in listOf("awaiting_payment", "pending_verification", "manual_review")) {
            val actions = LinearLayout(this).apply {
                orientation = LinearLayout.HORIZONTAL
                setPadding(0, 20, 0, 0)
            }
            val orange = ContextCompat.getColor(this, R.color.rexarz_orange)
            val surfaceAlt = ContextCompat.getColor(this, R.color.rexarz_surface_alt)
            val border = ContextCompat.getColor(this, R.color.rexarz_border)
            val white = ContextCompat.getColor(this, R.color.rexarz_text)

            val btnApprove = MaterialButton(this).apply {
                layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f).apply {
                    marginEnd = 10
                }
                text = "Verify"
                isAllCaps = false
                cornerRadius = 22
                backgroundTintList = ColorStateList.valueOf(orange)
                setTextColor(white)
                setOnClickListener { performManualVerify(p.id, true) }
            }
            val btnReject = MaterialButton(this).apply {
                layoutParams = LinearLayout.LayoutParams(0, LinearLayout.LayoutParams.WRAP_CONTENT, 1f).apply {
                    marginStart = 10
                }
                text = "Reject"
                isAllCaps = false
                cornerRadius = 22
                backgroundTintList = ColorStateList.valueOf(surfaceAlt)
                strokeColor = ColorStateList.valueOf(border)
                strokeWidth = 2
                setTextColor(white)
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
            ).apply { setMargins(0, 0, 0, 14) }
            radius = 28f
            strokeWidth = 2
            setCardBackgroundColor(ContextCompat.getColor(context, R.color.rexarz_surface))
            strokeColor = ContextCompat.getColor(context, R.color.rexarz_border)
        }
    }

    private fun createCardContent(): LinearLayout {
        return LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            setPadding(32, 26, 32, 26)
        }
    }

    private fun addEmptyState(title: String, subtitle: String) {
        val card = createCard()
        val box = LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            gravity = Gravity.CENTER_HORIZONTAL
            setPadding(32, 48, 32, 48)
        }
        val tvTitle = TextView(this).apply {
            layoutParams = LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT,
                LinearLayout.LayoutParams.WRAP_CONTENT
            )
            text = title
            textSize = 15f
            gravity = Gravity.CENTER
            setTextColor(ContextCompat.getColor(context, R.color.rexarz_text))
            setTypeface(typeface, android.graphics.Typeface.BOLD)
        }
        val tvSub = TextView(this).apply {
            layoutParams = LinearLayout.LayoutParams(
                LinearLayout.LayoutParams.MATCH_PARENT,
                LinearLayout.LayoutParams.WRAP_CONTENT
            )
            text = subtitle
            textSize = 13f
            gravity = Gravity.CENTER
            setPadding(0, 8, 0, 0)
            setTextColor(ContextCompat.getColor(context, R.color.rexarz_text_muted))
        }
        box.addView(tvTitle)
        box.addView(tvSub)
        card.addView(box)
        listContainer.addView(card)
    }
}
