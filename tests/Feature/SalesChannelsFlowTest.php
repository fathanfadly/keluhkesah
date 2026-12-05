<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Order;
use App\Models\QrCard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesChannelsFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_channel_1_door_to_door_smart_qr_batch_and_one_minute_activation_flow(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        // 1. Admin generates a batch of 3 pre-printed Smart QR cards
        $this->actingAs($admin)
            ->post(route('admin.qr-cards.batches.store'), [
                'batch_name' => 'BATCH-D2D-01',
                'quantity' => 3,
                'notes' => 'Batch sales lapangan',
            ])
            ->assertRedirect(route('admin.qr-cards.index', ['batch' => 'BATCH-D2D-01']));

        $this->assertSame(3, QrCard::count());
        $card = QrCard::firstOrFail();
        $this->assertSame(QrCard::STATUS_UNCLAIMED, $card->status);

        // Admin can fetch scannable SVG barcode directly
        $this->actingAs($admin)
            ->get(route('admin.qr-cards.svg', $card))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml; charset=UTF-8');

        // Logout admin so we test real counter scan by store owner / guest
        $this->post('/logout');

        // 2. Scanning /q/{code} while unclaimed redirects directly to /activate/{code}
        $this->get("/q/{$card->code}")
            ->assertRedirect(route('qr-card.activate.show', $card->code));

        // 3. Default Door-to-Door flow activates immediately on scan without PIN friction
        $this->post(route('qr-card.activate.store', $card->code), [
            'business_name' => 'Bakso Malang Cak Man',
            'category' => 'Cafe & Restoran',
            'google_review_url' => 'https://g.page/r/bakso-cak-man/review',
            'customer_name' => 'Cak Man',
            'customer_phone' => '081299998888',
        ])->assertRedirect(route('qr-card.activate.success', $card->code));

        $card->refresh();
        $this->assertSame(QrCard::STATUS_ACTIVE, $card->status);
        $this->assertNotNull($card->business_id);
        $this->assertSame(Business::CHANNEL_DOOR_TO_DOOR, $card->business->acquisition_channel);
        $this->assertTrue($card->business->isUnlocked());

        // 4. Scanning the exact same /q/{code} now renders the active public review page & tracks scan!
        $scanResponse = $this->get("/q/{$card->code}");
        $scanResponse->assertStatus(200);
        $this->assertSame(1, $card->business->fresh()->scans_count);
    }

    public function test_optional_activation_pin_enforcement_when_enabled(): void
    {
        config(['sales.require_activation_pin' => true]);

        $card = QrCard::create([
            'batch_name' => 'BATCH-PIN-01',
            'code' => QrCard::generateUniqueCode(),
            'activation_pin' => '654321',
            'status' => QrCard::STATUS_UNCLAIMED,
        ]);

        // Submitting wrong PIN is rejected when PIN enforcement is turned on
        $this->from(route('qr-card.activate.show', $card->code))
            ->post(route('qr-card.activate.store', $card->code), [
                'activation_pin' => '000000',
                'business_name' => 'Kopi Pin',
                'category' => 'Cafe & Restoran',
                'google_review_url' => 'https://g.page/r/kopi-pin/review',
                'customer_name' => 'Pak Pin',
                'customer_phone' => '081200001111',
            ])
            ->assertRedirect(route('qr-card.activate.show', $card->code))
            ->assertSessionHasErrors('activation_pin');

        // Valid PIN activates successfully
        $this->post(route('qr-card.activate.store', $card->code), [
            'activation_pin' => '654321',
            'business_name' => 'Kopi Pin',
            'category' => 'Cafe & Restoran',
            'google_review_url' => 'https://g.page/r/kopi-pin/review',
            'customer_name' => 'Pak Pin',
            'customer_phone' => '081200001111',
        ])->assertRedirect(route('qr-card.activate.success', $card->code));

        $this->assertSame(QrCard::STATUS_ACTIVE, $card->fresh()->status);
    }

    public function test_admin_and_customer_pages_and_login_redirects_are_separated(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'password' => bcrypt('password123'),
        ]);
        $customer = User::factory()->create([
            'role' => User::ROLE_CUSTOMER,
            'password' => bcrypt('password123'),
        ]);
        $customer->issueClaimToken(30);

        $business = Business::create([
            'user_id' => $customer->id,
            'name' => 'Warung Kopi Tes',
            'slug' => 'warung-kopi-tes',
            'category' => Business::CATEGORIES[0],
            'google_review_url' => 'https://g.page/r/warung-kopi-tes/review',
            'brand_color' => '#0F766E',
            'redirect_mode' => 'landing',
            'acquisition_channel' => Business::CHANNEL_DOOR_TO_DOOR,
            'payment_status' => Business::PAYMENT_PAID,
            'is_active' => true,
        ]);

        $card = QrCard::create([
            'batch_name' => 'BATCH-TEST-01',
            'code' => QrCard::generateUniqueCode(),
            'activation_pin' => '123456',
            'status' => QrCard::STATUS_ACTIVE,
            'business_id' => $business->id,
            'activated_at' => now(),
        ]);

        Order::create([
            'order_number' => Order::generateOrderNumber(),
            'user_id' => $customer->id,
            'business_id' => $business->id,
            'qr_card_id' => $card->id,
            'channel' => Order::CHANNEL_DOOR_TO_DOOR,
            'plan_code' => 'door_to_door',
            'amount' => 150000,
            'status' => Order::STATUS_PAID,
            'paid_at' => now(),
        ]);

        // Admin login goes straight to /admin (monitoring dashboard)
        $this->post('/login', [
            'email' => $admin->email,
            'password' => 'password123',
        ])->assertRedirect(route('admin.dashboard'));

        // Admin can open all 4 dedicated admin sections + admin business detail/edit with populated data
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($admin)->get(route('admin.businesses.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.businesses.qr', $business))->assertOk();
        $this->actingAs($admin)->get(route('admin.businesses.edit', $business))->assertOk();
        $this->actingAs($admin)->get(route('admin.sales.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.qr-cards.index'))->assertOk();

        // Admin hitting customer pages is automatically kept inside Admin panel
        $this->actingAs($admin)->get(route('dashboard'))->assertRedirect(route('admin.dashboard'));
        $this->actingAs($admin)->get(route('businesses.index'))->assertRedirect(route('admin.businesses.index'));
        $this->actingAs($admin)->get(route('businesses.create'))->assertRedirect(route('admin.businesses.index'));
        $this->actingAs($admin)->get(route('reviews.index'))->assertRedirect(route('admin.businesses.index'));
        $this->actingAs($admin)->get(route('businesses.qr', $business))->assertRedirect(route('admin.businesses.qr', $business));
        $this->actingAs($admin)->get(route('businesses.edit', $business))->assertRedirect(route('admin.businesses.edit', $business));

        $this->post('/logout');

        // Customer login goes to customer dashboard (/dashboard)
        $this->post('/login', [
            'email' => $customer->email,
            'password' => 'password123',
        ])->assertRedirect(route('dashboard'));

        // Customer is blocked from all admin pages
        $this->actingAs($customer)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.businesses.index'))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.businesses.qr', $business))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.businesses.edit', $business))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.sales.index'))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.qr-cards.index'))->assertForbidden();
    }

    public function test_channel_2_marketplace_order_provisions_business_and_magic_claim_account(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $stockCard = QrCard::create([
            'batch_name' => 'BATCH-SHOPEE',
            'code' => QrCard::generateUniqueCode(),
            'activation_pin' => '123456',
            'status' => QrCard::STATUS_UNCLAIMED,
        ]);

        // Regular customers cannot open /admin
        $regularUser = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $this->actingAs($regularUser)->get('/admin')->assertForbidden();

        // Admin inputs Shopee order and binds stock Smart QR card
        $this->actingAs($admin)
            ->post(route('admin.marketplace.store'), [
                'marketplace_platform' => 'shopee',
                'external_ref' => 'SHP-20261203-991',
                'amount' => 99000,
                'customer_name' => 'Siti Buyer Shopee',
                'customer_phone' => '081377776666',
                'customer_email' => '',
                'business_name' => 'Seblak Teh Siti',
                'category' => 'Cafe & Restoran',
                'google_review_url' => 'https://g.page/r/seblak-teh-siti/review',
                'brand_color' => '#E11D48',
                'redirect_mode' => 'landing',
                'qr_card_id' => $stockCard->id,
            ])
            ->assertRedirect(route('admin.dashboard'));

        $business = Business::query()->where('name', 'Seblak Teh Siti')->firstOrFail();
        $buyer = $business->user;

        $this->assertTrue($business->isUnlocked());
        $this->assertSame(Business::CHANNEL_MARKETPLACE, $business->acquisition_channel);
        $this->assertNotNull($buyer->claim_token);
        $this->assertSame(QrCard::STATUS_ACTIVE, $stockCard->fresh()->status);

        // Buyer opens magic claim link on their phone, sets email + password, and lands in dashboard
        $this->post('/logout');
        $token = $buyer->claim_token;

        $this->get(route('account.claim.show', $token))->assertStatus(200);

        $this->post(route('account.claim.store', $token), [
            'name' => 'Siti Pemilik Seblak',
            'email' => 'siti@seblak.id',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($buyer->fresh());
        $this->assertSame('siti@seblak.id', $buyer->fresh()->email);
        $this->assertNull($buyer->fresh()->claim_token);
    }

    public function test_channel_3_web_self_service_paywall_and_signed_payment_webhook_unlock(): void
    {
        config([
            'sales.web_paywall_enabled' => true,
            'sales.payment.webhook_secret' => 'super-secret-webhook-key',
        ]);

        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);

        $this->actingAs($customer)->post(route('businesses.store'), [
            'name' => 'Laundry Kiloan Bersih',
            'category' => Business::CATEGORIES[0],
            'google_place_id' => 'ChIJN1t_tDeuEmsRUsoyG83frY4',
            'brand_color' => '#1D4ED8',
            'redirect_mode' => 'landing',
        ]);

        $business = Business::query()->where('name', 'Laundry Kiloan Bersih')->firstOrFail();
        $this->assertFalse($business->isUnlocked());

        // Public scan without preview is inactive before payment
        $publicBefore = $this->get('/r/'.$business->slug);
        $publicBefore->assertStatus(200);
        $this->assertSame(0, $business->fresh()->scans_count);

        // Customer creates order for Acrylic + NFC stand
        $this->actingAs($customer)
            ->post(route('businesses.checkout', $business), [
                'plan_code' => 'acrylic_nfc',
                'shipping_name' => 'Budi Laundry',
                'shipping_phone' => '081234567890',
                'shipping_address' => 'Jl. Sudirman No. 45, RT 02/RW 05',
                'shipping_city' => 'Jakarta Selatan',
                'shipping_postal_code' => '12190',
            ])
            ->assertRedirect(route('businesses.qr', $business));

        $order = Order::query()->where('business_id', $business->id)->firstOrFail();
        $this->assertSame(Order::STATUS_PENDING, $order->status);

        // Unsigned webhook is rejected with 401
        $payload = [
            'order_id' => $order->order_number,
            'status' => 'paid',
            'payment_type' => 'qris',
            'transaction_id' => 'TX-9001',
        ];
        $this->postJson(route('webhooks.payment'), $payload)->assertStatus(401);

        // Valid HMAC-signed webhook unlocks business & marks order paid automatically
        $rawJson = json_encode($payload);
        $signature = hash_hmac('sha256', $rawJson, 'super-secret-webhook-key');

        $this->call(
            'POST',
            route('webhooks.payment'),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_WEBHOOK_SIGNATURE' => $signature,
            ],
            $rawJson,
        )->assertOk()->assertJson(['unlocked' => true]);

        $business->refresh();
        $order->refresh();

        $this->assertSame(Order::STATUS_PAID, $order->status);
        $this->assertTrue($business->isUnlocked());
        $this->assertTrue($business->is_active);

        // Customer can now download SVG QR and public scans count normally
        $this->actingAs($customer)
            ->get(route('businesses.qr.download', ['business' => $business, 'format' => 'svg']))
            ->assertOk();

        $this->get('/r/'.$business->slug)->assertOk();
        $this->assertSame(1, $business->fresh()->scans_count);
    }
}
