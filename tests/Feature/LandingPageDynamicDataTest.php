<?php

namespace Tests\Feature;

use App\Models\SalesPlan;
use App\Models\User;
use App\Services\SiteConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LandingPageDynamicDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_reflects_added_and_updated_sales_plans_immediately(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->post('/admin/settings/plans', [
                'code' => 'enterprise_10',
                'name' => 'Paket Franchise 10 Cabang',
                'badge' => 'Khusus Franchise',
                'price' => 125000,
                'quota' => 10,
                'fulfillment_type' => 'physical_nfc',
                'is_highlighted' => false,
                'description' => 'Untuk jaringan kafe dan restoran multi-cabang.',
                'features_text' => "10 Stand Akrilik + NFC\nDashboard terpusat\nDukungan prioritas\nDesain kustom\nLaporan bulanan\nBebas biaya langganan\nKonsultasi setup",
                'cta_label' => 'Pesan Paket Franchise',
                'sort_order' => 99,
                'is_active' => true,
            ])
            ->assertRedirect('/admin/settings');

        $expectedCount = SalesPlan::query()->where('is_active', true)->count();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Welcome')
                ->has('salesPlans', $expectedCount)
                ->where('salesPlans.'.($expectedCount - 1).'.code', 'enterprise_10')
                ->where('salesPlans.'.($expectedCount - 1).'.quota', 10)
                ->where('salesPlans.'.($expectedCount - 1).'.price', 125000)
                ->has('salesPlans.'.($expectedCount - 1).'.features', 7)
            );
    }

    public function test_landing_page_reflects_dynamic_branding_contact_and_payment_label(): void
    {
        config([
            'sales.payment.doku.client_id' => 'BRN-PROD-TEST-001',
            'sales.payment.doku.secret_key' => 'SK-PROD-TEST-SECRET',
        ]);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->put('/admin/settings', [
                'brand_name' => 'ReviewKu Pro',
                'brand_tagline' => 'Sistem QR & NFC Ulasan Pelanggan',
                'hero_title' => 'Bangun Reputasi Usaha',
                'hero_highlight' => 'Lebih Cepat',
                'hero_title_suffix' => '',
                'contact_email' => 'halo@reviewku.id',
                'contact_address' => 'Jakarta Selatan, Indonesia',
                'payment_driver' => 'doku',
                'doku_payment_scope' => 'qris_ewallet',
            ])
            ->assertRedirect('/admin/settings');

        app(SiteConfigService::class)->clearCache();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Welcome')
                ->where('site.brand_name', 'ReviewKu Pro')
                ->where('site.brand_tagline', 'Sistem QR & NFC Ulasan Pelanggan')
                ->where('site.hero_title', 'Bangun Reputasi Usaha')
                ->where('site.hero_highlight', 'Lebih Cepat')
                ->where('site.hero_title_suffix', '')
                ->where('site.contact_email', 'halo@reviewku.id')
                ->where('site.contact_address', 'Jakarta Selatan, Indonesia')
                ->where('paymentMethodsLabel', 'QRIS, OVO, DANA & ShopeePay')
            );
    }
}
