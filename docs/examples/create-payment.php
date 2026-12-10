<?php
/**
 * Example: Create a payment session from your PHP e-commerce checkout.
 */
$gatewayUrl = 'https://pay.yoursite.com';
$apiKey = 'mk_live_your_merchant_api_key';

$payload = json_encode([
    'merchant_order_id' => 'ORD-' . random_int(10000, 99999),
    'amount' => 450.00,
    'auto_deliver' => true,
    'customer_name' => 'Customer Name',
    'callback_url' => 'https://yourstore.com/mfs-webhook.php',
    'return_url' => 'https://yourstore.com/thank-you.php',
]);

$ch = curl_init($gatewayUrl . '/api/v1/payments/create.php');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'X-API-Key: ' . $apiKey,
    ],
]);

$response = curl_exec($ch);
curl_close($ch);

$result = json_decode($response, true);
if (!empty($result['success']) && !empty($result['data']['checkout_url'])) {
    header('Location: ' . $result['data']['checkout_url']);
    exit;
}

http_response_code(500);
echo 'Could not initialize payment: ' . ($result['message'] ?? 'Unknown error');
