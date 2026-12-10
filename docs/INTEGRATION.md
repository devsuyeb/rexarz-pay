# Rexarz Pay — API & Integration Guide

Any e-commerce backend (custom PHP, Laravel, WooCommerce, Node.js, Python) can integrate with **Rexarz Pay** in 3 steps.

---

## 1. Merchant Integration API

### Create a Payment Session
**Endpoint:** `POST /api/v1/payments/create.php`  
**Headers:**
- `Content-Type: application/json`
- `X-API-Key: <MERCHANT_API_KEY>` (or `Authorization: Bearer <MERCHANT_API_KEY>`)

**Request Body:**
```json
{
  "merchant_order_id": "ORD-1042",
  "amount": 550.00,
  "auto_deliver": true,
  "customer_name": "Rahim Uddin",
  "customer_email": "rahim@example.com",
  "callback_url": "https://yourstore.com/webhooks/rexarz-pay.php",
  "return_url": "https://yourstore.com/order-success?id=ORD-1042",
  "metadata": {
    "product_id": 42
  }
}
```

**Response (`201 Created`):**
```json
{
  "success": true,
  "message": "Payment session created.",
  "data": {
    "payment_token": "8f2b1c9e...",
    "merchant_order_id": "ORD-1042",
    "amount": 550,
    "currency": "BDT",
    "status": "awaiting_payment",
    "checkout_url": "https://pay.yoursite.com/pay.php?token=8f2b1c9e..."
  }
}
```
Redirect the customer to `checkout_url`. See [examples/create-payment.php](examples/create-payment.php).

---

### Poll Payment Status (Optional Fallback)
**Endpoint:** `GET /api/v1/payments/status.php?token=<payment_token>`

Possible `status` values:
- `awaiting_payment` — Customer hasn't submitted TrxID yet.
- `pending_verification` — Submitted; waiting up to 30 minutes for SMS match.
- `paid` — Verified (`auto_sms` or `admin`); `delivered_at` is set when `auto_deliver` is true.
- `manual_review` — 30-minute window expired; awaiting manual verification.
- `rejected` / `expired` — Payment rejected or closed.

---

## 2. Outbound Webhooks (`callback_url`)

When a payment transitions to `paid` or `rejected`, Rexarz Pay sends a `POST` JSON request to your `callback_url`:

**Headers:**
- `X-Gateway-Event`: `payment.paid` or `payment.rejected`
- `X-Gateway-Timestamp`: Unix timestamp (seconds)
- `X-Gateway-Signature`: `HMAC-SHA256("<timestamp>.<raw_body>", MERCHANT_WEBHOOK_SECRET)`

**Payload:**
```json
{
  "event": "payment.paid",
  "payment_token": "8f2b1c9e...",
  "merchant_order_id": "ORD-1042",
  "amount": 550,
  "currency": "BDT",
  "provider": "bkash",
  "account_type": "send_money",
  "sender_number": "01711111111",
  "trx_id": "BL93K8X21P",
  "status": "paid",
  "auto_deliver": true,
  "paid_at": "2026-12-10 20:15:00",
  "metadata": { "product_id": 42 }
}
```

Always verify `X-Gateway-Timestamp` (within ±300s) and `X-Gateway-Signature` before delivering orders. See [examples/php-webhook-handler.php](examples/php-webhook-handler.php).

---

## 3. Android Device API (HMAC-SHA256)

All Android collector endpoints verify:
- `X-Device-Key`: `<DEVICE_KEY>`
- `X-Timestamp`: Unix timestamp (within ±300s)
- `X-Signature`: `HMAC-SHA256("<timestamp>.<raw_body_or_query>", DEVICE_SECRET)`

| Endpoint | Method | Purpose |
| :--- | :--- | :--- |
| `/api/v1/sms/ingest.php` | `POST` | Ingest parsed SMS (`provider`, `trx_id`, `amount`, `sender_number`, `tx_type`) and match waiting orders |
| `/api/v1/device/overview.php` | `GET` | Fetch recent website payments & SMS verification statuses for the app dashboard |
| `/api/v1/device/verify.php` | `POST` | Manually `approve` or `reject` a payment (`payment_id`, `action`) from the phone |
| `/api/v1/device/ping.php` | `POST` | 3-minute heartbeat updating Admin Dashboard `App Online` status |
