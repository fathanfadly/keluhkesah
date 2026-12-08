<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\SalesPlan;
use App\Services\SiteConfigService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AdminSettingsController extends Controller
{
    public function index(Request $request, SiteConfigService $siteConfig): Response
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $ordersCountByPlan = Order::query()
            ->selectRaw('plan_code, COUNT(*) as total')
            ->groupBy('plan_code')
            ->pluck('total', 'plan_code')
            ->map(fn ($v) => (int) $v)
            ->all();

        $plans = $siteConfig->allPlansForAdmin()->map(function (array $plan) use ($ordersCountByPlan) {
            return [
                ...$plan,
                'orders_count' => $ordersCountByPlan[$plan['code']] ?? 0,
            ];
        })->values();

        return Inertia::render('Admin/Settings', [
            'plans' => $plans,
            'settings' => $siteConfig->settings(),
            'midtransConfigured' => filled(config('sales.payment.midtrans.server_key'))
                && ! str_starts_with((string) config('sales.payment.midtrans.server_key'), 'SB-'),
            'webhookUrl' => route('webhooks.payment'),
        ]);
    }

    public function storePlan(Request $request, SiteConfigService $siteConfig): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $rawCode = (string) ($request->input('code') ?: $request->input('name', ''));
        $normalizedCode = Str::slug($rawCode, '_');
        $request->merge(['code' => $normalizedCode]);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_]+$/', Rule::unique('sales_plans', 'code')],
            'name' => ['required', 'string', 'max:140'],
            'badge' => ['nullable', 'string', 'max:80'],
            'price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'quota' => ['required', 'integer', 'min:1', 'max:500'],
            'fulfillment_type' => ['required', 'in:digital,physical_nfc'],
            'is_highlighted' => ['boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
            'features_text' => ['nullable', 'string', 'max:4000'],
            'features' => ['nullable', 'array'],
            'cta_label' => ['nullable', 'string', 'max:80'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['boolean'],
        ], [
            'code.unique' => 'Kode paket sudah digunakan oleh paket lain.',
            'code.regex' => 'Kode paket hanya boleh huruf kecil, angka, dan garis bawah (_).',
            'name.required' => 'Nama paket wajib diisi.',
            'price.required' => 'Harga paket wajib diisi.',
            'quota.min' => 'Jumlah usaha / barcode minimal 1.',
        ]);

        $features = $this->parseFeatures($validated['features_text'] ?? null, $validated['features'] ?? null);

        $maxOrder = (int) SalesPlan::query()->max('sort_order');

        SalesPlan::create([
            'code' => $validated['code'],
            'name' => trim($validated['name']),
            'badge' => isset($validated['badge']) && trim($validated['badge']) !== '' ? trim($validated['badge']) : null,
            'price' => (int) $validated['price'],
            'quota' => (int) $validated['quota'],
            'fulfillment_type' => $validated['fulfillment_type'],
            'is_highlighted' => (bool) ($validated['is_highlighted'] ?? false),
            'description' => isset($validated['description']) ? trim($validated['description']) : null,
            'features' => $features,
            'cta_label' => isset($validated['cta_label']) && trim($validated['cta_label']) !== '' ? trim($validated['cta_label']) : null,
            'sort_order' => isset($validated['sort_order']) ? (int) $validated['sort_order'] : ($maxOrder + 1),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        $siteConfig->clearCache();

        return redirect()
            ->route('admin.settings.index')
            ->with('success', "Paket baru \"{$validated['name']}\" berhasil ditambahkan dan langsung tampil di website.");
    }

    public function updatePlan(Request $request, SalesPlan $plan, SiteConfigService $siteConfig): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'badge' => ['nullable', 'string', 'max:80'],
            'price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'quota' => ['required', 'integer', 'min:1', 'max:500'],
            'fulfillment_type' => ['required', 'in:digital,physical_nfc'],
            'is_highlighted' => ['boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
            'features_text' => ['nullable', 'string', 'max:4000'],
            'features' => ['nullable', 'array'],
            'cta_label' => ['nullable', 'string', 'max:80'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['boolean'],
        ]);

        $willBeActive = (bool) ($validated['is_active'] ?? true);
        if (! $willBeActive && $plan->is_active) {
            $otherActiveCount = SalesPlan::query()->where('is_active', true)->where('id', '!=', $plan->id)->count();
            if ($otherActiveCount === 0) {
                return redirect()
                    ->route('admin.settings.index')
                    ->with('error', 'Minimal harus ada 1 paket yang aktif agar pelanggan tetap bisa melakukan checkout.');
            }
        }

        $features = $this->parseFeatures($validated['features_text'] ?? null, $validated['features'] ?? null);

        $plan->update([
            'name' => trim($validated['name']),
            'badge' => isset($validated['badge']) && trim($validated['badge']) !== '' ? trim($validated['badge']) : null,
            'price' => (int) $validated['price'],
            'quota' => (int) $validated['quota'],
            'fulfillment_type' => $validated['fulfillment_type'],
            'is_highlighted' => (bool) ($validated['is_highlighted'] ?? false),
            'description' => isset($validated['description']) ? trim($validated['description']) : null,
            'features' => $features,
            'cta_label' => isset($validated['cta_label']) && trim($validated['cta_label']) !== '' ? trim($validated['cta_label']) : null,
            'sort_order' => isset($validated['sort_order']) ? (int) $validated['sort_order'] : $plan->sort_order,
            'is_active' => $willBeActive,
        ]);

        $siteConfig->clearCache();

        return redirect()
            ->route('admin.settings.index')
            ->with('success', "Paket \"{$plan->name}\" berhasil diperbarui.");
    }

    public function destroyPlan(Request $request, SalesPlan $plan, SiteConfigService $siteConfig): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $hasOrders = Order::query()->where('plan_code', $plan->code)->exists();
        if ($hasOrders) {
            return redirect()
                ->route('admin.settings.index')
                ->with('error', "Paket \"{$plan->name}\" sudah memiliki riwayat pesanan. Nonaktifkan paket saja alih-alih menghapusnya agar riwayat invoice tetap utuh.");
        }

        if ($plan->is_active) {
            $otherActiveCount = SalesPlan::query()->where('is_active', true)->where('id', '!=', $plan->id)->count();
            if ($otherActiveCount === 0) {
                return redirect()
                    ->route('admin.settings.index')
                    ->with('error', 'Tidak dapat menghapus paket aktif terakhir.');
            }
        }

        $planName = $plan->name;
        $plan->delete();
        $siteConfig->clearCache();

        return redirect()
            ->route('admin.settings.index')
            ->with('success', "Paket \"{$planName}\" berhasil dihapus.");
    }

    public function updateSettings(Request $request, SiteConfigService $siteConfig): RedirectResponse
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $validated = $request->validate([
            // Payment & Operations
            'web_paywall_enabled' => ['sometimes', 'boolean'],
            'require_activation_pin' => ['sometimes', 'boolean'],
            'payment_driver' => ['sometimes', 'in:manual,midtrans'],
            'midtrans_payment_scope' => ['sometimes', 'in:qris_ewallet,all'],
            'bank_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'bank_account' => ['sometimes', 'nullable', 'string', 'max:80'],
            'bank_holder' => ['sometimes', 'nullable', 'string', 'max:120'],
            'whatsapp_admin' => ['sometimes', 'nullable', 'string', 'max:32'],
            'default_door_to_door_price' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
            'default_marketplace_price' => ['sometimes', 'integer', 'min:0', 'max:100000000'],

            // Brand & Landing Page Copy
            'brand_name' => ['sometimes', 'required', 'string', 'max:80'],
            'brand_tagline' => ['sometimes', 'nullable', 'string', 'max:160'],
            'hero_badge' => ['sometimes', 'nullable', 'string', 'max:120'],
            'hero_title' => ['sometimes', 'nullable', 'string', 'max:140'],
            'hero_highlight' => ['sometimes', 'nullable', 'string', 'max:100'],
            'hero_title_suffix' => ['sometimes', 'nullable', 'string', 'max:80'],
            'hero_subtitle' => ['sometimes', 'nullable', 'string', 'max:500'],
            'pricing_title' => ['sometimes', 'nullable', 'string', 'max:160'],
            'pricing_subtitle' => ['sometimes', 'nullable', 'string', 'max:400'],
            'footer_tagline' => ['sometimes', 'nullable', 'string', 'max:180'],
            'domain_display' => ['sometimes', 'nullable', 'string', 'max:100'],
            'contact_email' => ['sometimes', 'nullable', 'email', 'max:140'],
            'contact_address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'seo_description' => ['sometimes', 'nullable', 'string', 'max:320'],
            'seo_keywords' => ['sometimes', 'nullable', 'string', 'max:300'],
        ]);

        $serverKey = (string) config('sales.payment.midtrans.server_key');
        if (($validated['payment_driver'] ?? null) === 'midtrans' && ($serverKey === '' || str_starts_with($serverKey, 'SB-'))) {
            return redirect()
                ->route('admin.settings.index')
                ->with('error', 'MIDTRANS_SERVER_KEY produksi belum dikonfigurasi (atau masih menggunakan kunci sandbox SB-). Tetap gunakan driver Manual atau isi kunci Midtrans produksi di environment server terlebih dahulu.');
        }

        $siteConfig->updateSettings($validated);

        return redirect()
            ->route('admin.settings.index')
            ->with('success', 'Pengaturan website & pembayaran berhasil disimpan dan langsung aktif.');
    }

    /**
     * @param  array<int, mixed>|null  $featuresArray
     * @return array<int, string>
     */
    protected function parseFeatures(?string $featuresText, ?array $featuresArray): array
    {
        if (is_string($featuresText)) {
            return collect(preg_split('/\r\n|\r|\n/', $featuresText) ?: [])
                ->map(fn ($line) => trim((string) $line))
                ->filter(fn ($line) => $line !== '')
                ->values()
                ->all();
        }

        if (is_array($featuresArray)) {
            return collect($featuresArray)
                ->map(fn ($line) => trim((string) $line))
                ->filter(fn ($line) => $line !== '')
                ->values()
                ->all();
        }

        return [];
    }
}
