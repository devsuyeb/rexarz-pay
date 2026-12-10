# E-Commerce Integration Guide

Any e-commerce backend (custom PHP, Laravel, WooCommerce, Node.js, Python) can integrate with this gateway in 3 steps.

---

## 1. Create a Payment Session

**Endpoint:** `POST /api/v1/payments/create.php`  
**Headers:**
- `Content-Type: application/json`
- `X-API-Key: <MERCHANT_API_KEY>` (found in Admin → API & App)

**Request Body:**
```json
{
  "merchant_order_id": "ORD-1042",
  "amount": 550.00,
  "auto_deliver": true,
  "customer_name": "Rahim Uddin",
  "customer_email": "rahim@example.com",
  "callback_url": "https://yourstore.com/webhooks/mfs-gateway.php",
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
Redirect the customer to `checkout_url`.

---

## 2. Verify Webhook Callbacks (`callback_url`)

When a payment is confirmed (`auto_sms` or `admin`) or rejected, the gateway sends a `POST` request to your `callback_url` with:
- `X-Gateway-Event`: `payment.paid` or `payment.rejected`
- `X-Gateway-Timestamp`: Unix timestamp
- `X-Gateway-Signature`: `HMAC-SHA256(timestamp + "." + raw_body, MERCHANT_WEBHOOK_SECRET)`

Always verify the signature before delivering digital products or marking an order paid. See [examples/php-webhook-handler.php](examples/php-webhook-handler.php).

---

## 3. Poll Payment Status (Optional Fallback)

**Endpoint:** `GET /api/v1/payments/status.php?token=<payment_token>`

Possible `status` values:
- `awaiting_payment` — Customer hasn't submitted TrxID yet.
- `pending_verification` — Submitted; waiting up to 30 minutes for SMS match.
- `paid` — Verified (`auto_sms` or `admin`); `delivered_at` is set if `auto_deliver` was true.
- `manual_review` — 30-minute window expired; awaiting admin review.
- `rejected` / `expired` — Payment rejected or closed.
