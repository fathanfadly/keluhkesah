<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Order;
use App\Models\SalesPlan;
use App\Models\User;
use App\Services\PaymentService;
use App\Services\SiteConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminSettingsAndThreePackagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_three_default_packages_are_seeded_and_displayed_on_landing_page(): void
    {
        $plans = app(PaymentService::class)->plans();

        $this->assertCount(3, $plans);

        $this->assertArrayHasKey('digital_pdf', $plans);
        $this->assertSame(20000, $plans['digital_pdf']['price']);
        $this->assertSame(5, $plans['digital_pdf']['quota']);
        $this->assertSame('digital', $plans['digital_pdf']['fulfillment_type']);

        $this->assertArrayHasKey('acrylic_nfc', $plans);
        $this->assertSame(45000, $plans['acrylic_nfc']['price']);
        $this->assertSame(3, $plans['acrylic_nfc']['quota']);
        $this->assertSame(2, $plans['acrylic_nfc']['extra_digital_quota']);
        $this->assertSame('physical_nfc', $plans['acrylic_nfc']['fulfillment_type']);

        $this->assertArrayHasKey('acrylic_nfc_single', $plans);
        $this->assertSame(20000, $plans['acrylic_nfc_single']['price']);
        $this->assertSame(1, $plans['acrylic_nfc_single']['quota']);
        $this->assertSame(0, $plans['acrylic_nfc_single']['extra_digital_quota']);
        $this->assertSame('physical_nfc', $plans['acrylic_nfc_single']['fulfillment_type']);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Welcome')
                ->has('salesPlans', 3)
                ->where('salesPlans.0.code', 'digital_pdf')
                ->where('salesPlans.1.code', 'acrylic_nfc')
                ->where('salesPlans.2.code', 'acrylic_nfc_single')
            );
    }

    public function test_paket_2_acrylic_nfc_provisions_physical_stand_and_grants_two_extra_digital_quotas(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);

        $biz1 = $customer->businesses()->create([
            'name' => 'Kopi Utama',
            'slug' => 'kopi-utama',
            'category' => Business::CATEGORIES[0],
            'google_place_id' => 'ChIJLbFk59L1aS4RyLzp4OHWKj0',
            'brand_color' => '#065F46',
            'redirect_mode' => 'landing',
            'is_active' => false,
            'payment_status' => Business::PAYMENT_UNPAID,
        ]);

        $this->actingAs($customer)
            ->post(route('businesses.checkout', $biz1), [
                'plan_code' => 'acrylic_nfc',
                'shipping_name' => 'Budi Santoso',
                'shipping_phone' => '081234567890',
                'shipping_address' => 'Jl. Sudirman No. 88',
                'shipping_city' => 'Bandung',
            ])
            ->assertRedirect(route('businesses.qr', $biz1));

        $order = Order::query()->where('business_id', $biz1->id)->firstOrFail();
        $this->assertSame(45000, $order->amount);
        $this->assertSame(3, $order->quota_granted);
        $this->assertTrue($order->isPhysicalNfc());

        $order->markAsPaid('bank_transfer', 'INV-BUNDLE-001');
        // Idempotent replay must not double-grant quota
        $order->fresh()->markAsPaid('bank_transfer', 'INV-BUNDLE-001');

        $customer->refresh();
        $biz1->refresh();
        $order->refresh();

        $this->assertTrue($biz1->isUnlocked());
        $this->assertNotNull($order->qr_card_id);
        $this->assertNotNull($biz1->activeQrCard);
        $this->assertSame(2, $customer->digital_qr_quota);
        $this->assertSame(3, $customer->digital_qr_quota_total);

        // User adds 2nd & 3rd digital-only businesses -> both auto-unlocked
        foreach (['Kopi Cabang 2', 'Kopi Cabang 3'] as $name) {
            $this->actingAs($customer)->post(route('businesses.store'), [
                'name' => $name,
                'category' => Business::CATEGORIES[0],
                'google_place_id' => 'ChIJLbFk59L1aS4RyLzp4OHWKj0',
                'brand_color' => '#065F46',
                'redirect_mode' => 'landing',
            ])->assertRedirect();

            $created = Business::query()->where('name', $name)->firstOrFail();
            $this->assertTrue($created->isUnlocked());
            $this->assertNull($created->activeQrCard);
        }

        $this->assertSame(0, $customer->fresh()->digital_qr_quota);

        // 4th business starts unpaid since quota is exhausted
        $this->actingAs($customer)->post(route('businesses.store'), [
            'name' => 'Kopi Cabang 4',
            'category' => Business::CATEGORIES[0],
            'google_place_id' => 'ChIJLbFk59L1aS4RyLzp4OHWKj0',
            'brand_color' => '#065F46',
            'redirect_mode' => 'landing',
        ])->assertRedirect();

        $biz4 = Business::query()->where('name', 'Kopi Cabang 4')->firstOrFail();
        $this->assertFalse($biz4->isUnlocked());
    }

    public function test_paket_3_acrylic_nfc_single_costs_20k_provisions_nfc_and_grants_zero_extra_quota(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);

        $biz = $customer->businesses()->create([
            'name' => 'Salon Cantik',
            'slug' => 'salon-cantik',
            'category' => 'Salon & Barbershop',
            'google_place_id' => 'ChIJLbFk59L1aS4RyLzp4OHWKj0',
            'brand_color' => '#061912',
            'redirect_mode' => 'landing',
            'is_active' => false,
            'payment_status' => Business::PAYMENT_UNPAID,
        ]);

        // Shipping fields required for physical_nfc plan
        $this->actingAs($customer)
            ->post(route('businesses.checkout', $biz), [
                'plan_code' => 'acrylic_nfc_single',
            ])
            ->assertSessionHasErrors(['shipping_name', 'shipping_phone', 'shipping_address', 'shipping_city']);

        $this->actingAs($customer)
            ->post(route('businesses.checkout', $biz), [
                'plan_code' => 'acrylic_nfc_single',
                'shipping_name' => 'Siti Aminah',
                'shipping_phone' => '081355556666',
                'shipping_address' => 'Jl. Merdeka No. 5',
                'shipping_city' => 'Surabaya',
            ])
            ->assertRedirect(route('businesses.qr', $biz));

        $order = Order::query()->where('business_id', $biz->id)->firstOrFail();
        $this->assertSame(20000, $order->amount);
        $this->assertSame(1, $order->quota_granted);
        $this->assertTrue($order->isPhysicalNfc());
        $this->assertSame(Order::FULFILLMENT_PENDING_PRODUCTION, $order->fulfillment_status);

        $order->markAsPaid('bank_transfer', 'INV-SINGLE-001');
        $customer->refresh();
        $biz->refresh();
        $order->refresh();

        $this->assertTrue($biz->isUnlocked());
        $this->assertNotNull($order->qr_card_id);
        $this->assertNotNull($biz->activeQrCard);
        $this->assertSame(0, $customer->digital_qr_quota);
    }

    public function test_admin_can_crud_sales_plans_and_changes_reflect_immediately(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Settings')
                ->has('plans', 3)
            );

        // Create a 4th custom package
        $this->actingAs($admin)
            ->post(route('admin.settings.plans.store'), [
                'code' => 'franchise_pack',
                'name' => 'Paket 4 — Franchise 10 Outlet',
                'badge' => 'Franchise',
                'price' => 150000,
                'quota' => 10,
                'fulfillment_type' => 'physical_nfc',
                'is_highlighted' => false,
                'description' => 'Untuk pemilik franchise banyak cabang.',
                'features_text' => "1x Stand Akrilik + NFC\n9x Barcode PDF Tambahan",
                'cta_label' => 'Pilih Paket Franchise',
                'sort_order' => 4,
                'is_active' => true,
            ])
            ->assertRedirect(route('admin.settings.index'));

        $created = SalesPlan::query()->where('code', 'franchise_pack')->firstOrFail();
        $this->assertSame(150000, $created->price);
        $this->assertSame(10, $created->quota);
        $this->assertCount(2, $created->features);

        // Immediately visible in PaymentService and on landing page
        $plans = app(PaymentService::class)->plans();
        $this->assertCount(4, $plans);
        $this->assertSame(150000, $plans['franchise_pack']['price']);
        $this->assertSame(9, $plans['franchise_pack']['extra_digital_quota']);

        // Update price & quota
        $this->actingAs($admin)
            ->put(route('admin.settings.plans.update', $created), [
                'name' => 'Paket 4 — Franchise Pro',
                'badge' => 'Best Value',
                'price' => 125000,
                'quota' => 12,
                'fulfillment_type' => 'physical_nfc',
                'is_highlighted' => false,
                'description' => 'Updated description',
                'features_text' => "1x Stand Akrilik + NFC\n11x Barcode PDF",
                'cta_label' => 'Pesan Franchise',
                'sort_order' => 4,
                'is_active' => true,
            ])
            ->assertRedirect(route('admin.settings.index'));

        $this->assertSame(125000, app(PaymentService::class)->plans()['franchise_pack']['price']);

        // Delete unused plan succeeds
        $this->actingAs($admin)
            ->delete(route('admin.settings.plans.destroy', $created))
            ->assertRedirect(route('admin.settings.index'));

        $this->assertDatabaseMissing('sales_plans', ['code' => 'franchise_pack']);
        $this->assertCount(3, app(PaymentService::class)->plans());

        // Plan with existing order cannot be deleted
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $digitalPlan = SalesPlan::query()->where('code', 'digital_pdf')->firstOrFail();
        Order::create([
            'order_number' => 'KK-TEST-LOCK-01',
            'user_id' => $customer->id,
            'channel' => Order::CHANNEL_WEB_SELF_SERVICE,
            'plan_code' => 'digital_pdf',
            'amount' => 20000,
            'status' => Order::STATUS_PENDING,
            'fulfillment_type' => Order::FULFILLMENT_TYPE_DIGITAL,
            'quota_granted' => 5,
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.settings.plans.destroy', $digitalPlan))
            ->assertRedirect(route('admin.settings.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('sales_plans', ['code' => 'digital_pdf']);
    }

    public function test_admin_can_update_site_and_payment_settings_without_code(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), [
                'web_paywall_enabled' => true,
                'require_activation_pin' => false,
                'payment_driver' => 'manual',
                'bank_name' => 'Bank Mandiri',
                'bank_account' => '1370012345678',
                'bank_holder' => 'PT Keluh Kesah Digital',
                'whatsapp_admin' => '6281122334455',
                'default_door_to_door_price' => 35000,
                'default_marketplace_price' => 40000,
                'brand_name' => 'Keluh Kesah Studio',
                'hero_badge' => 'Trusted by 500+ UMKM',
                'hero_title' => 'Rating Bintang 5',
                'hero_highlight' => 'Otomatis',
                'pricing_title' => 'Pilih Paket Terbaik Anda',
            ])
            ->assertRedirect(route('admin.settings.index'))
            ->assertSessionHas('success');

        $siteConfig = app(SiteConfigService::class);
        $this->assertFalse($siteConfig->requireActivationPin());
        $this->assertSame('Bank Mandiri', $siteConfig->manualPaymentInfo()['bank_name']);
        $this->assertSame('1370012345678', $siteConfig->manualPaymentInfo()['account_number']);
        $this->assertSame('PT Keluh Kesah Digital', $siteConfig->manualPaymentInfo()['account_holder']);
        $this->assertSame('6281122334455', $siteConfig->manualPaymentInfo()['whatsapp_admin']);
        $this->assertSame(35000, $siteConfig->defaultDoorToDoorPrice());

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('site.brand_name', 'Keluh Kesah Studio')
                ->where('site.hero_badge', 'Trusted by 500+ UMKM')
                ->where('site.pricing_title', 'Pilih Paket Terbaik Anda')
            );

        // Switching to doku without credentials is rejected safely
        config([
            'sales.payment.doku.client_id' => null,
            'sales.payment.doku.secret_key' => null,
        ]);
        $this->actingAs($admin)
            ->put(route('admin.settings.update'), [
                'payment_driver' => 'doku',
            ])
            ->assertRedirect(route('admin.settings.index'))
            ->assertSessionHas('error');

        $this->assertSame('manual', $siteConfig->paymentDriver());
    }

    public function test_non_admin_users_cannot_access_admin_settings(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $sales = User::factory()->create(['role' => User::ROLE_SALES]);
        $plan = SalesPlan::query()->where('code', 'digital_pdf')->firstOrFail();

        foreach ([$customer, $sales] as $user) {
            $this->actingAs($user)->get(route('admin.settings.index'))->assertForbidden();
            $this->actingAs($user)->put(route('admin.settings.update'), ['brand_name' => 'Hacked'])->assertForbidden();
            $this->actingAs($user)->post(route('admin.settings.plans.store'), [
                'name' => 'Fake',
                'price' => 1000,
                'quota' => 1,
                'fulfillment_type' => 'digital',
            ])->assertForbidden();
            $this->actingAs($user)->put(route('admin.settings.plans.update', $plan), [
                'name' => 'Fake',
                'price' => 1000,
                'quota' => 1,
                'fulfillment_type' => 'digital',
            ])->assertForbidden();
            $this->actingAs($user)->delete(route('admin.settings.plans.destroy', $plan))->assertForbidden();
        }
    }
}
