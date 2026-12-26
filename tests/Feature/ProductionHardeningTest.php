<?php

namespace Tests\Feature;

use App\Jobs\AnalyzeBusinessReviewsJob;
use App\Jobs\SyncGoogleReviewsJob;
use App\Models\Business;
use App\Models\GoogleReview;
use App\Models\Order;
use App\Models\QrCard;
use App\Models\ReviewFeedback;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Services\ComplaintInsightService;
use App\Services\GoogleReviewSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductionHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_and_smart_qr_activation_and_public_feedback_are_rate_limited(): void
    {
        $user = User::factory()->create([
            'password' => bcrypt('correct-password'),
        ]);

        // 5 failed login attempts allowed, 6th gets throttled (429)
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email' => $user->email,
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('email');
        }

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertStatus(429);

        // Smart QR activation PIN brute-force protection: 6/min per code+IP
        config(['sales.require_activation_pin' => true]);
        $card = QrCard::create([
            'batch_name' => 'BATCH-RL-01',
            'code' => 'KK-RL0001',
            'activation_pin' => '999888',
            'status' => QrCard::STATUS_UNCLAIMED,
        ]);

        for ($i = 0; $i < 6; $i++) {
            $this->post(route('qr-card.activate.store', $card->code), [
                'activation_pin' => '00000'.$i,
                'business_name' => 'Toko Test',
                'category' => 'Cafe & Restoran',
                'google_review_url' => 'https://g.page/r/test/review',
                'customer_name' => 'Budi',
            ])->assertSessionHasErrors('activation_pin');
        }

        $this->post(route('qr-card.activate.store', $card->code), [
            'activation_pin' => '999888',
            'business_name' => 'Toko Test',
            'category' => 'Cafe & Restoran',
            'google_review_url' => 'https://g.page/r/test/review',
            'customer_name' => 'Budi',
        ])->assertStatus(429);

        // Public feedback write rate limit: 15/min per slug+IP
        $business = $user->businesses()->create([
            'name' => 'Cafe Rate Limit',
            'slug' => 'cafe-rate-limit',
            'category' => 'Cafe & Restoran',
            'google_review_url' => 'https://g.page/r/cafe-rl/review',
            'brand_color' => '#0F766E',
            'redirect_mode' => 'landing',
            'is_active' => true,
            'payment_status' => Business::PAYMENT_PAID,
        ]);

        for ($i = 0; $i < 15; $i++) {
            $this->postJson(route('public.review.feedback', $business->slug), [
                'rating' => 5,
                'comment' => 'Mantap '.$i,
            ])->assertOk();
        }

        $this->postJson(route('public.review.feedback', $business->slug), [
            'rating' => 5,
            'comment' => 'Spam 16',
        ])->assertStatus(429);
    }

    public function test_password_reset_flow_sends_notification_and_resets_password_but_ignores_demo_users(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'owner@example.com',
            'password' => bcrypt('old-password-123'),
        ]);
        $user->issueClaimToken(30);

        $demoUser = User::factory()->create([
            'email' => 'demo-abc@demo.keluhkesah.internal',
            'is_demo' => true,
        ]);

        $this->get(route('password.request'))->assertOk();

        // Demo user never receives reset email
        $this->post(route('password.email'), ['email' => $demoUser->email])
            ->assertRedirect()
            ->assertSessionHas('success');
        Notification::assertNothingSent();

        // Real user receives ResetPasswordNotification
        $this->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect()
            ->assertSessionHas('success');

        $capturedToken = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use (&$capturedToken): bool {
            $capturedToken = $notification->token;

            return $capturedToken !== '';
        });

        $this->assertNotNull($capturedToken);

        $this->get(route('password.reset', ['token' => $capturedToken, 'email' => $user->email]))
            ->assertOk();

        // Invalid token is rejected
        $this->post(route('password.update'), [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'new-password-456',
            'password_confirmation' => 'new-password-456',
        ])->assertSessionHasErrors('email');

        // Valid token resets password and clears stale claim token
        $this->post(route('password.update'), [
            'token' => $capturedToken,
            'email' => $user->email,
            'password' => 'new-password-456',
            'password_confirmation' => 'new-password-456',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue(Hash::check('new-password-456', $user->password));
        $this->assertNull($user->claim_token);
        $this->assertFalse(Password::tokenExists($user, $capturedToken));
    }

    public function test_account_profile_and_password_update_with_demo_guard(): void
    {
        $user = User::factory()->create([
            'name' => 'Budi Lama',
            'email' => 'budi@example.com',
            'phone' => '081200000001',
            'password' => bcrypt('secret1234'),
        ]);

        $other = User::factory()->create(['email' => 'other@example.com']);

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk();

        // Duplicate email rejected
        $this->actingAs($user)
            ->put(route('profile.update'), [
                'name' => 'Budi Baru',
                'email' => $other->email,
                'phone' => '081299998888',
            ])
            ->assertSessionHasErrors('email');

        // Valid profile update succeeds
        $this->actingAs($user)
            ->put(route('profile.update'), [
                'name' => 'Budi Baru',
                'email' => 'budi.baru@example.com',
                'phone' => '0812-9999-8888',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertSame('Budi Baru', $user->name);
        $this->assertSame('budi.baru@example.com', $user->email);
        $this->assertSame('0812-9999-8888', $user->phone);

        // Wrong current password rejected
        $this->actingAs($user)
            ->put(route('profile.password.update'), [
                'current_password' => 'wrong-pass',
                'password' => 'brandnewpass1',
                'password_confirmation' => 'brandnewpass1',
            ])
            ->assertSessionHasErrors('current_password');

        // Valid password change succeeds
        $this->actingAs($user)
            ->put(route('profile.password.update'), [
                'current_password' => 'secret1234',
                'password' => 'brandnewpass1',
                'password_confirmation' => 'brandnewpass1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue(Hash::check('brandnewpass1', $user->fresh()->password));

        // Demo user cannot edit profile or password
        $demo = User::factory()->create(['is_demo' => true]);
        $this->actingAs($demo)
            ->put(route('profile.update'), [
                'name' => 'Hacked Demo',
                'email' => 'hacked@example.com',
            ])
            ->assertSessionHas('error');

        $this->assertNotSame('Hacked Demo', $demo->fresh()->name);
    }

    public function test_manual_payment_proof_image_upload_is_private_and_authorized(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $intruder = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $business = $owner->businesses()->create([
            'name' => 'Kopi Bukti Transfer',
            'slug' => 'kopi-bukti-transfer',
            'category' => 'Cafe & Restoran',
            'google_review_url' => 'https://g.page/r/kopi-bukti/review',
            'brand_color' => '#0F766E',
            'redirect_mode' => 'landing',
            'is_active' => false,
            'payment_status' => Business::PAYMENT_UNPAID,
        ]);

        $order = Order::create([
            'order_number' => Order::generateOrderNumber(),
            'user_id' => $owner->id,
            'business_id' => $business->id,
            'channel' => Order::CHANNEL_WEB_SELF_SERVICE,
            'plan_code' => 'digital_pdf',
            'amount' => 49000,
            'status' => Order::STATUS_PENDING,
            'payment_method' => 'manual_transfer',
        ]);

        // Non-image rejected
        $this->actingAs($owner)
            ->post(route('orders.confirm-manual', $order), [
                'payment_proof' => UploadedFile::fake()->create('malware.pdf', 100, 'application/pdf'),
            ])
            ->assertSessionHasErrors('payment_proof');

        // Image-only upload succeeds and saves privately to local disk
        $image = UploadedFile::fake()->image('struk-bca.png', 600, 800);

        $this->actingAs($owner)
            ->post(route('orders.confirm-manual', $order), [
                'payment_proof_note' => 'BCA a.n. Budi 14:00',
                'payment_proof' => $image,
            ])
            ->assertRedirect(route('businesses.qr', $business->id))
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame(Order::STATUS_WAITING_VERIFICATION, $order->status);
        $this->assertNotNull($order->payment_proof_path);
        Storage::disk('local')->assertExists($order->payment_proof_path);

        // Owner & Admin can view proof; unrelated customer gets 403
        $this->actingAs($owner)->get(route('orders.payment-proof', $order))->assertOk();
        $this->actingAs($admin)->get(route('orders.payment-proof', $order))->assertOk();
        $this->actingAs($intruder)->get(route('orders.payment-proof', $order))->assertForbidden();
    }

    public function test_review_sync_and_analysis_dispatch_queue_jobs_when_async_queue_is_enabled(): void
    {
        Queue::fake();
        config()->set('queue.default', 'database');

        $owner = User::factory()->create();
        $other = User::factory()->create();
        $business = $owner->businesses()->create([
            'name' => 'Resto Queue Test',
            'slug' => 'resto-queue-test',
            'category' => 'Cafe & Restoran',
            'google_place_id' => 'ChIJQueueTest123',
            'brand_color' => '#0F766E',
            'redirect_mode' => 'landing',
            'is_active' => true,
            'payment_status' => Business::PAYMENT_PAID,
        ]);

        // Sync dispatches SyncGoogleReviewsJob & marks queued
        $this->actingAs($owner)
            ->post(route('businesses.reviews.sync', $business), [
                'provider' => 'google_places',
                'auto_analyze' => true,
            ])
            ->assertRedirect(route('reviews.index', ['business' => $business->id]))
            ->assertSessionHas('success');

        Queue::assertPushed(SyncGoogleReviewsJob::class, fn (SyncGoogleReviewsJob $job): bool => $job->businessId === $business->id && $job->provider === 'google_places' && $job->autoAnalyze === true);
        $this->assertSame(Business::JOB_QUEUED, $business->fresh()->google_sync_status);

        // Analyze dispatches AnalyzeBusinessReviewsJob & marks queued
        $this->actingAs($owner)
            ->post(route('businesses.reviews.analyze', $business), [
                'engine' => 'local',
            ])
            ->assertRedirect(route('reviews.index', ['business' => $business->id]))
            ->assertSessionHas('success');

        Queue::assertPushed(AnalyzeBusinessReviewsJob::class, fn (AnalyzeBusinessReviewsJob $job): bool => $job->businessId === $business->id && $job->engine === 'local');
        $this->assertSame(Business::JOB_QUEUED, $business->fresh()->ai_analysis_status);

        // Status JSON endpoint works for owner & blocks others
        $this->actingAs($owner)
            ->getJson(route('businesses.reviews.status', $business))
            ->assertOk()
            ->assertJson([
                'business_id' => $business->id,
                'google_sync_status' => Business::JOB_QUEUED,
                'ai_analysis_status' => Business::JOB_QUEUED,
            ]);

        $this->actingAs($other)
            ->getJson(route('businesses.reviews.status', $business))
            ->assertForbidden();

        // Executing jobs directly processes reviews & insights and resets status to idle
        config()->set('services.google_reviews.google_places_key', 'fake-places-key');
        config()->set('services.ai_insights.gemini_key', null);
        config()->set('services.ai_insights.openai_key', null);

        Http::fake([
            'https://places.googleapis.com/v1/places/*' => Http::response([
                'id' => 'ChIJQueueTest123',
                'rating' => 4.6,
                'userRatingCount' => 25,
                'reviews' => [
                    [
                        'name' => 'places/ChIJQueueTest123/reviews/q-1',
                        'rating' => 2,
                        'text' => ['text' => 'Antrean kasir agak lama waktu makan siang.'],
                        'authorAttribution' => ['displayName' => 'Andi'],
                    ],
                ],
            ], 200),
        ]);

        (new SyncGoogleReviewsJob($business->id, 'google_places', true))->handle(
            app(GoogleReviewSyncService::class),
            app(ComplaintInsightService::class),
        );

        $business->refresh();
        $this->assertSame(Business::JOB_IDLE, $business->google_sync_status);
        $this->assertSame(Business::JOB_IDLE, $business->ai_analysis_status);
        $this->assertDatabaseCount('google_reviews', 1);
        $this->assertDatabaseCount('review_insights', 1);
    }

    public function test_admin_sales_and_reviews_support_server_side_pagination_and_accurate_aggregates(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $owner = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $business = $owner->businesses()->create([
            'name' => 'Kopi Paginasi',
            'slug' => 'kopi-paginasi',
            'category' => 'Cafe & Restoran',
            'google_review_url' => 'https://g.page/r/kopi-pag/review',
            'brand_color' => '#0F766E',
            'redirect_mode' => 'landing',
            'is_active' => true,
            'payment_status' => Business::PAYMENT_PAID,
        ]);

        // Create 25 orders to verify 20/page pagination in Admin Sales
        for ($i = 1; $i <= 25; $i++) {
            Order::create([
                'order_number' => sprintf('INV-20261225-%06d', $i),
                'user_id' => $owner->id,
                'business_id' => $business->id,
                'channel' => Order::CHANNEL_WEB_SELF_SERVICE,
                'plan_code' => 'digital_pdf',
                'amount' => 49000,
                'status' => Order::STATUS_PAID,
                'paid_at' => now()->subMinutes($i),
            ]);
        }

        $page1 = $this->actingAs($admin)->get(route('admin.sales.index'));
        $page1->assertOk();
        $props1 = $page1->viewData('page')['props'];
        $this->assertCount(20, $props1['orders']['data']);
        $this->assertSame(25, $props1['orders']['total']);
        $this->assertSame(2, $props1['orders']['last_page']);

        $page2 = $this->actingAs($admin)->get(route('admin.sales.index', ['page' => 2]));
        $page2->assertOk();
        $props2 = $page2->viewData('page')['props'];
        $this->assertCount(5, $props2['orders']['data']);
        $this->assertSame(2, $props2['orders']['current_page']);

        // Create 18 reviews (12 Google 5-star + 6 Internal 2-star) to verify full aggregates & 15/page pagination
        for ($i = 1; $i <= 12; $i++) {
            GoogleReview::create([
                'business_id' => $business->id,
                'external_id' => 'ext-pag-'.$i,
                'source' => 'manual',
                'author_name' => 'Google User '.$i,
                'rating' => 5,
                'comment' => 'Kopi mantap sekali '.$i,
                'published_at' => now()->subHours($i),
            ]);
        }

        for ($i = 1; $i <= 6; $i++) {
            ReviewFeedback::create([
                'business_id' => $business->id,
                'reviewer_name' => 'Scan User '.$i,
                'rating' => 2,
                'comment' => 'Parkir penuh banget '.$i,
                'redirected_to_google' => false,
            ]);
        }

        $revPage1 = $this->actingAs($owner)->get(route('reviews.index', ['business' => $business->id]));
        $revPage1->assertOk();
        $revProps1 = $revPage1->viewData('page')['props'];
        $this->assertSame(18, $revProps1['stats']['total_stored_reviews']);
        $this->assertSame(6, $revProps1['stats']['complaints_count']);
        $this->assertCount(15, $revProps1['reviews']['data']);
        $this->assertSame(2, $revProps1['reviews']['last_page']);

        // Filtering by complaints returns only the 6 low-star reviews
        $revComplaints = $this->actingAs($owner)->get(route('reviews.index', [
            'business' => $business->id,
            'tab' => 'list',
            'quick' => 'complaints',
        ]));
        $revComplaints->assertOk();
        $revComplaintProps = $revComplaints->viewData('page')['props'];
        $this->assertSame(6, $revComplaintProps['reviews']['total']);
        $this->assertCount(6, $revComplaintProps['reviews']['data']);
    }

    public function test_demo_cleanup_command_removes_only_expired_demo_users_and_their_media(): void
    {
        Storage::fake('public');

        $expiredDemo = User::factory()->create([
            'is_demo' => true,
            'demo_expires_at' => now()->subHours(2),
        ]);
        $logoPath = UploadedFile::fake()->image('demo-logo.png')->store('business-logos', 'public');
        $bgPath = UploadedFile::fake()->image('demo-bg.png')->store('business-backgrounds', 'public');

        $expiredDemo->businesses()->create([
            'name' => 'Demo Expired',
            'slug' => 'demo-expired',
            'category' => 'Cafe & Restoran',
            'brand_color' => '#0F766E',
            'logo_path' => $logoPath,
            'background_path' => $bgPath,
            'redirect_mode' => 'landing',
            'is_active' => false,
        ]);

        $activeDemo = User::factory()->create([
            'is_demo' => true,
            'demo_expires_at' => now()->addHours(12),
        ]);

        $realUser = User::factory()->create([
            'is_demo' => false,
            'demo_expires_at' => null,
        ]);

        Storage::disk('public')->assertExists($logoPath);
        Storage::disk('public')->assertExists($bgPath);

        $this->artisan('demo:cleanup')->assertSuccessful();

        $this->assertDatabaseMissing('users', ['id' => $expiredDemo->id]);
        $this->assertDatabaseHas('users', ['id' => $activeDemo->id]);
        $this->assertDatabaseHas('users', ['id' => $realUser->id]);
        Storage::disk('public')->assertMissing($logoPath);
        Storage::disk('public')->assertMissing($bgPath);
    }
}
