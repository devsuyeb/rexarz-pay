<p align="center">
  <img src="docs/assets/rexarz-pay-logo.jpg" alt="Rexarz Pay" width="480">
</p>

# Rexarz Pay (bKash · Nagad · Rocket · Upay)

A self-hosted, open-source payment gateway for **bKash, Nagad, Rocket, and Upay** powered by an **Android SMS Collector app** and a **PHP + MySQL backend**.

Designed so any e-commerce website can integrate automated MFS payment verification using Personal (**Send Money**) or Merchant (**Payment**) numbers—switchable anytime from the Admin Panel.

---

## How It Works

1. **Merchant Phone (Android App)**: Listens for incoming official SMS from `bKash`, `NAGAD`, `16216` (Rocket), and `upay`, extracts `provider`, `trx_id`, `amount`, and `sender_number`, and sends an HMAC-SHA256 signed payload to `/api/v1/sms/ingest.php`.
2. **Checkout Page (`pay.php`)**: Shows the configured number, mode (**Send Money** or **Payment**), and instructions. Customer sends money and submits their **Sender Number** and **Transaction ID**.
3. **Instant / 30-Minute Bidirectional Matching**:
   - **SMS arrived first**: Order is marked `paid` immediately upon customer submission and auto-delivery triggers.
   - **Customer submitted first**: Order enters `pending_verification` for **30 minutes**. As soon as the SMS arrives, it matches automatically and fires the `payment.paid` webhook.
   - **30 minutes expired**: Order moves to `manual_review` for admin approval in the dashboard.

---

## Quick Start (Backend)

### 1. Configure Environment
```bash
cd backend
cp .env.example .env
```
Edit `.env` with your MySQL credentials, `APP_URL`, and admin login.

### 2. Run Database Migration
```bash
php database/migrate.php
```
This creates all tables (`admin_users`, `payment_methods`, `sms_transactions`, `payments`, `settings`), seeds the 4 providers, and creates your admin user.

### 3. Optional Cron Job (30-Minute Expiry)
Expiry is checked automatically on status polls and admin loads, or you can run a 1-minute cron:
```cron
* * * * * php /path/to/backend/api/v1/cron/expire.php >/dev/null 2>&1
```

### 4. Configure Providers & Pair Android App
1. Open `https://your-domain.com/admin/login.php`.
2. Go to **Methods** to set each provider's phone number and toggle **Send Money** vs **Payment**.
3. Go to **API & App** and copy the **Pairing JSON**.
4. Install the Android app (`android/`), tap **Paste Pairing JSON**, grant SMS permissions, and enable the listener.

---

## E-Commerce Integration

See [docs/INTEGRATION.md](docs/INTEGRATION.md) and runnable PHP examples in [docs/examples/](docs/examples/).

---

## Repository Structure

```text
├── backend/       # PHP 8+ / MySQL gateway, checkout UI, REST APIs, Admin Panel
├── android/       # Kotlin Android SMS listener app with offline SQLite retry queue
└── docs/          # Integration guide & webhook verification examples
```
