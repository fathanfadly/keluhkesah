<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoogleReviewQrFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_renders_successfully(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('Keluh Kesah');
    }

    public function test_customer_can_register_and_create_business_with_auto_qr(): void
    {
        $registerResponse = $this->post('/register', [
            'name' => 'Andi Pemilik Cafe',
            'email' => 'andi@kopi.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $registerResponse->assertRedirect(route('businesses.create'));
        $this->assertAuthenticated();

        $createResponse = $this->post('/businesses', [
            'name' => 'Warung Kopi Nusantara',
            'category' => 'Cafe & Restoran',
            'address' => 'Jl. Sudirman No. 10, Jakarta',
            'phone' => '08123456789',
            'google_place_id' => 'ChIJN1t_tDeuEmsRUsoyG83frY4',
            'google_review_url' => '',
            'welcome_message' => 'Terima kasih sudah mampir!',
            'brand_color' => '#0F766E',
            'redirect_mode' => 'landing',
            'is_active' => true,
        ]);

        $business = Business::query()->where('name', 'Warung Kopi Nusantara')->firstOrFail();

        $createResponse->assertRedirect(route('businesses.qr', $business));
        $this->assertSame('warung-kopi-nusantara', $business->slug);
        $this->assertSame(
            'https://search.google.com/local/writereview?placeid=ChIJN1t_tDeuEmsRUsoyG83frY4',
            $business->resolved_google_review_url,
        );

        // Self-service web businesses start unpaid & locked until activated
        $this->assertSame(Business::PAYMENT_UNPAID, $business->payment_status);
        $this->assertFalse($business->is_active);

        // QR stand designer page renders with preview
        $qrPage = $this->get(route('businesses.qr', $business));
        $qrPage->assertStatus(200);

        // Download is locked (403) before payment
        $this->get(route('businesses.qr.download', ['business' => $business, 'format' => 'svg']))
            ->assertForbidden();

        // Customer creates checkout invoice & completes payment via signed webhook (no testing simulation route)
        config()->set('sales.payment.webhook_secret', 'test-webhook-secret');

        $this->post(route('businesses.checkout', $business), [
            'plan_code' => 'digital_pdf',
        ])->assertRedirect(route('businesses.qr', $business));

        $order = $business->orders()->latest()->firstOrFail();
        $payload = json_encode([
            'order_number' => $order->order_number,
            'status' => 'paid',
            'payment_method' => 'midtrans_qris',
            'external_ref' => 'MID-TEST-001',
        ], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $payload, 'test-webhook-secret');

        $this->postJson(route('webhooks.payment'), json_decode($payload, true), [
            'X-Webhook-Signature' => $signature,
        ])->assertOk()->assertJson(['ok' => true, 'unlocked' => true]);

        $business->refresh();
        $this->assertTrue($business->isUnlocked());
        $this->assertTrue($business->is_active);

        // SVG download now works
        $svgDownload = $this->get(route('businesses.qr.download', ['business' => $business, 'format' => 'svg']));
        $svgDownload->assertStatus(200);
        $svgDownload->assertHeader('Content-Type', 'image/svg+xml');
        $this->assertStringContainsString('<svg', $svgDownload->getContent());

        // PNG download works when imagick is available
        if (extension_loaded('imagick')) {
            $pngDownload = $this->get(route('businesses.qr.download', ['business' => $business, 'format' => 'png']));
            $pngDownload->assertStatus(200);
            $pngDownload->assertHeader('Content-Type', 'image/png');
        }
    }

    public function test_other_users_cannot_access_or_modify_foreign_business(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $business = $owner->businesses()->create([
            'name' => 'Salon Cantik',
            'slug' => 'salon-cantik',
            'category' => 'Salon & Barbershop',
            'google_review_url' => 'https://g.page/r/test-salon/review',
            'brand_color' => '#0F766E',
            'redirect_mode' => 'landing',
            'is_active' => true,
        ]);

        $this->actingAs($intruder)
            ->get(route('businesses.qr', $business))
            ->assertForbidden();

        $this->actingAs($intruder)
            ->delete(route('businesses.destroy', $business))
            ->assertForbidden();
    }

    public function test_public_qr_scan_records_scan_feedback_and_google_click(): void
    {
        $owner = User::factory()->create();
        $business = $owner->businesses()->create([
            'name' => 'Klinik Sehat Sentosa',
            'slug' => 'klinik-sehat-sentosa',
            'category' => 'Klinik & Kesehatan',
            'google_review_url' => 'https://g.page/r/klinik-sehat/review',
            'brand_color' => '#1D4ED8',
            'redirect_mode' => 'landing',
            'is_active' => true,
        ]);

        // Owner preview mode must NOT increment scan count
        $this->actingAs($owner)
            ->get('/r/klinik-sehat-sentosa?preview=1')
            ->assertStatus(200);
        $this->assertSame(0, $business->fresh()->scans_count);
        auth()->logout();

        // Real scan increments scan count and creates QrScan record
        $this->get('/r/klinik-sehat-sentosa')->assertStatus(200);
        $business->refresh();
        $this->assertSame(1, $business->scans_count);
        $this->assertDatabaseCount('qr_scans', 1);

        $scan = $business->qrScans()->firstOrFail();

        // Submit feedback + redirect to Google
        $feedbackResponse = $this->postJson('/r/klinik-sehat-sentosa/feedback', [
            'rating' => 5,
            'reviewer_name' => 'Siti',
            'comment' => 'Dokter sangat ramah dan cepat.',
            'scan_id' => $scan->id,
            'redirect_to_google' => true,
            'is_preview' => false,
        ]);

        $feedbackResponse->assertStatus(200)
            ->assertJson([
                'ok' => true,
                'google_review_url' => 'https://g.page/r/klinik-sehat/review',
            ]);

        $business->refresh();
        $scan->refresh();

        $this->assertSame(1, $business->google_clicks_count);
        $this->assertTrue($scan->clicked_google);
        $this->assertDatabaseHas('review_feedbacks', [
            'business_id' => $business->id,
            'reviewer_name' => 'Siti',
            'rating' => 5,
            'redirected_to_google' => true,
        ]);
    }

    public function test_direct_redirect_mode_immediately_forwards_to_google_review(): void
    {
        $owner = User::factory()->create();
        $business = $owner->businesses()->create([
            'name' => 'Bengkel Jaya Motor',
            'slug' => 'bengkel-jaya-motor',
            'category' => 'Bengkel & Otomotif',
            'google_place_id' => 'ChIJDirect123',
            'brand_color' => '#1C1917',
            'redirect_mode' => 'direct',
            'is_active' => true,
        ]);

        $response = $this->get('/r/bengkel-jaya-motor');

        $response->assertRedirect('https://search.google.com/local/writereview?placeid=ChIJDirect123');
        $business->refresh();
        $this->assertSame(1, $business->scans_count);
        $this->assertSame(1, $business->google_clicks_count);
    }

    public function test_dashboard_loads_postgresql_analytics_without_errors(): void
    {
        $owner = User::factory()->create();
        $owner->businesses()->create([
            'name' => 'Toko Roti Enak',
            'slug' => 'toko-roti-enak',
            'category' => 'Cafe & Restoran',
            'google_review_url' => 'https://g.page/r/roti/review',
            'brand_color' => '#B45309',
            'redirect_mode' => 'landing',
            'is_active' => true,
        ]);

        $this->actingAs($owner)
            ->get('/dashboard')
            ->assertStatus(200);
    }
}
