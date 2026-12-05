<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Order;
use App\Models\User;
use App\Services\GooglePlaceResolverService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PackagesAndGoogleMapsResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_google_place_resolver_converts_google_maps_cid_url_to_official_place_id(): void
    {
        $resolver = app(GooglePlaceResolverService::class);

        // Monas Jakarta Google Maps full URL containing 0xHEX1:0xHEX2 feature ID
        $mapsUrl = 'https://www.google.com/maps/place/National+Monument/@-6.1753924,106.824584,17z/data=!3m1!4b1!4m6!3m5!1s0x2e69f5d2e764b12d:0x3d2ad6e1e0e9bcc8!8m2!3d-6.1753924!4d106.8271528';

        $result = $resolver->resolve($mapsUrl);

        $this->assertSame('resolved', $result['mode']);
        $this->assertSame('ChIJLbFk59L1aS4RyLzp4OHWKj0', $result['place_id']);
        $this->assertSame('National Monument', $result['business_name']);
        $this->assertSame(
            'https://search.google.com/local/writereview?placeid=ChIJLbFk59L1aS4RyLzp4OHWKj0',
            $result['review_url']
        );
    }

    public function test_authenticated_user_can_resolve_google_maps_link_via_endpoint(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(route('google-maps.resolve'), [
            'input' => 'https://www.google.com/maps/place/Kopi+Senja/@-6.2,106.8,17z/data=!4m6!3m5!1s0x2e69f5d2e764b12d:0x3d2ad6e1e0e9bcc8',
        ]);

        $response->assertOk()
            ->assertJson([
                'ok' => true,
                'place_id' => 'ChIJLbFk59L1aS4RyLzp4OHWKj0',
                'business_name' => 'Kopi Senja',
            ]);

        // Also supports g.page direct review links
        $gpage = $this->actingAs($user)->postJson(route('google-maps.resolve'), [
            'input' => 'https://g.page/r/CQTestLink123/review',
        ]);

        $gpage->assertOk()
            ->assertJson([
                'ok' => true,
                'review_url' => 'https://g.page/r/CQTestLink123/review',
            ]);
    }

    public function test_paket_1_digital_pdf_grants_5_business_quota_and_auto_unlocks_next_businesses(): void
    {
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);

        // 1st business starts unpaid
        $this->actingAs($customer)->post(route('businesses.store'), [
            'name' => 'Warung Kopi Cabang 1',
            'category' => Business::CATEGORIES[0],
            'google_place_id' => 'ChIJLbFk59L1aS4RyLzp4OHWKj0',
            'brand_color' => '#065F46',
            'redirect_mode' => 'landing',
        ]);

        $biz1 = Business::query()->where('name', 'Warung Kopi Cabang 1')->firstOrFail();
        $this->assertFalse($biz1->isUnlocked());

        // Customer checks out Paket 1 (digital_pdf Rp 20.000, quota 5)
        $this->actingAs($customer)->post(route('businesses.checkout', $biz1), [
            'plan_code' => 'digital_pdf',
        ])->assertRedirect(route('businesses.qr', $biz1));

        $order = Order::query()->where('business_id', $biz1->id)->firstOrFail();
        $this->assertSame(20000, $order->amount);
        $this->assertSame(5, $order->quota_granted);
        $this->assertSame(Order::FULFILLMENT_TYPE_DIGITAL, $order->fulfillment_type);

        // Simulate payment paid -> unlocks biz1 AND grants 4 remaining quota slots (5 total - 1 used)
        $order->markAsPaid('qris', 'MID-PDF-001');

        // Idempotent replay should NOT double-credit quota
        $order->fresh()->markAsPaid('qris', 'MID-PDF-001');

        $customer->refresh();
        $biz1->refresh();
        $this->assertTrue($biz1->isUnlocked());
        $this->assertSame(4, $customer->digital_qr_quota);
        $this->assertSame(5, $customer->digital_qr_quota_total);

        // Creating 2nd business auto-consumes 1 quota -> instantly unlocked, 3 remaining
        $this->actingAs($customer)->post(route('businesses.store'), [
            'name' => 'Warung Kopi Cabang 2',
            'category' => Business::CATEGORIES[0],
            'google_place_id' => 'ChIJLbFk59L1aS4RyLzp4OHWKj0',
            'brand_color' => '#065F46',
            'redirect_mode' => 'landing',
        ]);

        $biz2 = Business::query()->where('name', 'Warung Kopi Cabang 2')->firstOrFail();
        $this->assertTrue($biz2->isUnlocked());
        $this->assertSame(3, $customer->fresh()->digital_qr_quota);

        // Customer can view printable invoice
        $this->actingAs($customer)
            ->get(route('orders.invoice', $order))
            ->assertOk();
    }

    public function test_paket_2_acrylic_nfc_requires_shipping_provisions_nfc_card_and_tracks_fulfillment(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);

        $biz = $customer->businesses()->create([
            'name' => 'Barber Nusantara',
            'slug' => 'barber-nusantara',
            'category' => 'Salon & Barbershop',
            'google_place_id' => 'ChIJLbFk59L1aS4RyLzp4OHWKj0',
            'brand_color' => '#061912',
            'redirect_mode' => 'landing',
            'is_active' => false,
            'payment_status' => Business::PAYMENT_UNPAID,
        ]);

        // Missing shipping address should fail validation
        $this->actingAs($customer)
            ->post(route('businesses.checkout', $biz), [
                'plan_code' => 'acrylic_nfc',
            ])
            ->assertSessionHasErrors(['shipping_name', 'shipping_phone', 'shipping_address', 'shipping_city']);

        // Valid shipping checkout succeeds
        $this->actingAs($customer)
            ->post(route('businesses.checkout', $biz), [
                'plan_code' => 'acrylic_nfc',
                'shipping_name' => 'Raka Barber',
                'shipping_phone' => '081299998888',
                'shipping_address' => 'Jl. Kemang Raya No. 12',
                'shipping_city' => 'Jakarta Selatan',
                'shipping_postal_code' => '12730',
                'shipping_notes' => 'Taruh di resepsionis',
            ])
            ->assertRedirect(route('businesses.qr', $biz));

        $order = Order::query()->where('business_id', $biz->id)->firstOrFail();
        $this->assertSame(45000, $order->amount);
        $this->assertTrue($order->isPhysicalNfc());
        $this->assertSame(Order::FULFILLMENT_PENDING_PRODUCTION, $order->fulfillment_status);

        // Payment completes -> unlocks business + auto-provisions permanent Smart QR/NFC card
        $order->markAsPaid('gopay', 'MID-NFC-001');
        $order->refresh();
        $biz->refresh();

        $this->assertTrue($biz->isUnlocked());
        $this->assertNotNull($order->qr_card_id);
        $this->assertNotNull($biz->activeQrCard);

        // Admin updates fulfillment to shipped + courier + tracking number
        $this->actingAs($admin)
            ->patch(route('admin.orders.fulfillment', $order), [
                'fulfillment_status' => Order::FULFILLMENT_SHIPPED,
                'shipping_courier' => 'J&T Express',
                'shipping_tracking_number' => 'JP9988776655',
            ])
            ->assertRedirect();

        $order->refresh();
        $this->assertSame(Order::FULFILLMENT_SHIPPED, $order->fulfillment_status);
        $this->assertSame('J&T Express', $order->shipping_courier);
        $this->assertSame('JP9988776655', $order->shipping_tracking_number);
        $this->assertNotNull($order->shipped_at);
    }
}
