<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Order;
use App\Models\User;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class DemoIsolationAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_visitors_get_completely_isolated_demo_accounts(): void
    {
        // Visitor A starts a demo session
        $this->post(route('demo.start'))
            ->assertRedirect(route('dashboard'));

        /** @var User $demoA */
        $demoA = auth()->user();
        $this->assertNotNull($demoA);
        $this->assertTrue($demoA->isDemo());
        $this->assertFalse($demoA->isAdmin());
        $this->assertFalse($demoA->isStaff());
        $this->assertSame(User::ROLE_CUSTOMER, $demoA->role);
        $this->assertSame(1, $demoA->businesses()->count());
        $businessA = $demoA->businesses()->firstOrFail();

        // Simulate a separate visitor B (logout without destroying A by switching auth guard state cleanly)
        auth()->logout();
        $demoA->refresh();

        // Re-create A cleanly via separate start to verify two active demo users remain isolated
        $this->post(route('demo.start'))
            ->assertRedirect(route('dashboard'));
        /** @var User $demoB */
        $demoB = auth()->user();
        $businessB = $demoB->businesses()->firstOrFail();

        // Ensure A is still in DB (not deleted by B) and completely separate
        $this->assertNotSame($demoA->id, $demoB->id);
        $this->assertNotSame($demoA->email, $demoB->email);
        $this->assertNotSame($businessA->id, $businessB->id);
        $this->assertNotSame($businessA->slug, $businessB->slug);

        // Visitor B cannot access or edit Visitor A's demo business
        $this->actingAs($demoB)
            ->get(route('businesses.qr', $businessA))
            ->assertForbidden();

        $this->actingAs($demoB)
            ->get(route('businesses.edit', $businessA))
            ->assertForbidden();

        // Demo users cannot access Admin pages
        $this->actingAs($demoB)
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_demo_user_cannot_use_qr_download_checkout_or_share_public_link(): void
    {
        $this->post(route('demo.start'))
            ->assertRedirect(route('dashboard'));

        /** @var User $demoUser */
        $demoUser = auth()->user();
        /** @var Business $demoBusiness */
        $demoBusiness = $demoUser->businesses()->firstOrFail();

        // Even if someone tampers with business/user flags, isDemo() strictly blocks unlocking & quota
        $demoUser->forceFill(['digital_qr_quota' => 5])->save();
        $this->assertFalse($demoUser->fresh()->hasDigitalQuota());
        $this->assertFalse($demoBusiness->fresh()->isUnlocked());

        // QR page renders locked placeholder QR and masks public_review_url
        $this->actingAs($demoUser)
            ->get(route('businesses.qr', $demoBusiness))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Businesses/QrStand')
                ->where('business.is_unlocked', false)
                ->where('business.public_review_url', null)
                ->where('auth.user.is_demo', true)
            );

        // QR download is strictly forbidden (403)
        $this->actingAs($demoUser)
            ->get(route('businesses.qr.download', ['business' => $demoBusiness, 'format' => 'svg']))
            ->assertForbidden();

        // Checkout and quota activation are strictly blocked
        $this->actingAs($demoUser)
            ->post(route('businesses.checkout', $demoBusiness), ['plan_code' => 'digital_pdf'])
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame(0, Order::query()->count());

        $this->actingAs($demoUser)
            ->post(route('businesses.activate-with-quota', $demoBusiness))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertFalse($demoBusiness->fresh()->isUnlocked());

        // Public visitor scanning demo business slug OR ?preview=1 sees InactiveBusiness
        auth()->logout();
        $this->get('/r/'.$demoBusiness->slug)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Public/InactiveBusiness'));

        $this->get('/r/'.$demoBusiness->slug.'?preview=1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Public/InactiveBusiness'));
    }

    public function test_demo_exit_and_logout_cleanup_ephemeral_demo_account(): void
    {
        $this->post(route('demo.start'))
            ->assertRedirect(route('dashboard'));

        /** @var User $demoUser */
        $demoUser = auth()->user();
        $demoUserId = $demoUser->id;

        $this->actingAs($demoUser)
            ->post(route('demo.exit-to-register'))
            ->assertRedirect(route('register'));

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $demoUserId]);

        // Also test normal logout cleans up demo user
        $this->post(route('demo.start'))
            ->assertRedirect(route('dashboard'));
        $secondDemoId = auth()->id();

        $this->post(route('logout'))
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $secondDemoId]);
    }

    public function test_testing_modes_and_paywall_bypasses_are_completely_removed(): void
    {
        $customer = User::factory()->create();
        $business = $customer->businesses()->create([
            'name' => 'Kedai Berbayar',
            'slug' => 'kedai-berbayar',
            'category' => 'Cafe & Restoran',
            'google_review_url' => 'https://g.page/r/kedai-berbayar/review',
            'brand_color' => '#065F46',
            'redirect_mode' => 'landing',
            'is_active' => false,
            'payment_status' => Business::PAYMENT_UNPAID,
        ]);

        // 1. Deleted simulate-paid route returns 404
        $order = Order::query()->create([
            'order_number' => 'KK-TEST-9999',
            'user_id' => $customer->id,
            'business_id' => $business->id,
            'channel' => Order::CHANNEL_WEB_SELF_SERVICE,
            'plan_code' => 'digital_pdf',
            'amount' => 20000,
            'status' => Order::STATUS_PENDING,
        ]);

        $this->actingAs($customer)
            ->post('/orders/'.$order->id.'/simulate-paid')
            ->assertNotFound();

        $this->assertSame(Order::STATUS_PENDING, $order->fresh()->status);

        // 2. Guest cannot bypass unpaid paywall via ?preview=1
        auth()->logout();
        $this->get('/r/kedai-berbayar?preview=1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Public/InactiveBusiness'));

        // Authenticated owner CAN still preview their own unpaid page
        $this->actingAs($customer)
            ->get('/r/kedai-berbayar?preview=1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/ReviewPage')
                ->where('isPreview', true)
            );

        // 3. Static public demo showcase works without DB customer leakage
        auth()->logout();
        $this->get(route('public.review.demo'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/ReviewPage')
                ->where('isPreview', true)
            );

        // 4. DOKU without complete credentials is strictly rejected
        config()->set('sales.payment.driver', 'doku');
        config()->set('sales.payment.doku.client_id', 'BRN-TEST-123');
        config()->set('sales.payment.doku.secret_key', '');

        $paymentService = app(PaymentService::class);
        $this->expectException(RuntimeException::class);
        $paymentService->createSelfServiceOrder($customer, $business, 'digital_pdf');
    }

    public function test_doku_webhook_rejects_mismatched_amount(): void
    {
        config()->set('sales.payment.doku.client_id', 'BRN-PROD-TEST-001');
        config()->set('sales.payment.doku.secret_key', 'SK-PROD-TEST-SECRET');

        $customer = User::factory()->create();
        $business = $customer->businesses()->create([
            'name' => 'Bakery Asli',
            'slug' => 'bakery-asli',
            'category' => 'Cafe & Restoran',
            'google_review_url' => 'https://g.page/r/bakery-asli/review',
            'brand_color' => '#065F46',
            'redirect_mode' => 'landing',
            'is_active' => false,
            'payment_status' => Business::PAYMENT_UNPAID,
        ]);

        $order = Order::query()->create([
            'order_number' => 'KK-PROD-0001',
            'user_id' => $customer->id,
            'business_id' => $business->id,
            'channel' => Order::CHANNEL_WEB_SELF_SERVICE,
            'plan_code' => 'acrylic_nfc',
            'amount' => 45000,
            'status' => Order::STATUS_PENDING,
        ]);

        // Valid DOKU HMAC-SHA256 signature, but tampered underpayment amount (1000 instead of 45000)
        $payload = [
            'order' => [
                'invoice_number' => $order->order_number,
                'amount' => 1000,
            ],
            'transaction' => [
                'status' => 'SUCCESS',
                'original_request_id' => 'DOKU-UNDERPAY-1',
            ],
            'channel' => [
                'id' => 'QRIS',
            ],
        ];
        $rawBody = json_encode($payload, JSON_THROW_ON_ERROR);
        $requestId = 'req-underpay-001';
        $timestamp = '2026-12-26T05:30:00Z';
        $signature = app(PaymentService::class)->generateDokuSignature(
            clientId: 'BRN-PROD-TEST-001',
            requestId: $requestId,
            timestamp: $timestamp,
            requestTarget: '/webhooks/payment',
            secretKey: 'SK-PROD-TEST-SECRET',
            rawBody: $rawBody,
        );

        $this->call(
            method: 'POST',
            uri: route('webhooks.payment'),
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_CLIENT_ID' => 'BRN-PROD-TEST-001',
                'HTTP_REQUEST_ID' => $requestId,
                'HTTP_REQUEST_TIMESTAMP' => $timestamp,
                'HTTP_SIGNATURE' => $signature,
            ],
            content: $rawBody,
        )->assertStatus(422);

        $this->assertSame(Order::STATUS_PENDING, $order->fresh()->status);
        $this->assertFalse($business->fresh()->isUnlocked());
    }
}
