<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PaymentService
{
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

        // Reuse pending order only if plan, amount, and driver match and it hasn't been sent with a different Midtrans amount
        $canReuse = $existingPending
            && $existingPending->plan_code === $planCode
            && (int) $existingPending->amount === $amount
            && ! ($driver === 'midtrans' && filled($existingPending->payment_url));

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
            // If there was a previous unpaid order for a different plan or stale Midtrans token, mark it expired cleanly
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
                'payment_method' => $driver === 'midtrans' ? 'midtrans' : 'manual_transfer',
            ]);
        }

        if ($driver === 'midtrans') {
            if (blank(config('sales.payment.midtrans.server_key'))) {
                throw new RuntimeException('Pembayaran Midtrans belum aktif di server (MIDTRANS_SERVER_KEY belum diatur). Hubungi admin atau gunakan mode Manual.');
            }

            $snap = $this->createMidtransSnapTransaction($order, $user, $plan);
            $order->forceFill([
                'payment_method' => 'midtrans',
                'external_ref' => $snap['token'] ?? $order->external_ref,
                'payment_url' => $snap['redirect_url'] ?? $order->payment_url,
            ])->save();
        }

        return $order;
    }

    /**
     * Call Midtrans Snap v1 API to generate a hosted payment redirect URL.
     *
     * @param  array<string, mixed>  $plan
     * @return array{token: string|null, redirect_url: string}
     */
    protected function createMidtransSnapTransaction(Order $order, User $user, array $plan): array
    {
        $serverKey = (string) config('sales.payment.midtrans.server_key');
        if (str_starts_with($serverKey, 'SB-')) {
            throw new RuntimeException('Kunci Midtrans sandbox tidak diperbolehkan. Gunakan kunci Midtrans produksi.');
        }

        $endpoint = 'https://app.midtrans.com/snap/v1/transactions';

        $payload = [
            'transaction_details' => [
                'order_id' => $order->order_number,
                'gross_amount' => (int) $order->amount,
            ],
            'item_details' => [
                [
                    'id' => $plan['code'],
                    'price' => (int) $order->amount,
                    'quantity' => 1,
                    'name' => mb_substr((string) $plan['name'], 0, 50),
                ],
            ],
            'customer_details' => [
                'first_name' => $order->shipping_name ?: $user->name,
                'email' => $user->email,
                'phone' => $order->shipping_phone ?: ($user->phone ?: ''),
            ],
            'expiry' => [
                'unit' => 'hours',
                'duration' => 24,
            ],
            'callbacks' => [
                'finish' => route('businesses.qr', ['business' => $order->business_id, 'payment' => 'return', 'order' => $order->order_number]),
                'unfinish' => route('businesses.qr', ['business' => $order->business_id, 'payment' => 'pending', 'order' => $order->order_number]),
                'error' => route('businesses.qr', ['business' => $order->business_id, 'payment' => 'failed', 'order' => $order->order_number]),
            ],
        ];

        $enabledPayments = $this->siteConfig->midtransEnabledPayments();
        if (! empty($enabledPayments)) {
            $payload['enabled_payments'] = $enabledPayments;
        }

        if ($order->isPhysicalNfc() && filled($order->shipping_address)) {
            $payload['customer_details']['shipping_address'] = [
                'first_name' => $order->shipping_name ?: $user->name,
                'phone' => $order->shipping_phone ?: '',
                'address' => mb_substr((string) $order->shipping_address, 0, 200),
                'city' => (string) ($order->shipping_city ?: ''),
                'postal_code' => (string) ($order->shipping_postal_code ?: ''),
                'country_code' => 'IDN',
            ];
        }

        /** @var Response $response */
        $response = Http::timeout(20)
            ->withBasicAuth($serverKey, '')
            ->acceptJson()
            ->post($endpoint, $payload);

        if (! $response->successful()) {
            $err = implode(', ', (array) data_get($response->json(), 'error_messages', ["HTTP {$response->status()}"]));
            throw new RuntimeException("Gagal membuat sesi pembayaran Midtrans: {$err}");
        }

        $data = $response->json() ?? [];
        $redirectUrl = (string) ($data['redirect_url'] ?? '');

        if ($redirectUrl === '') {
            throw new RuntimeException('Midtrans tidak mengembalikan redirect_url pembayaran.');
        }

        return [
            'token' => $data['token'] ?? null,
            'redirect_url' => $redirectUrl,
        ];
    }

    /**
     * Actively query Midtrans Transaction Status API (handles return redirect arriving before webhook).
     */
    public function syncMidtransTransactionStatus(Order $order): bool
    {
        if ($order->status === Order::STATUS_PAID) {
            return true;
        }

        $serverKey = (string) config('sales.payment.midtrans.server_key');
        if ($serverKey === '' || str_starts_with($serverKey, 'SB-')) {
            return false;
        }

        $base = 'https://api.midtrans.com';

        try {
            /** @var Response $response */
            $response = Http::timeout(12)
                ->withBasicAuth($serverKey, '')
                ->acceptJson()
                ->get("{$base}/v2/".urlencode($order->order_number).'/status');
        } catch (\Throwable) {
            return false;
        }

        if (! $response->successful()) {
            return false;
        }

        $payload = $response->json() ?? [];
        $txStatus = strtolower((string) ($payload['transaction_status'] ?? ''));
        $fraudStatus = strtolower((string) ($payload['fraud_status'] ?? 'accept'));
        $paidAmount = (int) round((float) ($payload['gross_amount'] ?? 0));

        if (($txStatus === 'settlement' || ($txStatus === 'capture' && $fraudStatus === 'accept'))
            && $paidAmount === (int) $order->amount) {
            $order->markAsPaid(
                paymentMethod: 'midtrans_'.($payload['payment_type'] ?? 'snap'),
                externalRef: (string) ($payload['transaction_id'] ?? $order->external_ref),
            );

            return true;
        }

        if (in_array($txStatus, ['cancel', 'deny', 'expire'], true) && $order->status !== Order::STATUS_PAID) {
            $order->forceFill([
                'status' => $txStatus === 'expire' ? Order::STATUS_EXPIRED : Order::STATUS_FAILED,
            ])->save();
        }

        return false;
    }

    /**
     * Verify Midtrans SHA-512 webhook signature.
     *
     * @param  array<string, mixed>  $payload
     */
    public function verifyMidtransSignature(array $payload): bool
    {
        $serverKey = (string) config('sales.payment.midtrans.server_key');
        if ($serverKey === '') {
            return false;
        }

        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $signature = (string) ($payload['signature_key'] ?? '');

        if ($orderId === '' || $signature === '') {
            return false;
        }

        $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        return hash_equals($expected, $signature);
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
