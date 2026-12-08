<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SiteConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoAndSitemapTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_xml_returns_valid_public_urls_and_excludes_private_paths(): void
    {
        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $this->assertStringContainsString('application/xml', (string) $response->headers->get('Content-Type'));

        $xml = simplexml_load_string((string) $response->getContent());
        $this->assertNotFalse($xml, 'sitemap.xml must be valid XML');

        $locs = [];
        foreach ($xml->url as $urlNode) {
            $locs[] = (string) $urlNode->loc;
        }

        $this->assertContains(route('home'), $locs);
        $this->assertContains(route('public.review.demo'), $locs);
        $this->assertContains(route('register'), $locs);
        $this->assertContains(route('login'), $locs);

        foreach ($locs as $loc) {
            $this->assertStringNotContainsString('/admin', $loc);
            $this->assertStringNotContainsString('/dashboard', $loc);
            $this->assertStringNotContainsString('/r/', $loc);
        }
    }

    public function test_home_page_renders_server_side_seo_open_graph_and_json_ld(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $html = (string) $response->getContent();

        $this->assertStringContainsString('<meta name="description"', $html);
        $this->assertStringContainsString('<meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1"', $html);
        $this->assertStringContainsString('<link rel="canonical" href="'.route('home').'"', $html);
        $this->assertStringContainsString('<meta property="og:title"', $html);
        $this->assertStringContainsString('<meta property="og:description"', $html);
        $this->assertStringContainsString('<meta property="og:image" content="'.asset('og-image.jpg').'?v=1"', $html);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image"', $html);
        $this->assertStringContainsString('"@type":"Organization"', $html);
        $this->assertStringContainsString('"@type":"SoftwareApplication"', $html);
        $this->assertStringContainsString('"priceCurrency":"IDR"', $html);
    }

    public function test_demo_review_is_indexable_while_authenticated_dashboard_is_noindex(): void
    {
        $demoResponse = $this->get('/demo-review');
        $demoResponse->assertOk();
        $this->assertStringContainsString(
            '<meta name="robots" content="index, follow"',
            (string) $demoResponse->getContent()
        );

        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $dashboardResponse = $this->actingAs($user)->get('/dashboard');
        $dashboardResponse->assertOk();
        $this->assertStringContainsString(
            '<meta name="robots" content="noindex, nofollow"',
            (string) $dashboardResponse->getContent()
        );
    }

    public function test_admin_can_update_dynamic_seo_description_and_keywords(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->put('/admin/settings', [
                'brand_name' => 'Keluh Kesah Studio',
                'seo_description' => 'Stand QR & NFC Google Review premium untuk kafe dan restoran Indonesia.',
                'seo_keywords' => 'stand qr nfc, review google maps, ulasan kafe',
            ])
            ->assertRedirect('/admin/settings');

        app(SiteConfigService::class)->clearCache();

        $response = $this->get('/');
        $response->assertOk();
        $html = (string) $response->getContent();

        $this->assertStringContainsString('Stand QR &amp; NFC Google Review premium untuk kafe dan restoran Indonesia.', $html);
        $this->assertStringContainsString('stand qr nfc, review google maps, ulasan kafe', $html);
        $this->assertStringContainsString('<meta property="og:site_name" content="Keluh Kesah Studio"', $html);
    }

    public function test_static_robots_txt_and_og_image_exist(): void
    {
        $robotsPath = public_path('robots.txt');
        $this->assertFileExists($robotsPath);
        $robots = (string) file_get_contents($robotsPath);

        $this->assertStringContainsString('Disallow: /admin', $robots);
        $this->assertStringContainsString('Disallow: /dashboard', $robots);
        $this->assertStringContainsString('Disallow: /r/', $robots);
        $this->assertStringContainsString('Sitemap:', $robots);
        $this->assertStringContainsString('/sitemap.xml', $robots);

        $this->assertFileExists(public_path('og-image.jpg'));
    }

    public function test_legal_compliance_pages_are_accessible_and_listed_in_sitemap(): void
    {
        foreach (['/syarat-ketentuan', '/kebijakan-privasi', '/kebijakan-pengembalian'] as $path) {
            $res = $this->get($path);
            $res->assertOk();
            $this->assertStringContainsString('<meta name="robots" content="index, follow"', (string) $res->getContent());
        }

        $sitemap = (string) $this->get('/sitemap.xml')->getContent();
        $this->assertStringContainsString(route('legal.terms'), $sitemap);
        $this->assertStringContainsString(route('legal.privacy'), $sitemap);
        $this->assertStringContainsString(route('legal.refund'), $sitemap);
    }
}
