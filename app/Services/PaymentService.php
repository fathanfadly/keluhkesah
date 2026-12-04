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
    /**
     * Return all configured self-service plans.
     *
     * @return array<string, array<string, mixed>>
     */
    public function plans(): array
    {
        return config('sales.plans', []);
    }

    /**
     * Create or update a pending self-service Order for a Business.
     */
    public function createSelfServiceOrder(User $user, Business $business, string $planCode): Order
    {
        $plans = $this->plans();
        $plan = $plans[$planCode] ?? null;

        if (! $plan) {
            throw new RuntimeException('Paket layanan tidak ditemukan.');
        }

        $amount = (int) $plan['price'];
        $driver = (string) config('sales.payment.driver', 'manual');

        $existingPending = Order::query()
            ->where('business_id', $business->id)
            ->where('user_id', $user->id)
            ->where('status', Order::STATUS_PENDING)
            ->where('plan_code', $planCode)
            ->latest()
            ->first();

        $order = $existingPending ?: Order::create([
            'order_number' => Order::generateOrderNumber(),
            'user_id' => $user->id,
            'business_id' => $business->id,
            'created_by_user_id' => $user->id,
            'channel' => Order::CHANNEL_WEB_SELF_SERVICE,
            'plan_code' => $planCode,
            'amount' => $amount,
            'status' => Order::STATUS_PENDING,
            'payment_method' => $driver === 'midtrans' ? 'midtrans' : 'manual_transfer',
        ]);

        if ($driver === 'midtrans' && filled(config('sales.payment.midtrans.server_key'))) {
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
        $isProd = (bool) config('sales.payment.midtrans.is_production', false);
        $endpoint = $isProd
            ? 'https://app.midtrans.com/snap/v1/transactions'
            : 'https://app.sandbox.midtrans.com/snap/v1/transactions';

        /** @var Response $response */
        $response = Http::timeout(20)
            ->withBasicAuth($serverKey, '')
            ->acceptJson()
            ->post($endpoint, [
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
                    'first_name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone ?: '',
                ],
                'callbacks' => [
                    'finish' => route('businesses.qr', $order->business_id),
                ],
            ]);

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
