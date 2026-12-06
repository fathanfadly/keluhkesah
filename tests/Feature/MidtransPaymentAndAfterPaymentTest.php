<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Order;
use App\Models\User;
use App\Services\SiteConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MidtransPaymentAndAfterPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteConfigService::class)->clearCache();
    }

    public function test_midtrans_checkout_defaults_to_low_fee_qris_and_ewallet_channels_with_full_callbacks(): void
    {
        config()->set('sales.payment.driver', 'midtrans');
        config()->set('sales.payment.midtrans.server_key', 'Mid-server-PROD-TEST-KEY-123');
        config()->set('sales.payment.midtrans.payment_scope', 'qris_ewallet');
        app(SiteConfigService::class)->clearCache();

        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $business = Business::create([
            'user_id' => $user->id,
            'name' => 'Kopi Nusantara',
            'slug' => 'kopi-nusantara',
            'category' => 'Cafe & Restoran',
            'google_review_url' => 'https://g.page/r/kopi-nusantara/review',
            'brand_color' => '#26463B',
            'redirect_mode' => 'filter',
            'is_active' => false,
            'payment_status' => Business::PAYMENT_UNPAID,
            'acquisition_channel' => Business::CHANNEL_WEB_SELF_SERVICE,
        ]);

        Http::fake([
            'https://app.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token-prod-001',
                'redirect_url' => 'https://app.midtrans.com/snap/v4/redirection/snap-token-prod-001',
            ], 201),
        ]);

        $response = $this->actingAs($user)
            ->post(route('businesses.checkout', $business), [
                'plan_code' => 'digital_pdf',
            ]);

        $response->assertRedirect('https://app.midtrans.com/snap/v4/redirection/snap-token-prod-001');

        Http::assertSent(function ($request) use ($business) {
            $body = $request->data();

            return $request->url() === 'https://app.midtrans.com/snap/v1/transactions'
                && ($body['enabled_payments'] ?? null) === ['other_qris', 'gopay', 'shopeepay']
                && ($body['expiry']['unit'] ?? null) === 'hours'
                && ($body['expiry']['duration'] ?? null) === 24
                && str_contains((string) ($body['callbacks']['finish'] ?? ''), "businesses/{$business->id}/qr")
                && str_contains((string) ($body['callbacks']['finish'] ?? ''), 'payment=return')
                && str_contains((string) ($body['callbacks']['unfinish'] ?? ''), 'payment=pending')
                && str_contains((string) ($body['callbacks']['error'] ?? ''), 'payment=failed');
        });
    }

    public function test_midtrans_checkout_omits_enabled_payments_when_scope_is_all(): void
    {
        config()->set('sales.payment.driver', 'midtrans');
        config()->set('sales.payment.midtrans.server_key', 'Mid-server-PROD-TEST-KEY-123');
        app(SiteConfigService::class)->updateSettings([
            'payment_driver' => 'midtrans',
            'midtrans_payment_scope' => 'all',
        ]);

        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $business = Business::create([
            'user_id' => $user->id,
            'name' => 'Salon Cantik',
            'slug' => 'salon-cantik',
            'category' => 'Salon & Barbershop',
            'google_review_url' => 'https://g.page/r/salon-cantik/review',
            'brand_color' => '#26463B',
            'redirect_mode' => 'filter',
            'is_active' => false,
            'payment_status' => Business::PAYMENT_UNPAID,
            'acquisition_channel' => Business::CHANNEL_WEB_SELF_SERVICE,
        ]);

        Http::fake([
            'https://app.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token-prod-all',
                'redirect_url' => 'https://app.midtrans.com/snap/v4/redirection/snap-token-prod-all',
            ], 201),
        ]);

        $this->actingAs($user)
            ->post(route('businesses.checkout', $business), [
                'plan_code' => 'digital_pdf',
            ])
            ->assertRedirect('https://app.midtrans.com/snap/v4/redirection/snap-token-prod-all');

        Http::assertSent(function ($request) {
            $body = $request->data();

            return $request->url() === 'https://app.midtrans.com/snap/v1/transactions'
                && ! array_key_exists('enabled_payments', $body);
        });
    }

    public function test_admin_settings_blocks_sandbox_key_and_saves_midtrans_payment_scope(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        // Sandbox key must be blocked when enabling Midtrans
        config()->set('sales.payment.midtrans.server_key', 'SB-Mid-server-SANDBOX-123');

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), [
                'payment_driver' => 'midtrans',
                'midtrans_payment_scope' => 'qris_ewallet',
            ])
            ->assertRedirect(route('admin.settings.index'))
            ->assertSessionHas('error');

        $this->assertSame('manual', app(SiteConfigService::class)->paymentDriver());

        // Production key succeeds and saves scope + webhook URL is exposed on settings page
        config()->set('sales.payment.midtrans.server_key', 'Mid-server-PROD-LIVE-999');

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), [
                'payment_driver' => 'midtrans',
                'midtrans_payment_scope' => 'all',
            ])
            ->assertRedirect(route('admin.settings.index'))
            ->assertSessionHas('success');

        $this->assertSame('midtrans', app(SiteConfigService::class)->paymentDriver());
        $this->assertSame('all', app(SiteConfigService::class)->midtransPaymentScope());

        $this->actingAs($admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Settings')
                ->where('midtransConfigured', true)
                ->where('webhookUrl', route('webhooks.payment'))
                ->where('settings.midtrans_payment_scope', 'all')
            );
    }

    public function test_status_json_endpoint_syncs_midtrans_settlement_and_returns_unlocked_payload(): void
    {
        config()->set('sales.payment.midtrans.server_key', 'Mid-server-PROD-LIVE-999');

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
            'redirect_mode' => 'filter',
            'is_active' => false,
            'payment_status' => Business::PAYMENT_UNPAID,
            'acquisition_channel' => Business::CHANNEL_WEB_SELF_SERVICE,
        ]);

        $order = Order::create([
            'order_number' => 'INV-20261206-POLL01',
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
            'payment_method' => 'midtrans',
        ]);

        Http::fake([
            'https://api.midtrans.com/v2/INV-20261206-POLL01/status' => Http::response([
                'order_id' => 'INV-20261206-POLL01',
                'transaction_status' => 'settlement',
                'payment_type' => 'qris',
                'gross_amount' => '45000.00',
                'transaction_id' => 'midtrans-tx-001',
            ], 200),
        ]);

        $this->actingAs($user)
            ->getJson(route('orders.status-json', $order))
            ->assertOk()
            ->assertJson([
                'order_number' => 'INV-20261206-POLL01',
                'status' => Order::STATUS_PAID,
                'is_paid' => true,
                'business_unlocked' => true,
                'remaining_quota' => 2,
                'invoice_url' => route('orders.invoice', $order),
            ]);

        $this->assertTrue($business->fresh()->isUnlocked());
        $this->assertSame(2, (int) $user->fresh()->digital_qr_quota);
    }

    public function test_return_from_midtrans_unlocks_acrylic_nfc_single_and_exposes_physical_order_in_after_payment_hub(): void
    {
        config()->set('sales.payment.midtrans.server_key', 'Mid-server-PROD-LIVE-999');

        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $business = Business::create([
            'user_id' => $user->id,
            'name' => 'Barbershop Klasik',
            'slug' => 'barbershop-klasik',
            'category' => 'Salon & Barbershop',
            'google_review_url' => 'https://g.page/r/barbershop-klasik/review',
            'brand_color' => '#26463B',
            'redirect_mode' => 'filter',
            'is_active' => false,
            'payment_status' => Business::PAYMENT_UNPAID,
            'acquisition_channel' => Business::CHANNEL_WEB_SELF_SERVICE,
        ]);

        $order = Order::create([
            'order_number' => 'INV-20261206-NFC001',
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
            'payment_method' => 'midtrans',
        ]);

        Http::fake([
            'https://api.midtrans.com/v2/INV-20261206-NFC001/status' => Http::response([
                'order_id' => 'INV-20261206-NFC001',
                'transaction_status' => 'settlement',
                'payment_type' => 'qris',
                'gross_amount' => '35000.00',
                'transaction_id' => 'midtrans-tx-nfc-001',
            ], 200),
        ]);

        $returnUrl = route('businesses.qr', [
            'business' => $business->id,
            'payment' => 'return',
            'order' => 'INV-20261206-NFC001',
        ]);

        $expectedSuccessUrl = route('businesses.qr', [
            'business' => $business->id,
            'payment' => 'success',
            'order' => 'INV-20261206-NFC001',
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
                ->where('physicalOrder.order_number', 'INV-20261206-NFC001')
                ->where('physicalOrder.status', Order::STATUS_PAID)
            );
    }
}
