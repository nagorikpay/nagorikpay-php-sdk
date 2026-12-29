<p align="center"><img src="https://raw.githubusercontent.com/nagorikpay/nagorikpay/main/assets/logo.png" alt="NagorikPay" width="340" /></p>

# NagorikPay PHP SDK

Accept payments in any PHP application through [NagorikPay](https://nagorikpay.com) (bKash, Nagad, Rocket, Upay and bank). No framework required.

> Keep your brand API key on the server only. Never expose it in frontend code or mobile apps.

## Installation

```bash
composer require nagorikpay/php-sdk
```

Without Composer, include the single class file directly:

```php
require __DIR__.'/src/NagorikPayClient.php';
```

## Create a payment

```php
<?php

require __DIR__.'/vendor/autoload.php';

use NagorikPay\NagorikPayClient;

$client = new NagorikPayClient(
    getenv('NAGORIKPAY_API_KEY'),
    getenv('NAGORIKPAY_WEBHOOK_SECRET') ?: null // optional
);

$payment = $client->createPayment([
    'cus_name'    => 'Customer Name',
    'cus_email'   => 'customer@example.com',
    'amount'      => 500, // BDT
    'success_url' => 'https://your-site.com/payment/success',
    'cancel_url'  => 'https://your-site.com/payment/cancel',
    'webhook_url' => 'https://your-site.com/nagorikpay/webhook.php',
    'metadata'    => [
        'order_id'   => 123,
        'amount_bdt' => 500.00,
    ],
]);

header('Location: '.$payment['payment_url']);
exit;
```

See [`examples/create-payment.php`](examples/create-payment.php) for a runnable example.

## Webhook

NagorikPay sends a signed `POST` (form-urlencoded) to your `webhook_url`. Verify the signature, then verify the transaction server-to-server before marking an order as paid:

```php
$rawBody   = file_get_contents('php://input');
$timestamp = $_SERVER['HTTP_X_NAGORIKPAY_TIMESTAMP'] ?? null;
$signature = $_SERVER['HTTP_X_NAGORIKPAY_SIGNATURE'] ?? null;

if (! $client->verifyWebhook($rawBody, $timestamp, $signature)) {
    http_response_code(401);
    exit;
}

if (($_POST['status'] ?? '') === 'completed') {
    $result   = $client->verifyTransaction($_POST['transactionId']);
    $data     = $result['data'];
    $metadata = is_array($data['metadata'] ?? null)
        ? $data['metadata']
        : json_decode($data['metadata'] ?? '{}', true);

    if ($data['status'] === 'completed'
        && (float) $data['amount'] + 0.01 >= (float) ($metadata['amount_bdt'] ?? 0)
    ) {
        // Mark order $metadata['order_id'] as paid (idempotently).
    }
}
```

Full handler: [`examples/webhook.php`](examples/webhook.php).

A static helper is also available if you only need signature checking:

```php
$valid = NagorikPayClient::verifyWebhookSignature($rawBody, $timestamp, $signature, $secret);
```

## Verify a transaction manually

```php
$result = $client->verifyTransaction($transactionId);
// $result['data']['status']  => pending | completed | cancelled
// $result['data']['amount']  => paid amount in BDT
```

## Postman collection

Import [`postman/NagorikPay.postman_collection.json`](postman/NagorikPay.postman_collection.json) into Postman to test the API. Set the `api_key` collection variable to your brand API key. The collection includes Create Payment, Transaction Verify, and the legacy Payment Verify request.

## Security notes

- Verify every payment server-to-server with `verifyTransaction()` — never trust the browser redirect or webhook payload alone.
- Check that the metadata order reference and the paid amount match your order before marking it paid.
- Webhook signatures are HMAC-SHA256 over `timestamp + "." + raw_body`, compared in constant time, and requests older than 300 seconds are rejected.
- Requests use cURL with SSL verification on and a 30-second timeout.

## Requirements

- PHP 7.4 or later
- cURL and JSON extensions

## Support

- Website: https://nagorikpay.com
- Email: support@nagorikpay.com
- Developer docs: https://nagorikpay.com/developers
