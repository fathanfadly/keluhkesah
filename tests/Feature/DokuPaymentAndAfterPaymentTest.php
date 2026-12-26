<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Order;
use App\Models\User;
use App\Services\PaymentService;
use App\Services\SiteConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DokuPaymentAndAfterPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteConfigService::class)->clearCache();
    }

    public function test_doku_checkout_defaults_to_low_fee_qris_and_ewallet_channels_with_valid_signature(): void
    {
        config()->set('sales.payment.driver', 'doku');
        config()->set('sales.payment.doku.is_production', true);
        config()->set('sales.payment.doku.client_id', 'BRN-PROD-001');
        config()->set('sales.payment.doku.secret_key', 'SK-PROD-SECRET-123');
        config()->set('sales.payment.doku.payment_scope', 'qris_ewallet');
        app(SiteConfigService::class)->clearCache();

        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER, 'phone' => '081234567890']);
        $business = Business::create([
            'user_id' => $user->id,
            'name' => 'Kopi Nusantara',
            'slug' => 'kopi-nusantara',
            'category' => 'Cafe & Restoran',
            'google_review_url' => 'https://g.page/r/kopi-nusantara/review',
            'brand_color' => '#26463B',
            'redirect_mode' => 'landing',
            'is_active' => false,
            'payment_status' => Business::PAYMENT_UNPAID,
            'acquisition_channel' => Business::CHANNEL_WEB_SELF_SERVICE,
        ]);

        Http::fake([
            'https://api.doku.com/checkout/v1/payment' => Http::response([
                'message' => ['SUCCESS'],
                'response' => [
                    'order' => ['amount' => '20000', 'session_id' => 'doku-sess-001'],
                    'payment' => [
                        'token_id' => 'doku-token-001',
                        'url' => 'https://checkout.doku.com/checkout-link-v2/doku-token-001',
                    ],
                ],
            ], 200),
        ]);

        $response = $this->actingAs($user)
            ->post(route('businesses.checkout', $business), [
                'plan_code' => 'digital_pdf',
            ]);

        $response->assertRedirect('https://checkout.doku.com/checkout-link-v2/doku-token-001');

        Http::assertSent(function ($request) use ($business): bool {
            $body = $request->data();
            $expectedSignature = app(PaymentService::class)->generateDokuSignature(
                clientId: 'BRN-PROD-001',
                requestId: $request->header('Request-Id')[0] ?? '',
                timestamp: $request->header('Request-Timestamp')[0] ?? '',
                requestTarget: '/checkout/v1/payment',
                secretKey: 'SK-PROD-SECRET-123',
                rawBody: $request->body(),
            );

            return $request->url() === 'https://api.doku.com/checkout/v1/payment'
                && ($request->header('Client-Id')[0] ?? '') === 'BRN-PROD-001'
                && ($request->header('Signature')[0] ?? '') === $expectedSignature
                && ($body['payment']['payment_method_types'] ?? null) === ['QRIS', 'EMONEY_OVO', 'EMONEY_SHOPEE_PAY', 'EMONEY_DANA']
                && ($body['payment']['payment_due_date'] ?? null) === 60
                && str_contains((string) ($body['order']['callback_url'] ?? ''), "businesses/{$business->id}/qr")
                && str_contains((string) ($body['order']['callback_url'] ?? ''), 'payment=return')
                && str_contains((string) ($body['order']['callback_url_cancel'] ?? ''), 'payment=failed');
        });
    }

    public function test_doku_checkout_omits_payment_method_types_when_scope_is_all_and_uses_sandbox_when_configured(): void
    {
        config()->set('sales.payment.driver', 'doku');
        config()->set('sales.payment.doku.is_production', false);
        config()->set('sales.payment.doku.client_id', 'BRN-SB-001');
        config()->set('sales.payment.doku.secret_key', 'SK-SB-SECRET-123');
        app(SiteConfigService::class)->updateSettings([
            'payment_driver' => 'doku',
            'doku_payment_scope' => 'all',
        ]);

        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $business = Business::create([
            'user_id' => $user->id,
            'name' => 'Salon Cantik',
            'slug' => 'salon-cantik',
            'category' => 'Salon & Barbershop',
            'google_review_url' => 'https://g.page/r/salon-cantik/review',
            'brand_color' => '#26463B',
            'redirect_mode' => 'landing',
            'is_active' => false,
            'payment_status' => Business::PAYMENT_UNPAID,
            'acquisition_channel' => Business::CHANNEL_WEB_SELF_SERVICE,
        ]);

        Http::fake([
            'https://api-sandbox.doku.com/checkout/v1/payment' => Http::response([
                'message' => ['SUCCESS'],
                'response' => [
                    'payment' => [
                        'token_id' => 'doku-sb-token-001',
                        'url' => 'https://sandbox.doku.com/checkout-link-v2/doku-sb-token-001',
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($user)
            ->post(route('businesses.checkout', $business), [
                'plan_code' => 'digital_pdf',
            ])
            ->assertRedirect('https://sandbox.doku.com/checkout-link-v2/doku-sb-token-001');

        Http::assertSent(function ($request): bool {
            $body = $request->data();

            return $request->url() === 'https://api-sandbox.doku.com/checkout/v1/payment'
                && ! array_key_exists('payment_method_types', $body['payment'] ?? []);
        });
    }

    public function test_doku_checkout_automatically_retries_without_channel_filter_on_inactive_channel_error(): void
    {
        config()->set('sales.payment.driver', 'doku');
        config()->set('sales.payment.doku.is_production', true);
        config()->set('sales.payment.doku.client_id', 'BRN-PROD-001');
        config()->set('sales.payment.doku.secret_key', 'SK-PROD-SECRET-123');
        config()->set('sales.payment.doku.payment_scope', 'qris_ewallet');
        app(SiteConfigService::class)->clearCache();

        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $business = Business::create([
            'user_id' => $user->id,
            'name' => 'Kopi Auto Fallback',
            'slug' => 'kopi-auto-fallback',
            'category' => 'Cafe & Restoran',
            'google_review_url' => 'https://g.page/r/kopi-fallback/review',
            'brand_color' => '#26463B',
            'redirect_mode' => 'landing',
            'is_active' => false,
            'payment_status' => Business::PAYMENT_UNPAID,
            'acquisition_channel' => Business::CHANNEL_WEB_SELF_SERVICE,
        ]);

        Http::fake([
            'https://api.doku.com/checkout/v1/payment' => Http::sequence()
                ->push(['error' => ['message' => 'PAYMENT CHANNEL IS INACTIVE']], 400)
                ->push([
                    'message' => ['SUCCESS'],
                    'response' => [
                        'payment' => [
                            'token_id' => 'doku-fallback-token-001',
                            'url' => 'https://checkout.doku.com/checkout-link-v2/doku-fallback-token-001',
                        ],
                    ],
                ], 200),
        ]);

        $this->actingAs($user)
            ->post(route('businesses.checkout', $business), [
                'plan_code' => 'digital_pdf',
            ])
            ->assertRedirect('https://checkout.doku.com/checkout-link-v2/doku-fallback-token-001');

        Http::assertSentCount(2);
    }

    #[TestWith([false, 400])]
    #[TestWith([true, 400])]
    #[TestWith([false, 200])]
    public function test_doku_checkout_recovers_from_another_payment_method_error_using_basic_payload(bool $qrisRejected, int $rejectionStatus): void
    {
        $business = $this->createBusinessForDokuRecovery('all');
        $rejection = ['message' => ['PLEASE USE ANOTHER PAYMENT METHOD']];
        $sequence = Http::sequence()->push($rejection, $rejectionStatus);

        if ($qrisRejected) {
            $sequence->push($rejection, 400);
        }

        $url = 'https://checkout.doku.com/checkout-link-v2/recovered';
        $sequence->push(['response' => ['payment' => ['url' => $url, 'token_id' => 'recovered']]], 200);

        Http::preventStrayRequests();
        Http::fake(['https://api.doku.com/checkout/v1/payment' => $sequence]);

        $this->actingAs($business->user)
            ->post(route('businesses.checkout', $business), ['plan_code' => 'digital_pdf'])
            ->assertRedirect($url);

        $order = Order::where('business_id', $business->id)->sole();
        $this->assertSame(Order::STATUS_PENDING, $order->status);
        $this->assertSame($url, $order->payment_url);
        $this->assertSame('recovered', $order->external_ref);
        Http::assertSentCount($qrisRejected ? 3 : 2);
        Http::assertSent(function ($request) use ($order): bool {
            $body = $request->data();

            return $body['order']['invoice_number'] === $order->order_number
                && $body['order']['amount'] === (int) $order->amount
                && ($body['payment']['payment_method_types'] ?? null) === ['QRIS']
                && ! isset($body['customer'])
                && ! isset($body['order']['line_items']);
        });
        $lastRequest = Http::recorded()->last()[0]->data();
        $this->assertSame($qrisRejected ? null : ['QRIS'], $lastRequest['payment']['payment_method_types'] ?? null);
        $this->assertArrayNotHasKey('customer', $lastRequest);
    }

    #[TestWith(['VIRTUAL_ACCOUNT_BNI'])]
    #[TestWith(['EMONEY_DOKU'])]
    public function test_doku_checkout_recovers_using_explicit_active_merchant_channel(string $availableMethod): void
    {
        $business = $this->createBusinessForDokuRecovery('all');
        $url = 'https://checkout.doku.com/checkout-link-v2/active-channel';

        Http::preventStrayRequests();
        Http::fake([
            'https://api.doku.com/checkout/v1/payment' => function ($request) use ($availableMethod, $url) {
                return ($request->data()['payment']['payment_method_types'] ?? null) === [$availableMethod]
                    ? Http::response(['response' => ['payment' => ['url' => $url, 'token_id' => 'active-channel']]])
                    : Http::response(['message' => ['PLEASE USE ANOTHER PAYMENT METHOD']], 400);
            },
        ]);

        $this->actingAs($business->user)
            ->post(route('businesses.checkout', $business), ['plan_code' => 'digital_pdf'])
            ->assertRedirect($url);

        $order = Order::where('business_id', $business->id)->sole();
        $this->assertSame($url, $order->payment_url);
        $this->assertSame(Order::STATUS_PENDING, $order->status);
        $lastRequest = Http::recorded()->last()[0]->data();
        $this->assertSame([$availableMethod], $lastRequest['payment']['payment_method_types']);
        $this->assertSame($order->order_number, $lastRequest['order']['invoice_number']);
        $this->assertSame((int) $order->amount, $lastRequest['order']['amount']);
        Http::assertSentCount($availableMethod === 'VIRTUAL_ACCOUNT_BNI' ? 4 : 5);
    }

    public function test_doku_checkout_stops_after_server_error_during_explicit_channel_fallback(): void
    {
        $business = $this->createBusinessForDokuRecovery('all');

        Http::preventStrayRequests();
        Http::fake([
            'https://api.doku.com/checkout/v1/payment' => Http::sequence()
                ->push(['message' => ['PLEASE USE ANOTHER PAYMENT METHOD']], 400)
                ->push(['message' => ['PLEASE USE ANOTHER PAYMENT METHOD']], 400)
                ->push(['message' => ['PLEASE USE ANOTHER PAYMENT METHOD']], 400)
                ->pushStatus(503),
        ]);

        $response = $this->actingAs($business->user)
            ->post(route('businesses.checkout', $business), ['plan_code' => 'digital_pdf']);

        $order = Order::where('business_id', $business->id)->sole();
        $response->assertRedirect(route('businesses.qr', $business))
            ->assertSessionHas('error', 'Pembayaran online belum dapat dimulai. Silakan coba kembali nanti atau hubungi admin dengan nomor pesanan '.$order->order_number.'.');
        $this->assertNull($order->payment_url);
        Http::assertSentCount(4);
    }

    public function test_doku_checkout_keeps_order_unpaid_after_all_channels_are_rejected(): void
    {
        $business = $this->createBusinessForDokuRecovery('qris_ewallet');

        Http::preventStrayRequests();
        Http::fake([
            'https://api.doku.com/checkout/v1/payment' => Http::response([
                'message' => ['PLEASE USE ANOTHER PAYMENT METHOD'],
            ], 400),
        ]);

        $response = $this->actingAs($business->user)
            ->post(route('businesses.checkout', $business), ['plan_code' => 'digital_pdf']);

        $order = Order::where('business_id', $business->id)->sole();
        $response->assertRedirect(route('businesses.qr', $business))
            ->assertSessionHas('error', 'Metode pembayaran online sedang tidak tersedia. Silakan coba kembali nanti atau hubungi admin dengan nomor pesanan '.$order->order_number.'.');
        $this->assertSame(Order::STATUS_PENDING, $order->status);
        $this->assertNull($order->payment_url);
        $this->assertSame(Business::PAYMENT_UNPAID, $business->fresh()->payment_status);
        Http::assertSentCount(6);
    }

    #[TestWith([401])]
    #[TestWith([503])]
    public function test_doku_checkout_does_not_retry_authentication_or_server_errors(int $status): void
    {
        $business = $this->createBusinessForDokuRecovery('qris_ewallet');

        Http::preventStrayRequests();
        Http::fake([
            'https://api.doku.com/checkout/v1/payment' => Http::response([
                'message' => ['PLEASE USE ANOTHER PAYMENT METHOD'],
            ], $status),
        ]);

        $response = $this->actingAs($business->user)
            ->post(route('businesses.checkout', $business), ['plan_code' => 'digital_pdf']);

        $order = Order::where('business_id', $business->id)->sole();
        $response->assertRedirect(route('businesses.qr', $business))
            ->assertSessionHas('error', 'Pembayaran online belum dapat dimulai. Silakan coba kembali nanti atau hubungi admin dengan nomor pesanan '.$order->order_number.'.');
        $this->assertSame(Order::STATUS_PENDING, $order->status);
        $this->assertNull($order->payment_url);
        Http::assertSentCount(1);
    }

    public function test_doku_checkout_does_not_retry_when_connection_fails(): void
    {
        $business = $this->createBusinessForDokuRecovery('qris_ewallet');

        Http::preventStrayRequests();
        Http::fake([
            'https://api.doku.com/checkout/v1/payment' => Http::failedConnection(),
        ]);

        $response = $this->actingAs($business->user)
            ->post(route('businesses.checkout', $business), ['plan_code' => 'digital_pdf']);

        $order = Order::where('business_id', $business->id)->sole();
        $response->assertRedirect(route('businesses.qr', $business))
            ->assertSessionHas('error', 'Koneksi pembayaran online sedang terganggu. Silakan coba kembali nanti atau hubungi admin dengan nomor pesanan '.$order->order_number.'.');
        $this->assertSame(Order::STATUS_PENDING, $order->status);
        $this->assertNull($order->payment_url);
        Http::assertSentCount(1);
    }

    private function createBusinessForDokuRecovery(string $scope): Business
    {
        config()->set([
            'sales.payment.driver' => 'doku',
            'sales.payment.doku.is_production' => true,
            'sales.payment.doku.client_id' => 'BRN-PROD-001',
            'sales.payment.doku.secret_key' => 'SK-PROD-SECRET-123',
            'sales.payment.doku.payment_scope' => $scope,
        ]);
        app(SiteConfigService::class)->clearCache();

        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER]);

        return Business::create([
            'user_id' => $user->id,
            'name' => 'Kopi Recovery',
            'slug' => 'kopi-recovery',
            'category' => 'Cafe & Restoran',
            'google_review_url' => 'https://g.page/r/kopi-recovery/review',
            'brand_color' => '#26463B',
            'redirect_mode' => 'landing',
            'is_active' => false,
            'payment_status' => Business::PAYMENT_UNPAID,
            'acquisition_channel' => Business::CHANNEL_WEB_SELF_SERVICE,
        ]);
    }

    public function test_admin_settings_validates_doku_credentials_and_saves_doku_payment_scope(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        // Missing credentials must be blocked when enabling DOKU
        config()->set('sales.payment.doku.client_id', '');
        config()->set('sales.payment.doku.secret_key', '');

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), [
                'payment_driver' => 'doku',
                'doku_payment_scope' => 'qris_ewallet',
            ])
            ->assertRedirect(route('admin.settings.index'))
            ->assertSessionHas('error');

        $this->assertSame('manual', app(SiteConfigService::class)->paymentDriver());

        // Valid credentials succeed and expose dokuConfigured + webhookUrl on settings page
        config()->set('sales.payment.doku.is_production', true);
        config()->set('sales.payment.doku.client_id', 'BRN-PROD-LIVE-001');
        config()->set('sales.payment.doku.secret_key', 'SK-PROD-LIVE-999');

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), [
                'payment_driver' => 'doku',
                'doku_payment_scope' => 'all',
            ])
            ->assertRedirect(route('admin.settings.index'))
            ->assertSessionHas('success');

        $this->assertSame('doku', app(SiteConfigService::class)->paymentDriver());
        $this->assertSame('all', app(SiteConfigService::class)->dokuPaymentScope());

        $this->actingAs($admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Settings')
                ->where('dokuConfigured', true)
                ->where('dokuIsProduction', true)
                ->where('webhookUrl', route('webhooks.payment'))
                ->where('settings.doku_payment_scope', 'all')
            );
    }

    public function test_doku_webhook_verifies_hmac_signature_and_unlocks_business(): void
    {
        config()->set('sales.payment.doku.client_id', 'BRN-PROD-LIVE-001');
        config()->set('sales.payment.doku.secret_key', 'SK-PROD-LIVE-999');

        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER, 'digital_qr_quota' => 0]);
        $business = Business::create([
            'user_id' => $user->id,
            'name' => 'Warung DOKU',
            'slug' => 'warung-doku',
            'category' => 'Cafe & Restoran',
            'google_review_url' => 'https://g.page/r/warung-doku/review',
            'brand_color' => '#26463B',
            'redirect_mode' => 'landing',
            'is_active' => false,
            'payment_status' => Business::PAYMENT_UNPAID,
            'acquisition_channel' => Business::CHANNEL_WEB_SELF_SERVICE,
        ]);

        $order = Order::create([
            'order_number' => 'INV-20261226-WH0001',
            'user_id' => $user->id,
            'business_id' => $business->id,
            'created_by_user_id' => $user->id,
            'channel' => Order::CHANNEL_WEB_SELF_SERVICE,
            'plan_code' => 'digital_pdf',
            'amount' => 20000,
            'quantity' => 1,
            'quota_granted' => 5,
            'fulfillment_type' => Order::FULFILLMENT_TYPE_DIGITAL,
            'fulfillment_status' => Order::FULFILLMENT_COMPLETED,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'doku',
        ]);

        $payload = [
            'order' => [
                'invoice_number' => $order->order_number,
                'amount' => 20000,
            ],
            'transaction' => [
                'status' => 'SUCCESS',
                'original_request_id' => 'doku-req-999',
            ],
            'channel' => [
                'id' => 'QRIS',
            ],
        ];
        $rawBody = json_encode($payload, JSON_THROW_ON_ERROR);
        $requestId = 'req-doku-wh-001';
        $timestamp = '2026-12-26T05:40:00Z';

        // Invalid signature rejected with 401
        $this->call(
            method: 'POST',
            uri: route('webhooks.payment'),
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_CLIENT_ID' => 'BRN-PROD-LIVE-001',
                'HTTP_REQUEST_ID' => $requestId,
                'HTTP_REQUEST_TIMESTAMP' => $timestamp,
                'HTTP_SIGNATURE' => 'HMACSHA256=invalid-signature',
            ],
            content: $rawBody,
        )->assertStatus(401);

        // Valid DOKU HMAC-SHA256 signature unlocks business and grants remaining quota
        $validSignature = app(PaymentService::class)->generateDokuSignature(
            clientId: 'BRN-PROD-LIVE-001',
            requestId: $requestId,
            timestamp: $timestamp,
            requestTarget: '/webhooks/payment',
            secretKey: 'SK-PROD-LIVE-999',
            rawBody: $rawBody,
        );

        $this->call(
            method: 'POST',
            uri: route('webhooks.payment'),
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_CLIENT_ID' => 'BRN-PROD-LIVE-001',
                'HTTP_REQUEST_ID' => $requestId,
                'HTTP_REQUEST_TIMESTAMP' => $timestamp,
                'HTTP_SIGNATURE' => $validSignature,
            ],
            content: $rawBody,
        )->assertOk()->assertJson(['ok' => true]);

        $order->refresh();
        $this->assertSame(Order::STATUS_PAID, $order->status);
        $this->assertSame('doku_qris', $order->payment_method);
        $this->assertTrue($business->fresh()->isUnlocked());
        $this->assertSame(4, (int) $user->fresh()->digital_qr_quota);
    }

    public function test_status_json_endpoint_syncs_doku_order_status_and_returns_unlocked_payload(): void
    {
        config()->set('sales.payment.doku.is_production', true);
        config()->set('sales.payment.doku.client_id', 'BRN-PROD-LIVE-001');
        config()->set('sales.payment.doku.secret_key', 'SK-PROD-LIVE-999');

        $user = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
            'digital_qr_quota' => 0,
        ]);
        $business = Business::create([
            'user_id' => $user->id,
            'name' => 'Bakmi Jawa Enak',
            'slug' => 'bakmi-jawa-enak',
            'category' => 'Cafe & Restoran',
            'google_review_url' => 'https://g.page/r/bakmi-jawa/review',
            'brand_color' => '#26463B',
            'redirect_mode' => 'landing',
            'is_active' => false,
            'payment_status' => Business::PAYMENT_UNPAID,
            'acquisition_channel' => Business::CHANNEL_WEB_SELF_SERVICE,
        ]);

        $order = Order::create([
            'order_number' => 'INV-20261226-POLL01',
            'user_id' => $user->id,
            'business_id' => $business->id,
            'created_by_user_id' => $user->id,
            'channel' => Order::CHANNEL_WEB_SELF_SERVICE,
            'plan_code' => 'acrylic_nfc',
            'amount' => 45000,
            'quantity' => 1,
            'quota_granted' => 3,
            'fulfillment_type' => Order::FULFILLMENT_TYPE_PHYSICAL_NFC,
            'fulfillment_status' => Order::FULFILLMENT_PENDING_PRODUCTION,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'doku',
        ]);

        Http::fake([
            'https://api.doku.com/orders/v1/status/INV-20261226-POLL01' => Http::response([
                'order' => [
                    'invoice_number' => 'INV-20261226-POLL01',
                    'amount' => 45000,
                    'status' => 'ORDER_GENERATED',
                ],
                'transaction' => [
                    'status' => 'SUCCESS',
                    'original_request_id' => 'doku-tx-001',
                ],
                'channel' => [
                    'id' => 'QRIS',
                ],
            ], 200),
        ]);

        $this->actingAs($user)
            ->getJson(route('orders.status-json', $order))
            ->assertOk()
            ->assertJson([
                'order_number' => 'INV-20261226-POLL01',
                'status' => Order::STATUS_PAID,
                'is_paid' => true,
                'business_unlocked' => true,
                'remaining_quota' => 2,
                'invoice_url' => route('orders.invoice', $order),
            ]);

        $this->assertTrue($business->fresh()->isUnlocked());
        $this->assertSame(2, (int) $user->fresh()->digital_qr_quota);
    }

    public function test_return_from_doku_unlocks_acrylic_nfc_single_and_exposes_physical_order_in_after_payment_hub(): void
    {
        config()->set('sales.payment.doku.is_production', true);
        config()->set('sales.payment.doku.client_id', 'BRN-PROD-LIVE-001');
        config()->set('sales.payment.doku.secret_key', 'SK-PROD-LIVE-999');

        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $business = Business::create([
            'user_id' => $user->id,
            'name' => 'Barbershop Klasik',
            'slug' => 'barbershop-klasik',
            'category' => 'Salon & Barbershop',
            'google_review_url' => 'https://g.page/r/barbershop-klasik/review',
            'brand_color' => '#26463B',
            'redirect_mode' => 'landing',
            'is_active' => false,
            'payment_status' => Business::PAYMENT_UNPAID,
            'acquisition_channel' => Business::CHANNEL_WEB_SELF_SERVICE,
        ]);

        $order = Order::create([
            'order_number' => 'INV-20261226-NFC001',
            'user_id' => $user->id,
            'business_id' => $business->id,
            'created_by_user_id' => $user->id,
            'channel' => Order::CHANNEL_WEB_SELF_SERVICE,
            'plan_code' => 'acrylic_nfc_single',
            'amount' => 35000,
            'quantity' => 1,
            'quota_granted' => 1,
            'fulfillment_type' => Order::FULFILLMENT_TYPE_PHYSICAL_NFC,
            'fulfillment_status' => Order::FULFILLMENT_PENDING_PRODUCTION,
            'shipping_name' => 'Rizky Pratama',
            'shipping_phone' => '081234567890',
            'shipping_address' => 'Jl. Sudirman No. 10',
            'shipping_city' => 'Bandung',
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'doku',
        ]);

        Http::fake([
            'https://api.doku.com/orders/v1/status/INV-20261226-NFC001' => Http::response([
                'order' => [
                    'invoice_number' => 'INV-20261226-NFC001',
                    'amount' => 35000,
                ],
                'transaction' => [
                    'status' => 'SUCCESS',
                    'original_request_id' => 'doku-tx-nfc-001',
                ],
                'channel' => [
                    'id' => 'EMONEY_OVO',
                ],
            ], 200),
        ]);

        $returnUrl = route('businesses.qr', [
            'business' => $business->id,
            'payment' => 'return',
            'order' => 'INV-20261226-NFC001',
        ]);

        $expectedSuccessUrl = route('businesses.qr', [
            'business' => $business->id,
            'payment' => 'success',
            'order' => 'INV-20261226-NFC001',
        ]);

        $this->actingAs($user)
            ->get($returnUrl)
            ->assertRedirect($expectedSuccessUrl);

        $this->actingAs($user)
            ->get($expectedSuccessUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Businesses/QrStand')
                ->where('business.is_unlocked', true)
                ->where('paymentReturnState', 'success')
                ->where('physicalOrder.order_number', 'INV-20261226-NFC001')
                ->where('physicalOrder.status', Order::STATUS_PAID)
            );
    }
}
