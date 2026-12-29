<?php

namespace NagorikPay;

use InvalidArgumentException;
use RuntimeException;

/**
 * Client for the NagorikPay payment gateway
 * (bKash, Nagad, Rocket, Upay and bank payments).
 *
 * Keep your brand API key on the server only — never expose it in
 * frontend code or mobile apps.
 */
class NagorikPayClient
{
    public const CREATE_URL = 'https://secure-pay.nagorikpay.com/api/payment/create';
    public const VERIFY_URL = 'https://api.nagorikpay.com/api/transaction/verify';

    /** @var string */
    private $apiKey;

    /** @var string|null */
    private $webhookSecret;

    /** @var int */
    private $timeout;

    public function __construct(string $apiKey, ?string $webhookSecret = null, int $timeout = 30)
    {
        if ($apiKey === '') {
            throw new InvalidArgumentException('NagorikPay: API key must not be empty.');
        }

        $this->apiKey = $apiKey;
        $this->webhookSecret = $webhookSecret;
        $this->timeout = $timeout;
    }

    /**
     * Create a payment and return the checkout URL to redirect the
     * customer to.
     *
     * @param array{
     *     cus_name: string,
     *     cus_email: string,
     *     amount: float|int|string,
     *     success_url: string,
     *     cancel_url: string,
     *     webhook_url?: string,
     *     metadata?: array<string, mixed>
     * } $data
     *
     * @return array{status: mixed, message: string|null, payment_url: string}
     */
    public function createPayment(array $data): array
    {
        foreach (['cus_name', 'cus_email', 'amount', 'success_url', 'cancel_url'] as $field) {
            if (! isset($data[$field]) || $data[$field] === '') {
                throw new InvalidArgumentException("NagorikPay: missing required field [{$field}].");
            }
        }

        $body = $this->request(self::CREATE_URL, $data);

        if (empty($body['payment_url'])) {
            throw new RuntimeException(
                'NagorikPay: payment creation failed — '.($body['message'] ?? 'unknown error')
            );
        }

        return $body;
    }

    /**
     * Verify a transaction server-to-server.
     *
     * Always check data.status === 'completed', the metadata order
     * reference and the paid amount before marking an order as paid.
     *
     * @return array{status: string, data: array<string, mixed>}
     */
    public function verifyTransaction(string $transactionId): array
    {
        $body = $this->request(self::VERIFY_URL, ['transaction_id' => $transactionId]);

        if (($body['status'] ?? null) !== 'success') {
            throw new RuntimeException(
                'NagorikPay: transaction verification failed — '.($body['message'] ?? 'unknown error')
            );
        }

        return $body;
    }

    /**
     * Verify a webhook request signature.
     *
     * @param string      $rawBody   Raw request body (file_get_contents('php://input')).
     * @param string|null $timestamp X-NagorikPay-Timestamp header.
     * @param string|null $signature X-NagorikPay-Signature header.
     * @param string      $secret    Webhook secret if generated, otherwise the brand API key.
     */
    public static function verifyWebhookSignature(
        string $rawBody,
        ?string $timestamp,
        ?string $signature,
        string $secret
    ): bool {
        if (! $timestamp || ! $signature || $secret === '') {
            return false;
        }

        // Reject stale requests (older than 5 minutes) to prevent replay.
        if (abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);

        return hash_equals($expected, $signature);
    }

    /**
     * Instance shortcut using the configured webhook secret / API key.
     */
    public function verifyWebhook(string $rawBody, ?string $timestamp, ?string $signature): bool
    {
        return self::verifyWebhookSignature(
            $rawBody,
            $timestamp,
            $signature,
            $this->webhookSecret ?: $this->apiKey
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function request(string $url, array $payload): array
    {
        $curl = curl_init($url);

        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'API-KEY: '.$this->apiKey,
            ],
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $response = curl_exec($curl);
        $error = curl_error($curl);
        $statusCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if ($response === false) {
            throw new RuntimeException('NagorikPay: request failed — '.$error);
        }

        $body = json_decode($response, true);

        if (! is_array($body)) {
            throw new RuntimeException(
                "NagorikPay: invalid response (HTTP {$statusCode})."
            );
        }

        return $body;
    }
}
