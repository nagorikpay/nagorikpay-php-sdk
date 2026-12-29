<?php

/**
 * NagorikPay webhook handler example.
 *
 * Point your webhook_url to this file. NagorikPay sends a signed,
 * form-urlencoded POST with paymentMethod, transactionId,
 * method_transaction_id, paymentAmount, paymentFee, status
 * (completed|pending|failed) and status_code (2|1|3).
 */

require __DIR__.'/../vendor/autoload.php';

use NagorikPay\NagorikPayClient;

// Load these from your environment / config — never hardcode real keys.
$apiKey = getenv('NAGORIKPAY_API_KEY') ?: 'your-brand-api-key';
$webhookSecret = getenv('NAGORIKPAY_WEBHOOK_SECRET') ?: null;

$client = new NagorikPayClient($apiKey, $webhookSecret);

$rawBody = file_get_contents('php://input');
$timestamp = $_SERVER['HTTP_X_NAGORIKPAY_TIMESTAMP'] ?? null;
$signature = $_SERVER['HTTP_X_NAGORIKPAY_SIGNATURE'] ?? null;

if (! $client->verifyWebhook($rawBody, $timestamp, $signature)) {
    http_response_code(401);
    echo json_encode(['message' => 'Invalid signature']);
    exit;
}

$status = $_POST['status'] ?? '';
$transactionId = $_POST['transactionId'] ?? '';

if ($status !== 'completed' || $transactionId === '') {
    // Pending / failed / incomplete — acknowledge and stop.
    http_response_code(200);
    echo json_encode(['message' => 'Ignored']);
    exit;
}

try {
    // Always verify server-to-server before marking an order as paid.
    $result = $client->verifyTransaction($transactionId);
    $data = $result['data'];

    $metadata = $data['metadata'] ?? [];
    if (is_string($metadata)) {
        $metadata = json_decode($metadata, true) ?: [];
    }

    $orderId = $metadata['order_id'] ?? null;
    $expectedBdt = (float) ($metadata['amount_bdt'] ?? 0);
    $paidBdt = (float) ($data['amount'] ?? 0);

    if (($data['status'] ?? '') === 'completed'
        && $orderId !== null
        && $expectedBdt > 0
        && $paidBdt + 0.01 >= $expectedBdt
    ) {
        // TODO: mark order $orderId as paid in your database,
        // storing $data['transaction_id'] for reference.
        // Make this idempotent — webhooks may be delivered more than once.
    }

    http_response_code(200);
    echo json_encode(['message' => 'OK']);
} catch (Throwable $e) {
    // Return 500 so NagorikPay can retry delivery.
    http_response_code(500);
    echo json_encode(['message' => 'Verification failed']);
}
