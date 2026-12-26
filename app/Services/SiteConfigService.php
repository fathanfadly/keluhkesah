<?php

namespace App\Services;

use App\Models\SalesPlan;
use App\Models\SiteSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SiteConfigService
{
    public const CACHE_KEY_SETTINGS = 'keluhkesah.site_settings.v1';

    public const CACHE_KEY_ACTIVE_PLANS = 'keluhkesah.active_sales_plans.v1';

    /**
     * Default setting values (overridden by database `site_settings` rows).
     *
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        return [
            // Payment & Operations
            'web_paywall_enabled' => (bool) config('sales.web_paywall_enabled', true),
            'require_activation_pin' => (bool) config('sales.require_activation_pin', false),
            'payment_driver' => (string) config('sales.payment.driver', 'manual'),
            'doku_payment_scope' => (string) config('sales.payment.doku.payment_scope', 'qris_ewallet'),
            'bank_name' => (string) config('sales.payment.manual.bank_name', 'BCA / QRIS'),
            'bank_account' => (string) config('sales.payment.manual.account_number', '1234567890'),
            'bank_holder' => (string) config('sales.payment.manual.account_holder', 'Keluh Kesah Digital'),
            'whatsapp_admin' => (string) config('sales.payment.manual.whatsapp_admin', '6281234567890'),
            'default_door_to_door_price' => 45000,
            'default_marketplace_price' => 45000,

            // Brand & Landing Page Copy
            'brand_name' => (string) config('app.name', 'Keluh Kesah'),
            'brand_tagline' => 'Platform QR Ulasan & Suara Pelanggan',
            'hero_badge' => 'Terhubung Langsung ke Google Business Review',
            'hero_title' => 'Ubah Setiap Kunjungan Jadi',
            'hero_highlight' => 'Ulasan Bintang 5',
            'hero_title_suffix' => 'di Google.',
            'hero_subtitle' => 'Cukup tempel link Google Maps usaha Anda — tanpa ribet cari Place ID. Pilih paket PDF siap print atau Stand Akrilik + NFC yang dikirim langsung ke tempat usaha Anda.',
            'pricing_title' => 'Satu kali bayar, tanpa biaya bulanan',
            'pricing_subtitle' => 'Pilih cetak sendiri lewat PDF hemat untuk 5 usaha, Stand Akrilik + NFC satuan, atau Paket Komplit 3 usaha (1 Akrilik + NFC + 2 Barcode).',
            'footer_tagline' => 'Keluh Kesah — Platform QR Ulasan & Suara Pelanggan',
            'domain_display' => 'keluhkesah.my.id',
            'contact_email' => '',
            'contact_address' => '',
            'seo_description' => '',
            'seo_keywords' => 'qr review google, stand qr akrilik, nfc review google maps, ulasan pelanggan, tingkatkan rating google',
        ];
    }

    /**
     * All merged settings (DB overrides defaults).
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $defaults = $this->defaults();

        try {
            $stored = Cache::remember(self::CACHE_KEY_SETTINGS, now()->addMinutes(15), function (): array {
                if (! Schema::hasTable('site_settings')) {
                    return [];
                }

                return SiteSetting::query()->pluck('value', 'key')->all();
            });
        } catch (\Throwable) {
            return $defaults;
        }

        $merged = $defaults;
        foreach ($stored as $key => $rawValue) {
            if (! array_key_exists($key, $defaults)) {
                continue;
            }

            $defaultVal = $defaults[$key];
            if (is_bool($defaultVal)) {
                $merged[$key] = filter_var($rawValue, FILTER_VALIDATE_BOOLEAN);
            } elseif (is_int($defaultVal)) {
                $merged[$key] = (int) $rawValue;
            } else {
                $merged[$key] = (string) ($rawValue ?? '');
            }
        }

        return $merged;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->settings();

        return $all[$key] ?? $default;
    }

    /**
     * Save multiple site settings and invalidate cache.
     *
     * @param  array<string, mixed>  $values
     */
    public function updateSettings(array $values): void
    {
        $allowedKeys = array_keys($this->defaults());

        foreach ($values as $key => $val) {
            if (! in_array($key, $allowedKeys, true)) {
                continue;
            }

            $stringVal = is_bool($val)
                ? ($val ? '1' : '0')
                : (string) ($val ?? '');

            SiteSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => $stringVal],
            );
        }

        $this->clearCache();
    }

    /**
     * Active sales plans keyed by plan code, sorted by sort_order.
     *
     * @return array<string, array<string, mixed>>
     */
    public function activePlans(): array
    {
        try {
            $plans = Cache::remember(self::CACHE_KEY_ACTIVE_PLANS, now()->addMinutes(15), function (): array {
                if (! Schema::hasTable('sales_plans')) {
                    return [];
                }

                return SalesPlan::query()
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get()
                    ->mapWithKeys(fn (SalesPlan $p) => [$p->code => $p->toPlanArray()])
                    ->all();
            });

            if (! empty($plans)) {
                return $plans;
            }
        } catch (\Throwable) {
            // Fall through to config fallback
        }

        return config('sales.plans', []);
    }

    /**
     * All sales plans (active + inactive) for Admin management UI.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function allPlansForAdmin(): Collection
    {
        if (! Schema::hasTable('sales_plans')) {
            return collect(array_values(config('sales.plans', [])));
        }

        return SalesPlan::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (SalesPlan $p) => $p->toPlanArray());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findActivePlan(string $code): ?array
    {
        $plans = $this->activePlans();

        return $plans[$code] ?? null;
    }

    public function webPaywallEnabled(): bool
    {
        return (bool) $this->get('web_paywall_enabled', true);
    }

    public function requireActivationPin(): bool
    {
        return (bool) $this->get('require_activation_pin', false);
    }

    public function paymentDriver(): string
    {
        $driver = (string) $this->get('payment_driver', 'manual');

        return in_array($driver, ['manual', 'doku'], true) ? $driver : 'manual';
    }

    public function dokuPaymentScope(): string
    {
        $scope = (string) $this->get('doku_payment_scope', 'qris_ewallet');

        return in_array($scope, ['qris_ewallet', 'all'], true) ? $scope : 'qris_ewallet';
    }

    /**
     * Return allowed DOKU Checkout `payment_method_types` channels, or null for all active dashboard methods.
     *
     * @return array<int, string>|null
     */
    public function dokuPaymentMethodTypes(): ?array
    {
        if ($this->dokuPaymentScope() === 'all') {
            return null;
        }

        // Low-fee QRIS + popular Indonesian e-wallets (avoids flat VA fee on Rp 20k-45k orders)
        return ['QRIS', 'EMONEY_OVO', 'EMONEY_SHOPEE_PAY', 'EMONEY_DANA'];
    }

    public function isDokuConfigured(): bool
    {
        return filled(config('sales.payment.doku.client_id'))
            && filled(config('sales.payment.doku.secret_key'));
    }

    public function isDokuProduction(): bool
    {
        return (bool) config('sales.payment.doku.is_production', false);
    }

    /**
     * @return array{bank_name: string, account_number: string, account_holder: string, whatsapp_admin: string}
     */
    public function manualPaymentInfo(): array
    {
        return [
            'bank_name' => (string) $this->get('bank_name', 'BCA / QRIS'),
            'account_number' => (string) $this->get('bank_account', '1234567890'),
            'account_holder' => (string) $this->get('bank_holder', 'Keluh Kesah Digital'),
            'whatsapp_admin' => (string) $this->get('whatsapp_admin', '6281234567890'),
        ];
    }

    public function defaultDoorToDoorPrice(): int
    {
        return max(0, (int) $this->get('default_door_to_door_price', 45000));
    }

    public function defaultMarketplacePrice(): int
    {
        return max(0, (int) $this->get('default_marketplace_price', 45000));
    }

    /**
     * Public-safe branding & copy shared with Inertia views.
     *
     * @return array<string, string>
     */
    public function publicBranding(): array
    {
        $s = $this->settings();

        return [
            'brand_name' => (string) $s['brand_name'],
            'brand_tagline' => (string) $s['brand_tagline'],
            'hero_badge' => (string) $s['hero_badge'],
            'hero_title' => (string) $s['hero_title'],
            'hero_highlight' => (string) $s['hero_highlight'],
            'hero_title_suffix' => (string) $s['hero_title_suffix'],
            'hero_subtitle' => (string) $s['hero_subtitle'],
            'pricing_title' => (string) $s['pricing_title'],
            'pricing_subtitle' => (string) $s['pricing_subtitle'],
            'footer_tagline' => (string) $s['footer_tagline'],
            'domain_display' => (string) $s['domain_display'],
            'whatsapp_admin' => (string) $s['whatsapp_admin'],
            'contact_email' => (string) $s['contact_email'],
            'contact_address' => (string) $s['contact_address'],
            'seo_description' => (string) $s['seo_description'],
            'seo_keywords' => (string) $s['seo_keywords'],
        ];
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY_SETTINGS);
        Cache::forget(self::CACHE_KEY_ACTIVE_PLANS);
    }
}
