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

        $sitemapResponse = $this->get('/sitemap.xml');
        $sitemap = (string) $sitemapResponse->getContent();
        $this->assertStringContainsString(route('legal.terms'), $sitemap);
        $this->assertStringContainsString(route('legal.privacy'), $sitemap);
        $this->assertStringContainsString(route('legal.refund'), $sitemap);
        $this->assertEmpty($sitemapResponse->headers->getCookies(), 'sitemap.xml should be stateless without Set-Cookie');
        $this->assertStringNotContainsString('X-Inertia', (string) $sitemapResponse->headers->get('Vary'));
        $this->assertSame('noindex, follow', $sitemapResponse->headers->get('X-Robots-Tag'));
    }

    public function test_home_page_outputs_real_server_rendered_html_for_ai_and_non_js_crawlers(): void
    {
        $response = $this->get('/');
        $response->assertOk();

        $html = (string) $response->getContent();
        $this->assertStringContainsString('id="ssr-content"', $html);
        $this->assertStringContainsString('<h1', $html);
        $this->assertStringContainsString('Ubah Setiap Kunjungan Jadi Ulasan Bintang 5 di Google.', $html);
        $this->assertStringContainsString('Paket PDF Siap Print (5 Usaha)', $html);
        $this->assertStringContainsString('"@type":"FAQPage"', $html);
        $this->assertStringContainsString('href="'.route('seo.llms').'"', $html);

        $user = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
        $dashboardHtml = (string) $this->actingAs($user)->get('/dashboard')->getContent();
        $this->assertStringNotContainsString('id="ssr-content"', $dashboardHtml);
    }

    public function test_llms_txt_is_stateless_and_reflects_dynamic_branding_and_plans(): void
    {
        $response = $this->get('/llms.txt');
        $response->assertOk();

        $this->assertStringContainsString('text/plain', (string) $response->headers->get('Content-Type'));
        $this->assertEmpty($response->headers->getCookies(), 'llms.txt should be stateless without Set-Cookie');
        $this->assertSame('noindex, follow', $response->headers->get('X-Robots-Tag'));

        $content = (string) $response->getContent();
        $this->assertStringContainsString('# Keluh Kesah', $content);
        $this->assertStringContainsString(route('home'), $content);
        $this->assertStringContainsString('Paket PDF Siap Print (5 Usaha)', $content);
        $this->assertStringContainsString(route('seo.sitemap'), $content);
    }
}
