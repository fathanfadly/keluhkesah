<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\QrCard;
use App\Services\CustomerProvisioningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MarketplaceOrderController extends Controller
{
    public function create(): Response
    {
        $availableCards = QrCard::query()
            ->where('status', QrCard::STATUS_UNCLAIMED)
            ->orderBy('batch_name')
            ->orderBy('code')
            ->limit(200)
            ->get(['id', 'code', 'batch_name']);

        return Inertia::render('Admin/MarketplaceCreate', [
            'categories' => Business::CATEGORIES,
            'brandColors' => Business::BRAND_COLORS,
            'availableCards' => $availableCards,
            'defaultPrice' => app(\App\Services\SiteConfigService::class)->defaultMarketplacePrice(),
        ]);
    }

    public function store(
        Request $request,
        CustomerProvisioningService $provisioning,
    ): RedirectResponse {
        $validated = $request->validate([
            'marketplace_platform' => ['required', 'in:shopee,tokopedia,tiktok,whatsapp,other'],
            'external_ref' => ['nullable', 'string', 'max:120'],
            'amount' => ['required', 'integer', 'min:0', 'max:100000000'],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:32'],
            'customer_email' => ['nullable', 'email', 'max:191'],
            'business_name' => ['required', 'string', 'max:140'],
            'category' => ['required', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'google_place_id' => ['nullable', 'string', 'max:191'],
            'google_review_url' => ['nullable', 'url', 'max:500'],
            'welcome_message' => ['nullable', 'string', 'max:500'],
            'brand_color' => ['nullable', 'string', 'max:16'],
            'redirect_mode' => ['required', 'in:landing,direct'],
            'qr_card_id' => ['nullable', 'integer', 'exists:qr_cards,id'],
            'logo' => ['nullable', 'image', 'max:2048'],
            'background' => ['nullable', 'image', 'max:4096'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'customer_name.required' => 'Nama pembeli wajib diisi.',
            'business_name.required' => 'Nama toko / usaha wajib diisi.',
            'google_review_url.url' => 'Link Google Review harus berupa URL lengkap (https://...).',
        ]);

        if (empty($validated['google_place_id']) && empty($validated['google_review_url'])) {
            return back()
                ->withInput()
                ->withErrors([
                    'google_review_url' => 'Isi minimal salah satu: Link Google Maps Review atau Google Place ID.',
                ]);
        }

        $qrCard = null;
        if (! empty($validated['qr_card_id'])) {
            $qrCard = QrCard::query()
                ->where('id', $validated['qr_card_id'])
                ->where('status', QrCard::STATUS_UNCLAIMED)
                ->first();

            if (! $qrCard) {
                return back()
                    ->withInput()
                    ->withErrors(['qr_card_id' => 'Kartu QR yang dipilih sudah tidak tersedia / terpakai.']);
            }
        }

        $logoPath = $request->hasFile('logo')
            ? $request->file('logo')->store('business-logos', 'public')
            : null;

        $backgroundPath = $request->hasFile('background')
            ? $request->file('background')->store('business-backgrounds', 'public')
            : null;

        $result = $provisioning->provisionPaidBusiness(
            payload: [
                'customer_name' => $validated['customer_name'],
                'customer_email' => $validated['customer_email'] ?? null,
                'customer_phone' => $validated['customer_phone'] ?? null,
                'business_name' => $validated['business_name'],
                'category' => $validated['category'],
                'address' => $validated['address'] ?? null,
                'google_place_id' => $validated['google_place_id'] ?? null,
                'google_review_url' => $validated['google_review_url'] ?? null,
                'welcome_message' => $validated['welcome_message'] ?? null,
                'brand_color' => $validated['brand_color'] ?? '#0F766E',
                'redirect_mode' => $validated['redirect_mode'],
                'logo_path' => $logoPath,
                'background_path' => $backgroundPath,
                'channel' => Business::CHANNEL_MARKETPLACE,
                'marketplace_platform' => $validated['marketplace_platform'],
                'plan_code' => $qrCard ? 'acrylic_stand' : 'custom_stand',
                'amount' => (int) $validated['amount'],
                'payment_method' => 'marketplace_'.$validated['marketplace_platform'],
                'external_ref' => $validated['external_ref'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ],
            qrCard: $qrCard,
            actor: $request->user(),
        );

        $scanUrl = $qrCard ? $qrCard->scan_url : $result['business']->public_review_url;

        $request->session()->flash('marketplace_handoff', [
            'order_number' => $result['order']->order_number,
            'platform' => strtoupper($validated['marketplace_platform']),
            'external_ref' => $result['order']->external_ref,
            'business_id' => $result['business']->id,
            'business_name' => $result['business']->name,
            'customer_name' => $result['user']->name,
            'qr_code' => $qrCard?->code,
            'scan_url' => $scanUrl,
            'claim_url' => $result['claim_url'],
            'whatsapp_url' => $result['whatsapp_url'],
        ]);

        return redirect()
            ->route('admin.dashboard')
            ->with(
                'success',
                "Pesanan Marketplace \"{$result['business']->name}\" berhasil dibuat & langsung AKTIF! Kirim tautan akses ke pembeli atau cetak Stand QR."
            );
    }
}
