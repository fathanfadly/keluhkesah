<?php

namespace App\Services;

use App\Models\SalesPlan;
use App\Models\SiteSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SeoService
{
    public function __construct(
        protected SiteConfigService $siteConfig,
    ) {}

    /**
     * Build server-rendered SEO, Open Graph, Twitter Card, and JSON-LD metadata
     * dynamically from SiteConfigService and active sales plans (zero hardcoded values).
     *
     * @return array<string, mixed>
     */
    public function forRequest(Request $request): array
    {
        $site = $this->siteConfig->publicBranding();
        $brandName = trim((string) ($site['brand_name'] ?? '')) ?: (string) config('app.name', 'Keluh Kesah');
        $tagline = trim((string) ($site['brand_tagline'] ?? '')) ?: 'Platform QR Ulasan & Suara Pelanggan';
        $defaultDescription = trim((string) ($site['seo_description'] ?? ''))
            ?: trim((string) ($site['hero_subtitle'] ?? ''))
            ?: $tagline;
        $keywords = trim((string) ($site['seo_keywords'] ?? ''));

        $routeName = (string) ($request->route()?->getName() ?? '');
        $ogImage = asset('og-image.jpg').'?v=1';

        $title = "{$brandName} — {$tagline}";
        $description = $defaultDescription;
        $canonical = $this->canonicalUrl($request);
        $robots = 'noindex, nofollow';
        $jsonLd = [];

        if ($routeName === 'home') {
            $robots = 'index, follow, max-image-preview:large, max-snippet:-1';
            $canonical = route('home');
            $jsonLd = $this->homeJsonLd($brandName, $defaultDescription, $site, $ogImage);
        } elseif ($routeName === 'public.review.demo') {
            $title = "Demo Interaktif QR Review — {$brandName}";
            $description = "Coba simulasi langsung halaman scan QR & NFC ulasan pelanggan {$brandName}. Lihat alur rating 1-5 bintang dan masukan privat secara real-time.";
            $robots = 'index, follow';
            $canonical = route('public.review.demo');
        } elseif ($routeName === 'register') {
            $title = "Daftar Akun — {$brandName}";
            $description = "Daftar {$brandName} dalam hitungan menit untuk membuat halaman QR & NFC ulasan Google Maps serta kelola masukan pelanggan usaha Anda.";
            $robots = 'index, follow';
            $canonical = route('register');
        } elseif ($routeName === 'login') {
            $title = "Masuk — {$brandName}";
            $description = "Masuk ke dashboard {$brandName} untuk mengelola QR Code ulasan, analitik scan, dan masukan pelanggan usaha Anda.";
            $robots = 'index, follow';
            $canonical = route('login');
        } elseif ($routeName === 'legal.terms') {
            $title = "Syarat & Ketentuan — {$brandName}";
            $description = "Syarat dan ketentuan penggunaan platform QR & NFC ulasan pelanggan {$brandName}.";
            $robots = 'index, follow';
            $canonical = route('legal.terms');
        } elseif ($routeName === 'legal.privacy') {
            $title = "Kebijakan Privasi — {$brandName}";
            $description = "Kebijakan privasi dan perlindungan data pengguna serta pelanggan usaha pada layanan {$brandName}.";
            $robots = 'index, follow';
            $canonical = route('legal.privacy');
        } elseif ($routeName === 'legal.refund') {
            $title = "Kebijakan Pengembalian & Pengiriman — {$brandName}";
            $description = "Ketentuan aktivasi produk digital, pengiriman Stand Akrilik + NFC, dan kebijakan pengembalian dana {$brandName}.";
            $robots = 'index, follow';
            $canonical = route('legal.refund');
        }

        return [
            'title' => Str::limit($title, 120, ''),
            'description' => Str::limit(preg_replace('/\s+/', ' ', $description) ?: $tagline, 160, '…'),
            'keywords' => $keywords,
            'canonical' => $canonical,
            'robots' => $robots,
            'site_name' => $brandName,
            'locale' => 'id_ID',
            'og_type' => 'website',
            'og_image' => $ogImage,
            'og_image_width' => 1200,
            'og_image_height' => 630,
            'og_image_alt' => "{$brandName} — {$tagline}",
            'json_ld' => $jsonLd,
        ];
    }

    /**
     * Public indexable URLs for /sitemap.xml.
     *
     * @return array<int, array{loc: string, lastmod: string, changefreq: string, priority: string}>
     */
    public function sitemapEntries(): array
    {
        $lastModified = $this->latestContentLastMod();

        return [
            [
                'loc' => route('home'),
                'lastmod' => $lastModified,
                'changefreq' => 'weekly',
                'priority' => '1.0',
            ],
            [
                'loc' => route('public.review.demo'),
                'lastmod' => $lastModified,
                'changefreq' => 'monthly',
                'priority' => '0.8',
            ],
            [
                'loc' => route('register'),
                'lastmod' => $lastModified,
                'changefreq' => 'monthly',
                'priority' => '0.7',
            ],
            [
                'loc' => route('login'),
                'lastmod' => $lastModified,
                'changefreq' => 'monthly',
                'priority' => '0.4',
            ],
            [
                'loc' => route('legal.terms'),
                'lastmod' => $lastModified,
                'changefreq' => 'yearly',
                'priority' => '0.3',
            ],
            [
                'loc' => route('legal.privacy'),
                'lastmod' => $lastModified,
                'changefreq' => 'yearly',
                'priority' => '0.3',
            ],
            [
                'loc' => route('legal.refund'),
                'lastmod' => $lastModified,
                'changefreq' => 'yearly',
                'priority' => '0.3',
            ],
        ];
    }

    /**
     * @param  array<string, string>  $site
     * @return array<int, array<string, mixed>>
     */
    protected function homeJsonLd(string $brandName, string $description, array $site, string $ogImage): array
    {
        $homeUrl = route('home');
        $organization = [
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => $brandName,
            'url' => $homeUrl,
            'logo' => asset('apple-touch-icon.png'),
        ];

        if (! empty($site['contact_email'])) {
            $organization['email'] = $site['contact_email'];
        }

        $plans = array_values($this->siteConfig->activePlans());
        $prices = array_values(array_filter(
            array_map(fn (array $plan) => (int) ($plan['price'] ?? 0), $plans),
            fn (int $price) => $price >= 0
        ));

        $softwareApp = [
            '@context' => 'https://schema.org',
            '@type' => 'SoftwareApplication',
            'name' => $brandName,
            'applicationCategory' => 'BusinessApplication',
            'operatingSystem' => 'Web',
            'url' => $homeUrl,
            'image' => $ogImage,
            'description' => $description,
            'inLanguage' => 'id',
        ];

        if ($prices !== []) {
            $softwareApp['offers'] = [
                '@type' => 'AggregateOffer',
                'priceCurrency' => 'IDR',
                'lowPrice' => min($prices),
                'highPrice' => max($prices),
                'offerCount' => count($prices),
            ];
        }

        return [$organization, $softwareApp];
    }

    protected function canonicalUrl(Request $request): string
    {
        $base = rtrim($request->getSchemeAndHttpHost(), '/');
        $path = $request->getPathInfo();

        if ($path === '' || $path === '/') {
            return $base.'/';
        }

        return $base.$path;
    }

    protected function latestContentLastMod(): string
    {
        $timestamps = [];

        try {
            if (Schema::hasTable('site_settings')) {
                $ts = SiteSetting::query()->max('updated_at');
                if ($ts) {
                    $timestamps[] = strtotime((string) $ts);
                }
            }

            if (Schema::hasTable('sales_plans')) {
                $ts = SalesPlan::query()->max('updated_at');
                if ($ts) {
                    $timestamps[] = strtotime((string) $ts);
                }
            }
        } catch (\Throwable) {
            // Fall back to today's date if DB is unavailable
        }

        $timestamps = array_filter($timestamps);
        if ($timestamps === []) {
            return now()->toDateString();
        }

        return date('Y-m-d', max($timestamps));
    }
}
