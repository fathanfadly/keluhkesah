<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class PaymentService
{
    public const DOKU_PRODUCTION_BASE_URL = 'https://api.doku.com';

    public const DOKU_SANDBOX_BASE_URL = 'https://api-sandbox.doku.com';

    public const DOKU_CHECKOUT_PATH = '/checkout/v1/payment';

    public function __construct(
        protected SiteConfigService $siteConfig,
    ) {}

    /**
     * Return all active configured self-service plans from DB (with config fallback).
     *
     * @return array<string, array<string, mixed>>
     */
    public function plans(): array
    {
        return $this->siteConfig->activePlans();
    }

    public function dokuBaseUrl(): string
    {
        return $this->siteConfig->isDokuProduction()
            ? self::DOKU_PRODUCTION_BASE_URL
            : self::DOKU_SANDBOX_BASE_URL;
    }

    /**
     * Create or update a pending self-service Order for a Business.
     *
     * @param  array<string, string|null>  $shipping
     */
    public function createSelfServiceOrder(
        User $user,
        Business $business,
        string $planCode,
        array $shipping = [],
    ): Order {
        $plans = $this->plans();
        $plan = $plans[$planCode] ?? null;

        if (! $plan) {
            throw new RuntimeException('Paket layanan tidak ditemukan.');
        }

        $amount = (int) $plan['price'];
        $quotaGranted = (int) ($plan['quota'] ?? 1);
        $fulfillmentType = (string) ($plan['fulfillment_type'] ?? Order::FULFILLMENT_TYPE_DIGITAL);
        $isPhysical = $fulfillmentType === Order::FULFILLMENT_TYPE_PHYSICAL_NFC;
        $driver = $this->siteConfig->paymentDriver();

        $existingPending = Order::query()
            ->where('business_id', $business->id)
            ->where('user_id', $user->id)
            ->whereIn('status', [Order::STATUS_PENDING, Order::STATUS_WAITING_VERIFICATION])
            ->latest()
            ->first();

        // Reuse pending order only if plan, amount, and driver match and it hasn't been sent with a different DOKU session
        $canReuse = $existingPending
            && $existingPending->plan_code === $planCode
            && (int) $existingPending->amount === $amount
            && ! ($driver === 'doku' && filled($existingPending->payment_url));

        if ($canReuse) {
            $order = $existingPending;
            $order->forceFill([
                'quota_granted' => $quotaGranted,
                'fulfillment_type' => $fulfillmentType,
                'fulfillment_status' => $isPhysical ? Order::FULFILLMENT_PENDING_PRODUCTION : Order::FULFILLMENT_COMPLETED,
                'shipping_name' => $isPhysical ? ($shipping['shipping_name'] ?? $order->shipping_name) : null,
                'shipping_phone' => $isPhysical ? ($shipping['shipping_phone'] ?? $order->shipping_phone) : null,
                'shipping_address' => $isPhysical ? ($shipping['shipping_address'] ?? $order->shipping_address) : null,
                'shipping_city' => $isPhysical ? ($shipping['shipping_city'] ?? $order->shipping_city) : null,
                'shipping_postal_code' => $isPhysical ? ($shipping['shipping_postal_code'] ?? $order->shipping_postal_code) : null,
                'shipping_notes' => $isPhysical ? ($shipping['shipping_notes'] ?? $order->shipping_notes) : null,
            ])->save();
        } else {
            // If there was a previous unpaid order for a different plan or stale gateway link, mark it expired cleanly
            if ($existingPending && $existingPending->status === Order::STATUS_PENDING) {
                $existingPending->forceFill(['status' => Order::STATUS_EXPIRED])->save();
            }

            $order = Order::create([
                'order_number' => Order::generateOrderNumber(),
                'user_id' => $user->id,
                'business_id' => $business->id,
                'created_by_user_id' => $user->id,
                'channel' => Order::CHANNEL_WEB_SELF_SERVICE,
                'plan_code' => $planCode,
                'amount' => $amount,
                'quantity' => 1,
                'quota_granted' => $quotaGranted,
                'fulfillment_type' => $fulfillmentType,
                'fulfillment_status' => $isPhysical ? Order::FULFILLMENT_PENDING_PRODUCTION : Order::FULFILLMENT_COMPLETED,
                'shipping_name' => $isPhysical ? ($shipping['shipping_name'] ?? null) : null,
                'shipping_phone' => $isPhysical ? ($shipping['shipping_phone'] ?? null) : null,
                'shipping_address' => $isPhysical ? ($shipping['shipping_address'] ?? null) : null,
                'shipping_city' => $isPhysical ? ($shipping['shipping_city'] ?? null) : null,
                'shipping_postal_code' => $isPhysical ? ($shipping['shipping_postal_code'] ?? null) : null,
                'shipping_notes' => $isPhysical ? ($shipping['shipping_notes'] ?? null) : null,
                'status' => Order::STATUS_PENDING,
                'payment_method' => $driver === 'doku' ? 'doku' : 'manual_transfer',
            ]);
        }

        if ($driver === 'doku') {
            if (! $this->siteConfig->isDokuConfigured()) {
                throw new RuntimeException('Pembayaran DOKU belum aktif di server (DOKU_CLIENT_ID dan DOKU_SECRET_KEY belum diatur). Hubungi admin atau gunakan mode Manual.');
            }

            $checkout = $this->createDokuCheckoutPayment($order, $user, $plan);
            $order->forceFill([
                'payment_method' => 'doku',
                'external_ref' => $checkout['token_id'] ?? $order->external_ref,
                'payment_url' => $checkout['payment_url'] ?? $order->payment_url,
            ])->save();
        }

        return $order;
    }

    /**
     * Call DOKU Checkout v1 API (`POST /checkout/v1/payment`) to create a hosted payment URL.
     *
     * @param  array<string, mixed>  $plan
     * @return array{token_id: string|null, payment_url: string}
     */
    protected function createDokuCheckoutPayment(Order $order, User $user, array $plan): array
    {
        $clientId = trim((string) config('sales.payment.doku.client_id'));
        $secretKey = trim((string) config('sales.payment.doku.secret_key'));

        if ($clientId === '' || $secretKey === '') {
            throw new RuntimeException('Konfigurasi DOKU_CLIENT_ID atau DOKU_SECRET_KEY belum lengkap.');
        }

        $dueMinutes = max(15, (int) config('sales.payment.doku.payment_due_minutes', 60));
        $paymentBlock = [
            'payment_due_date' => $dueMinutes,
        ];

        $methodTypes = $this->siteConfig->dokuPaymentMethodTypes();
        if (! empty($methodTypes)) {
            $paymentBlock['payment_method_types'] = $methodTypes;
        }

        $rawPhone = (string) ($order->shipping_phone ?: ($user->phone ?: ''));
        $cleanPhone = preg_replace('/\D+/', '', $rawPhone) ?: '';
        if (str_starts_with($cleanPhone, '0')) {
            $cleanPhone = '62'.substr($cleanPhone, 1);
        }

        $cleanPlanName = trim((string) preg_replace('/[^A-Za-z0-9\s\-\+\/]/', '', (string) $plan['name']));
        if ($cleanPlanName === '') {
            $cleanPlanName = 'Paket Layanan';
        }

        $customerBlock = array_filter([
            'id' => 'CUST-'.$user->id,
            'name' => mb_substr((string) ($order->shipping_name ?: $user->name), 0, 100),
            'email' => $user->email,
            'phone' => $cleanPhone !== '' ? $cleanPhone : null,
            'address' => $order->isPhysicalNfc() && filled($order->shipping_address)
                ? mb_substr(trim($order->shipping_address.($order->shipping_city ? ', '.$order->shipping_city : '')), 0, 200)
                : null,
            'country' => 'ID',
        ], fn ($value) => $value !== null && $value !== '');

        $payload = [
            'order' => [
                'amount' => (int) $order->amount,
                'invoice_number' => $order->order_number,
                'currency' => 'IDR',
                'callback_url' => route('businesses.qr', [
                    'business' => $order->business_id,
                    'payment' => 'return',
                    'order' => $order->order_number,
                ]),
                'callback_url_cancel' => route('businesses.qr', [
                    'business' => $order->business_id,
                    'payment' => 'failed',
                    'order' => $order->order_number,
                ]),
                'line_items' => [
                    [
                        'name' => mb_substr($cleanPlanName, 0, 50),
                        'price' => (int) $order->amount,
                        'quantity' => 1,
                    ],
                ],
            ],
            'payment' => $paymentBlock,
            'customer' => $customerBlock,
        ];

        $response = $this->sendDokuCheckoutRequest($payload, $clientId, $secretKey);

        // If DOKU rejects a channel-filtered request (e.g. "PAYMENT CHANNEL IS INACTIVE" or
        // "PLEASE USE ANOTHER PAYMENT METHOD" while QRIS/e-Wallet is still updating),
        // retry once without payment_method_types so DOKU shows all active merchant channels.
        if (! $response->successful() && isset($payload['payment']['payment_method_types'])) {
            unset($payload['payment']['payment_method_types']);
            $response = $this->sendDokuCheckoutRequest($payload, $clientId, $secretKey);
        }

        // If DOKU still rejects with a 4xx payload/method error, retry once with DOKU's minimal
        // official checkout schema (no line_items / callback_url_cancel, 60-min default expiry).
        if (! $response->successful() && $response->status() >= 400 && $response->status() < 500) {
            $errUpper = strtoupper($this->extractDokuErrorMessage($response));
            if (str_contains($errUpper, 'ANOTHER PAYMENT METHOD') || str_contains($errUpper, 'INVALID')) {
                $minimalPayload = [
                    'order' => [
                        'amount' => (int) $order->amount,
                        'invoice_number' => $order->order_number,
                        'currency' => 'IDR',
                        'callback_url' => $payload['order']['callback_url'],
                    ],
                    'payment' => [
                        'payment_due_date' => 60,
                    ],
                    'customer' => array_filter([
                        'name' => $customerBlock['name'] ?? $user->name,
                        'email' => $user->email,
                        'phone' => $customerBlock['phone'] ?? null,
                    ], fn ($value) => $value !== null && $value !== ''),
                ];

                $response = $this->sendDokuCheckoutRequest($minimalPayload, $clientId, $secretKey);
            }
        }

        if (! $response->successful()) {
            $err = $this->extractDokuErrorMessage($response);
            $errCode = (string) (data_get($response->json(), 'error.code') ?: '');

            Log::warning('DOKU Checkout API request failed', [
                'order_number' => $order->order_number,
                'base_url' => $this->dokuBaseUrl(),
                'http_status' => $response->status(),
                'doku_error_code' => $errCode,
                'doku_error_message' => $err,
                'response_body' => mb_substr($response->body(), 0, 500),
            ]);

            if (str_contains(strtoupper($err), 'PAYMENT CHANNEL IS INACTIVE')) {
                throw new RuntimeException(
                    'Belum ada metode pembayaran yang aktif di akun DOKU Anda (PAYMENT CHANNEL IS INACTIVE). Cek DOKU Dashboard → Settings → Service.'
                );
            }

            $codeSuffix = $errCode !== '' ? " [{$errCode}]" : '';

            throw new RuntimeException("Gagal membuat sesi pembayaran DOKU{$codeSuffix}: {$err}");
        }

        $data = $response->json() ?? [];
        $paymentUrl = (string) data_get($data, 'response.payment.url', '');

        if ($paymentUrl === '') {
            throw new RuntimeException('DOKU tidak mengembalikan URL halaman pembayaran.');
        }

        return [
            'token_id' => data_get($data, 'response.payment.token_id')
                ?: data_get($data, 'response.order.session_id'),
            'payment_url' => $paymentUrl,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function sendDokuCheckoutRequest(array $payload, string $clientId, string $secretKey): Response
    {
        $rawBody = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (! is_string($rawBody)) {
            throw new RuntimeException('Gagal menyusun payload pembayaran DOKU.');
        }

        $requestId = (string) Str::uuid();
        $timestamp = gmdate('Y-m-d\TH:i:s\Z');
        $signature = $this->generateDokuSignature(
            clientId: $clientId,
            requestId: $requestId,
            timestamp: $timestamp,
            requestTarget: self::DOKU_CHECKOUT_PATH,
            secretKey: $secretKey,
            rawBody: $rawBody,
        );

        /** @var Response $response */
        $response = Http::timeout(20)
            ->acceptJson()
            ->withHeaders([
                'Client-Id' => $clientId,
                'Request-Id' => $requestId,
                'Request-Timestamp' => $timestamp,
                'Signature' => $signature,
            ])
            ->withBody($rawBody, 'application/json')
            ->post($this->dokuBaseUrl().self::DOKU_CHECKOUT_PATH);

        return $response;
    }

    protected function extractDokuErrorMessage(Response $response): string
    {
        return (string) (
            data_get($response->json(), 'error.message')
            ?: implode(', ', (array) data_get($response->json(), 'message', []))
            ?: "HTTP {$response->status()}"
        );
    }

    /**
     * Actively query DOKU Order Status API (`GET /orders/v1/status/{invoice_number}`).
     */
    public function syncDokuTransactionStatus(Order $order): bool
    {
        if ($order->status === Order::STATUS_PAID) {
            return true;
        }

        $clientId = trim((string) config('sales.payment.doku.client_id'));
        $secretKey = trim((string) config('sales.payment.doku.secret_key'));
        if ($clientId === '' || $secretKey === '') {
            return false;
        }

        $targetPath = '/orders/v1/status/'.rawurlencode($order->order_number);
        $requestId = (string) Str::uuid();
        $timestamp = gmdate('Y-m-d\TH:i:s\Z');
        $signature = $this->generateDokuSignature(
            clientId: $clientId,
            requestId: $requestId,
            timestamp: $timestamp,
            requestTarget: $targetPath,
            secretKey: $secretKey,
            rawBody: null,
        );

        try {
            /** @var Response $response */
            $response = Http::timeout(12)
                ->acceptJson()
                ->withHeaders([
                    'Client-Id' => $clientId,
                    'Request-Id' => $requestId,
                    'Request-Timestamp' => $timestamp,
                    'Signature' => $signature,
                ])
                ->get($this->dokuBaseUrl().$targetPath);
        } catch (\Throwable) {
            return false;
        }

        if (! $response->successful()) {
            return false;
        }

        $payload = $response->json() ?? [];
        $txStatus = strtoupper((string) data_get($payload, 'transaction.status', ''));
        $orderStatus = strtoupper((string) data_get($payload, 'order.status', ''));
        $paidAmount = (int) round((float) data_get($payload, 'order.amount', 0));
        $channelId = strtolower((string) (data_get($payload, 'channel.id') ?: data_get($payload, 'service.id') ?: 'checkout'));
        $externalRef = (string) (data_get($payload, 'transaction.original_request_id') ?: $order->external_ref);

        if ($txStatus === 'SUCCESS' && $paidAmount === (int) $order->amount) {
            $order->markAsPaid(
                paymentMethod: 'doku_'.$channelId,
                externalRef: $externalRef !== '' ? $externalRef : null,
            );

            return true;
        }

        if (($txStatus === 'EXPIRED' || $orderStatus === 'ORDER_EXPIRED') && $order->status !== Order::STATUS_PAID) {
            $order->forceFill(['status' => Order::STATUS_EXPIRED])->save();
        } elseif ($txStatus === 'FAILED' && $order->status !== Order::STATUS_PAID) {
            $order->forceFill(['status' => Order::STATUS_FAILED])->save();
        }

        return false;
    }

    /**
     * Generate DOKU Non-SNAP HMAC-SHA256 signature (`HMACSHA256=...`).
     * Includes `Digest:` component for POST requests with a body; omits it for GET requests.
     */
    public function generateDokuSignature(
        string $clientId,
        string $requestId,
        string $timestamp,
        string $requestTarget,
        string $secretKey,
        ?string $rawBody = null,
    ): string {
        $components = [
            "Client-Id:{$clientId}",
            "Request-Id:{$requestId}",
            "Request-Timestamp:{$timestamp}",
            "Request-Target:{$requestTarget}",
        ];

        if ($rawBody !== null) {
            $digest = base64_encode(hash('sha256', $rawBody, true));
            $components[] = "Digest:{$digest}";
        }

        $stringToSign = implode("\n", $components);
        $hmac = base64_encode(hash_hmac('sha256', $stringToSign, $secretKey, true));

        return 'HMACSHA256='.$hmac;
    }

    /**
     * Verify incoming DOKU HTTP Notification webhook signature.
     *
     * @param  array{client_id: string, request_id: string, request_timestamp: string, signature: string}  $headers
     */
    public function verifyDokuWebhookSignature(string $rawBody, array $headers, string $requestTarget): bool
    {
        $expectedClientId = trim((string) config('sales.payment.doku.client_id'));
        $secretKey = trim((string) config('sales.payment.doku.secret_key'));

        if ($expectedClientId === '' || $secretKey === '') {
            return false;
        }

        $clientId = trim((string) ($headers['client_id'] ?? ''));
        $requestId = trim((string) ($headers['request_id'] ?? ''));
        $timestamp = trim((string) ($headers['request_timestamp'] ?? ''));
        $signature = trim((string) ($headers['signature'] ?? ''));

        if ($clientId === '' || $requestId === '' || $timestamp === '' || $signature === '') {
            return false;
        }

        if (! hash_equals($expectedClientId, $clientId)) {
            return false;
        }

        $expectedSignature = $this->generateDokuSignature(
            clientId: $clientId,
            requestId: $requestId,
            timestamp: $timestamp,
            requestTarget: $requestTarget,
            secretKey: $secretKey,
            rawBody: $rawBody,
        );

        return hash_equals($expectedSignature, $signature);
    }

    /**
     * Verify generic HMAC-SHA256 webhook signature (`X-Webhook-Signature`).
     */
    public function verifyGenericWebhookSignature(string $rawBody, ?string $signatureHeader): bool
    {
        $secret = (string) config('sales.payment.webhook_secret');
        if ($secret === '' || ! $signatureHeader) {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($expected, trim($signatureHeader));
    }
}
