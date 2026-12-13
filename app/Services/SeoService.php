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
            'ssr_page' => $this->ssrPageData($routeName, $brandName, $tagline, $title, $description, $site),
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
     * Dynamic Markdown summary for AI crawlers at /llms.txt.
     */
    public function llmsTxt(): string
    {
        $site = $this->siteConfig->publicBranding();
        $brandName = trim((string) ($site['brand_name'] ?? '')) ?: (string) config('app.name', 'Keluh Kesah');
        $tagline = trim((string) ($site['brand_tagline'] ?? '')) ?: 'Platform QR Ulasan & Suara Pelanggan';
        $description = trim((string) ($site['seo_description'] ?? ''))
            ?: trim((string) ($site['hero_subtitle'] ?? ''))
            ?: $tagline;
        $plans = array_values($this->siteConfig->activePlans());
        $faqs = $this->faqItems($brandName);

        $lines = [
            "# {$brandName}",
            '',
            "> {$tagline}. {$description}",
            '',
            '## Ringkasan Layanan',
            "- Website resmi: ".route('home'),
            "- {$brandName} membantu pemilik kafe, restoran, salon, klinik, dan UMKM mengumpulkan ulasan bintang 5 di Google Maps melalui QR Code cetak (PDF) maupun Stand Akrilik + NFC.",
            '- Pelanggan yang puas (rating 4-5 bintang) diarahkan langsung ke halaman Google Business Review, sedangkan masukan 1-3 bintang masuk secara privat ke dashboard pemilik usaha agar dapat segera ditindaklanjuti.',
            '- Cukup tempel tautan Google Maps usaha — sistem mendeteksi Google Place ID secara otomatis tanpa perlu pengaturan teknis rumit.',
            '',
            '## Paket & Harga (Sekali Bayar, Tanpa Biaya Bulanan)',
        ];

        foreach ($plans as $plan) {
            $name = (string) ($plan['name'] ?? 'Paket');
            $price = 'Rp'.number_format((int) ($plan['price'] ?? 0), 0, ',', '.');
            $desc = trim((string) ($plan['description'] ?? ''));
            $lines[] = "- **{$name}** ({$price}): {$desc}";
        }

        $lines[] = '';
        $lines[] = '## Pertanyaan Umum';
        foreach ($faqs as $faq) {
            $lines[] = "- **{$faq['question']}** {$faq['answer']}";
        }

        $lines[] = '';
        $lines[] = '## Halaman Utama';
        $lines[] = '- [Beranda]('.route('home').'): Informasi layanan, simulasi rating interaktif, dan daftar paket.';
        $lines[] = '- [Demo Interaktif QR Review]('.route('public.review.demo').'): Coba langsung alur scan QR ulasan pelanggan.';
        $lines[] = '- [Daftar Akun]('.route('register').'): Buat akun usaha dan mulai membuat QR ulasan.';
        $lines[] = '- [Masuk Dashboard]('.route('login').'): Kelola QR Code, analitik scan, dan masukan pelanggan.';
        $lines[] = '- [Syarat & Ketentuan]('.route('legal.terms').')';
        $lines[] = '- [Kebijakan Privasi]('.route('legal.privacy').')';
        $lines[] = '- [Kebijakan Pengembalian & Pengiriman]('.route('legal.refund').')';
        $lines[] = '- [Sitemap XML]('.route('seo.sitemap').')';

        $contacts = [];
        if (! empty($site['contact_email'])) {
            $contacts[] = '- Email: '.$site['contact_email'];
        }
        if (! empty($site['contact_address'])) {
            $contacts[] = '- Alamat: '.$site['contact_address'];
        }
        if ($contacts !== []) {
            $lines[] = '';
            $lines[] = '## Kontak';
            array_push($lines, ...$contacts);
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * Frequently asked questions shared across JSON-LD, SSR HTML, and /llms.txt.
     *
     * @return array<int, array{question: string, answer: string}>
     */
    public function faqItems(string $brandName): array
    {
        return [
            [
                'question' => 'Apakah pelanggan harus mengunduh aplikasi terlebih dahulu?',
                'answer' => "Tidak perlu. Pelanggan cukup memindai QR Code dari kamera ponsel atau menempelkan HP berfitur NFC ke stand {$brandName}. Halaman ulasan langsung terbuka di browser dalam hitungan detik.",
            ],
            [
                'question' => 'Bagaimana cara menghubungkan ke Google Maps usaha saya?',
                'answer' => 'Anda cukup menyalin tautan Google Maps usaha atau mencari nama tempat Anda di dashboard. Sistem mendeteksi Google Place ID secara otomatis tanpa perlu mencari kode teknis secara manual.',
            ],
            [
                'question' => 'Apakah ada biaya langganan bulanan?',
                'answer' => "Tidak ada biaya bulanan. Setiap paket {$brandName} menggunakan sistem sekali bayar dan aktif selamanya, baik untuk file PDF siap cetak maupun Stand Akrilik + NFC.",
            ],
            [
                'question' => 'Apa yang terjadi jika pelanggan memberi rating rendah (1–3 bintang)?',
                'answer' => 'Pelanggan diarahkan ke formulir masukan privat yang langsung masuk ke dashboard pemilik usaha sehingga kendala dapat segera ditangani secara personal.',
            ],
        ];
    }

    /**
     * Server-rendered semantic page payload for public indexable pages so AI & non-JS crawlers
     * always read complete, real content without waiting for client-side Vue mounting.
     *
     * @param  array<string, string>  $site
     * @return array<string, mixed>|null
     */
    protected function ssrPageData(
        string $routeName,
        string $brandName,
        string $tagline,
        string $title,
        string $description,
        array $site,
    ): ?array {
        $publicRoutes = [
            'home',
            'public.review.demo',
            'register',
            'login',
            'legal.terms',
            'legal.privacy',
            'legal.refund',
        ];

        if (! in_array($routeName, $publicRoutes, true)) {
            return null;
        }

        $heroHeading = trim(implode(' ', array_filter([
            trim((string) ($site['hero_title'] ?? '')),
            trim((string) ($site['hero_highlight'] ?? '')),
            trim((string) ($site['hero_title_suffix'] ?? '')),
        ])));

        return [
            'route' => $routeName,
            'brand_name' => $brandName,
            'tagline' => $tagline,
            'heading' => $routeName === 'home' ? ($heroHeading ?: "{$brandName} — {$tagline}") : $title,
            'badge' => trim((string) ($site['hero_badge'] ?? '')),
            'description' => $routeName === 'home'
                ? (trim((string) ($site['hero_subtitle'] ?? '')) ?: $description)
                : $description,
            'pricing_title' => trim((string) ($site['pricing_title'] ?? 'Paket & Harga')),
            'pricing_subtitle' => trim((string) ($site['pricing_subtitle'] ?? '')),
            'plans' => $routeName === 'home' ? array_values($this->siteConfig->activePlans()) : [],
            'faqs' => $routeName === 'home' ? $this->faqItems($brandName) : [],
            'footer_tagline' => trim((string) ($site['footer_tagline'] ?? '')) ?: "{$brandName} — {$tagline}",
            'contact_email' => trim((string) ($site['contact_email'] ?? '')),
            'contact_address' => trim((string) ($site['contact_address'] ?? '')),
            'domain_display' => trim((string) ($site['domain_display'] ?? '')) ?: (string) parse_url(route('home'), PHP_URL_HOST),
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

        $faqPage = [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn (array $faq) => [
                '@type' => 'Question',
                'name' => $faq['question'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $faq['answer'],
                ],
            ], $this->faqItems($brandName)),
        ];

        return [$organization, $softwareApp, $faqPage];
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
