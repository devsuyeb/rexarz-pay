<p align="center">
  <img src="docs/assets/rexarz-pay-logo.jpg" alt="Rexarz Pay" width="480">
</p>

# Rexarz Pay — Self-Hosted BD MFS Payment Gateway

An open-source, self-hosted payment gateway for **bKash, Nagad, Rocket, and Upay** powered by a **Kotlin Android SMS Collector app** and a **PHP 8+ / MySQL backend**.

Designed so any e-commerce website can integrate automated mobile banking verification using **Personal (`Send Money`)** or **Merchant (`Payment`)** numbers—switchable anytime from the Admin Panel.

---

## Features

- **4 MFS Providers**: bKash, Nagad, Rocket (`16216`), and Upay with official icons and customizable step-by-step checkout instructions.
- **Send Money & Payment Modes**: Toggle each provider independently between Personal (`send_money`) and Merchant (`payment`) from **Admin → Methods**.
- **Bidirectional Matching & 30-Min Window**:
  - **SMS arrives first** → Customer submits TrxID → Marked `paid` immediately and triggers `auto_deliver` webhook.
  - **Customer submits first** → Enters `pending_verification` for **30 minutes** with live countdown and auto-polling → Matches automatically as soon as the SMS arrives.
  - **30 minutes expired** → Moves to `manual_review` for admin approval in either the Web Admin Panel or the Android app.
- **Android SMS Collector App (`android/`)**:
  - Filters strictly by official MFS sender IDs (`bKash`, `NAGAD`, `16216`/`Rocket`/`DBBL`, `upay`) and signs every request with `HMAC-SHA256`.
  - Offline SQLite queue (`SmsQueueDb`) with automatic 60-second retry so no payment SMS is lost during network drops.
  - **Home Dashboard**: Live stats (`Collected`, `Unsent`, `Pending`), **SMS Logs** tab (`All`, `Sent`, `Not Sent`, `Verified`, `Unverified`), and **Payments** tab with **Manual Verify / Reject** buttons.
  - **Persistence & Keep-Alive**: Foreground service with live `Sync Now` notification, `onTaskRemoved()` auto-restart watchdog, boot auto-start, and one-tap Battery Optimization / Auto-Launch setup in Settings.
- **Live App Connection Status**: Admin Dashboard displays `App Online`, `App Delayed`, or `App Offline` using a 3-minute signed heartbeat from the Android app.

---

## Quick Start (Backend)

### Requirements
- PHP **8.1+** (`pdo_mysql`, `curl`, `json`, `openssl`)
- MySQL **8.0+** or MariaDB **10.5+**

### 1. Configure Environment
```bash
cd backend
cp .env.example .env
```
Edit `backend/.env` with your database credentials, public `APP_URL`, and initial admin login (`ADMIN_USERNAME`, `ADMIN_PASSWORD`).

### 2. Run Database Migration
```bash
php database/migrate.php
```
This creates all tables (`admin_users`, `payment_methods`, `sms_transactions`, `payments`, `settings`), seeds the 4 MFS providers, and creates your admin account + initial API/device secrets.

### 3. Web Server / Cron Setup
- Point your web server document root to `backend/` (Apache uses `backend/.htaccess` to block `config/`, `database/`, `includes/`, and `.env`).
- Optional 1-minute cron for 30-minute expiry (expiry is also evaluated automatically on status polls and admin loads):
```cron
* * * * * php /path/to/backend/api/v1/cron/expire.php >/dev/null 2>&1
```

---

## Android App Setup (`android/`)

### Build APK
Open `android/` in Android Studio, or build from the CLI:
```bash
cd android
./gradlew assembleDebug   # or: gradle assembleDebug
```
The compiled APK is output to `android/app/build/outputs/apk/debug/app-debug.apk`.

### Pair & Keep Alive
1. Log into `https://your-domain.com/admin/login.php` → **Methods** to configure your bKash/Nagad/Rocket/Upay numbers and modes.
2. Go to **API & App** and tap **Copy Pairing JSON**.
3. Open **Rexarz Pay** on your Android phone → tap the **Settings** icon (top right):
   - Tap **Paste Pairing JSON from Clipboard** and **Save Config**.
   - Tap **Grant SMS Permissions** (SMS + Notifications).
   - Tap **Disable Battery Optimization** and **Open App Info (Auto-Launch)** to enable *Allow background activity* & *Allow auto-launch* (recommended on Realme/ColorOS/Xiaomi/Vivo).
   - Toggle **Enable SMS Listener** on.

---

## E-Commerce Integration

See [docs/INTEGRATION.md](docs/INTEGRATION.md) for the full API reference, HMAC webhook verification guide, and runnable PHP examples in [docs/examples/](docs/examples/).

---

## Repository Structure

```text
├── android/
│   └── app/src/main/java/com/mfs/gateway/
│       ├── MainActivity.kt              # SMS Logs & Website Payments dashboard
│       ├── SettingsActivity.kt          # Pairing, permissions & battery keep-alive
│       ├── data/                        # ConfigStore & SQLite SmsQueueDb
│       ├── network/                     # HMAC-signed GatewayApiClient
│       ├── parser/                      # Official MFS SMS parser
│       ├── receiver/                    # SmsReceiver, BootReceiver, RestartReceiver
│       └── service/                     # Foreground SmsListenerService & SmsSyncDispatcher
├── backend/
│   ├── admin/                           # Admin Dashboard, Methods, SMS Logs, API & App settings
│   ├── api/v1/
│   │   ├── payments/                    # create.php, submit.php, status.php
│   │   ├── sms/                         # ingest.php
│   │   ├── device/                      # overview.php, verify.php, ping.php
│   │   └── cron/                        # expire.php
│   ├── assets/                          # Modular CleanUIPro CSS/JS & provider PNG icons
│   ├── config/                          # app.php (.env loader) & database.php (PDO)
│   ├── database/                        # schema.sql & migrate.php
│   ├── includes/                        # Helpers (auth, csrf, sanitize, webhook) & models
│   ├── index.php                        # Landing page
│   └── pay.php                          # Hosted mobile-responsive checkout page
└── docs/
    ├── INTEGRATION.md                   # Complete API & webhook integration guide
    └── examples/                        # create-payment.php & php-webhook-handler.php
```

---

## Security Notes
- Never commit `backend/.env` or `android/local.properties` (excluded by `.gitignore`).
- Rotate `MERCHANT_API_KEY`, `MERCHANT_WEBHOOK_SECRET`, `DEVICE_KEY`, and `DEVICE_SECRET` anytime from **Admin → API & App**.
- Matched `(provider, trx_id)` pairs are enforced unique in MySQL to block Transaction ID replay attacks.
