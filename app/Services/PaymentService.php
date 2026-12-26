<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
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

        // Only retry an explicit channel rejection, not a timeout, authentication error or server error.
        $response = $this->sendDokuCheckoutRequest($payload, $clientId, $secretKey);

        if ($this->isDokuChannelRejected($response) && isset($payload['payment']['payment_method_types'])) {
            unset($payload['payment']['payment_method_types']);
            $response = $this->sendDokuCheckoutRequest($payload, $clientId, $secretKey);
        }

        if ($this->isDokuChannelRejected($response)) {
            // DOKU's basic checkout request supports QRIS and does not require customer or line-item data.
            // Explicitly selecting QRIS can avoid channels that require additional customer information.
            $basicPayload = [
                'order' => [
                    'amount' => (int) $order->amount,
                    'invoice_number' => $order->order_number,
                    'callback_url' => $payload['order']['callback_url'],
                    'callback_url_cancel' => $payload['order']['callback_url_cancel'],
                ],
                'payment' => [
                    'payment_due_date' => $dueMinutes,
                    'payment_method_types' => ['QRIS'],
                ],
            ];

            $response = $this->sendDokuCheckoutRequest($basicPayload, $clientId, $secretKey);

            if ($this->isDokuChannelRejected($response)) {
                unset($basicPayload['payment']['payment_method_types']);
                $response = $this->sendDokuCheckoutRequest($basicPayload, $clientId, $secretKey);
            }
        }

        // A merchant can have active channels even when DOKU rejects the unrestricted checkout.
        // Try each configured alternative separately so an unavailable channel cannot block the others.
        foreach (config('sales.payment.doku.fallback_method_types', []) as $fallbackMethod) {
            if (! $this->isDokuChannelRejected($response)) {
                break;
            }

            $payload['payment']['payment_method_types'] = [$fallbackMethod];
            $response = $this->sendDokuCheckoutRequest($payload, $clientId, $secretKey);
        }

        $data = $response->json() ?? [];
        $paymentUrl = (string) data_get($data, 'response.payment.url', '');

        if (! $response->successful() || $paymentUrl === '') {
            if ($this->isDokuChannelRejected($response)) {
                throw new RuntimeException('Metode pembayaran online sedang tidak tersedia. Silakan coba kembali nanti atau hubungi admin dengan nomor pesanan '.$order->order_number.'.');
            }

            throw new RuntimeException('Pembayaran online belum dapat dimulai. Silakan coba kembali nanti atau hubungi admin dengan nomor pesanan '.$order->order_number.'.');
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

        try {
            $response = Http::connectTimeout(5)
                ->timeout(20)
                ->acceptJson()
                ->withHeaders([
                    'Client-Id' => $clientId,
                    'Request-Id' => $requestId,
                    'Request-Timestamp' => $timestamp,
                    'Signature' => $signature,
                ])
                ->withBody($rawBody, 'application/json')
                ->post($this->dokuBaseUrl().self::DOKU_CHECKOUT_PATH);
        } catch (ConnectionException $exception) {
            Log::warning('DOKU Checkout connection failed', [
                'order_number' => $payload['order']['invoice_number'],
                'request_id' => $requestId,
                'base_url' => $this->dokuBaseUrl(),
            ]);

            throw new RuntimeException('Koneksi pembayaran online sedang terganggu. Silakan coba kembali nanti atau hubungi admin dengan nomor pesanan '.$payload['order']['invoice_number'].'.', previous: $exception);
        }

        if (! $response->successful() || blank(data_get($response->json(), 'response.payment.url'))) {
            Log::warning('DOKU Checkout API request failed', [
                'order_number' => $payload['order']['invoice_number'],
                'request_id' => $requestId,
                'base_url' => $this->dokuBaseUrl(),
                'http_status' => $response->status(),
                'payment_method_types' => $payload['payment']['payment_method_types'] ?? 'all',
                'basic_request' => ! isset($payload['customer']),
                'doku_error_code' => data_get($response->json(), 'error.code'),
                'doku_error_message' => $this->extractDokuErrorMessage($response),
            ]);
        }

        return $response;
    }

    protected function isDokuChannelRejected(Response $response): bool
    {
        if ((! $response->successful() && ! in_array($response->status(), [400, 403, 422], true))
            || filled(data_get($response->json(), 'response.payment.url'))) {
            return false;
        }

        $message = strtoupper($this->extractDokuErrorMessage($response));

        return str_contains($message, 'PAYMENT CHANNEL IS INACTIVE')
            || str_contains($message, 'PLEASE USE ANOTHER PAYMENT METHOD');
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
