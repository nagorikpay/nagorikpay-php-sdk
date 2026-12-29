<?php

/**
 * Create a NagorikPay payment and redirect the customer to checkout.
 *
 * Run: php -S localhost:8000 examples/create-payment.php
 * Then open http://localhost:8000 in your browser.
 */

require __DIR__.'/../vendor/autoload.php';

use NagorikPay\NagorikPayClient;

// Load these from your environment / config — never hardcode real keys.
$apiKey = getenv('NAGORIKPAY_API_KEY') ?: 'your-brand-api-key';

$client = new NagorikPayClient($apiKey);

// In a real app, load your order from the database here.
$orderId = 123;
$amountBdt = 500.00;

try {
    $payment = $client->createPayment([
        'cus_name' => 'Customer Name',
        'cus_email' => 'customer@example.com',
        'amount' => $amountBdt,
        'success_url' => 'https://your-site.com/payment/success',
        'cancel_url' => 'https://your-site.com/payment/cancel',
        'webhook_url' => 'https://your-site.com/nagorikpay/webhook.php',
        'metadata' => [
            'order_id' => $orderId,
            'amount_bdt' => round($amountBdt, 2),
        ],
    ]);

    // Redirect the customer to the NagorikPay checkout page
    // (bKash, Nagad, Rocket, Upay and bank).
    header('Location: '.$payment['payment_url']);
    exit;
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Could not create payment: '.htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
}
