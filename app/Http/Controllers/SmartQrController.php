<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\QrCard;
use App\Services\CustomerProvisioningService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SmartQrController extends Controller
{
    public function resolve(
        Request $request,
        string $code,
        PublicReviewController $publicController,
    ): Response|RedirectResponse {
        $card = QrCard::query()
            ->with('business')
            ->where('code', strtoupper(trim($code)))
            ->firstOrFail();

        if ($card->status === QrCard::STATUS_DISABLED) {
            return Inertia::render('Public/InactiveBusiness', [
                'businessName' => $card->business?->name ?: 'Kartu QR '.$card->code,
            ]);
        }

        if ($card->status === QrCard::STATUS_UNCLAIMED || ! $card->business) {
            return redirect()->route('qr-card.activate.show', $card->code);
        }

        return $publicController->renderBusiness($request, $card->business);
    }

    public function showActivate(Request $request, string $code): Response|RedirectResponse
    {
        $card = QrCard::query()
            ->with('business')
            ->where('code', strtoupper(trim($code)))
            ->firstOrFail();

        if ($card->status === QrCard::STATUS_DISABLED) {
            return Inertia::render('Public/InactiveBusiness', [
                'businessName' => 'Kartu QR '.$card->code,
            ]);
        }

        if ($card->status === QrCard::STATUS_ACTIVE && $card->business) {
            if ($request->session()->has('qr_handoff_'.$card->code) || $request->user()?->isStaff()) {
                return redirect()->route('qr-card.activate.success', $card->code);
            }

            return redirect()->route('qr-card.resolve', $card->code);
        }

        $siteConfig = app(\App\Services\SiteConfigService::class);
        $isStaff = (bool) $request->user()?->isStaff();
        $requirePin = ! $isStaff && $siteConfig->requireActivationPin();

        return Inertia::render('Public/QrActivate', [
            'card' => [
                'code' => $card->code,
                'batch_name' => $card->batch_name,
                'scan_url' => $card->scan_url,
            ],
            'isStaff' => $isStaff,
            'requirePin' => $requirePin,
            'categories' => Business::CATEGORIES,
            'brandColors' => Business::BRAND_COLORS,
            'defaultPrice' => $siteConfig->defaultDoorToDoorPrice(),
        ]);
    }

    public function activate(
        Request $request,
        string $code,
        CustomerProvisioningService $provisioning,
    ): RedirectResponse {
        $card = QrCard::query()
            ->where('code', strtoupper(trim($code)))
            ->firstOrFail();

        if ($card->status !== QrCard::STATUS_UNCLAIMED) {
            return redirect()
                ->route('qr-card.resolve', $card->code)
                ->with('error', 'Kartu QR ini sudah diaktifkan sebelumnya.');
        }

        $siteConfig = app(\App\Services\SiteConfigService::class);
        $isStaff = (bool) $request->user()?->isStaff();
        $requirePin = ! $isStaff && $siteConfig->requireActivationPin();

        $validated = $request->validate([
            'activation_pin' => [$requirePin ? 'required' : 'nullable', 'string', 'max:12'],
            'business_name' => ['required', 'string', 'max:140'],
            'category' => ['required', 'string', 'max:80'],
            'google_place_id' => ['nullable', 'string', 'max:191'],
            'google_review_url' => ['nullable', 'url', 'max:500'],
            'address' => ['nullable', 'string', 'max:255'],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:32'],
            'customer_email' => ['nullable', 'email', 'max:191'],
            'brand_color' => ['nullable', 'string', 'max:16'],
            'redirect_mode' => ['nullable', 'in:landing,direct'],
            'amount' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'payment_method' => ['nullable', 'in:cash,qris_offline,bank_transfer,complimentary'],
        ], [
            'activation_pin.required' => 'Masukkan 6 digit PIN Aktivasi yang tertera di belakang stand.',
            'business_name.required' => 'Nama usaha wajib diisi.',
            'customer_name.required' => 'Nama pemilik / PIC usaha wajib diisi.',
            'google_review_url.url' => 'Link Google Review harus diawali https:// atau http://.',
        ]);

        if (empty($validated['google_place_id']) && empty($validated['google_review_url'])) {
            return back()
                ->withInput()
                ->withErrors([
                    'google_review_url' => 'Isi minimal salah satu: Link Google Maps Review atau Google Place ID.',
                ]);
        }

        if ($requirePin && ! $card->verifyPin((string) ($validated['activation_pin'] ?? ''))) {
            return back()
                ->withInput()
                ->withErrors([
                    'activation_pin' => 'PIN Aktivasi tidak sesuai. Periksa kembali 6 digit angka di stiker belakang stand.',
                ]);
        }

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
                'brand_color' => $validated['brand_color'] ?? '#0F766E',
                'redirect_mode' => $validated['redirect_mode'] ?? 'landing',
                'channel' => Business::CHANNEL_DOOR_TO_DOOR,
                'plan_code' => 'acrylic_nfc',
                'amount' => $isStaff && isset($validated['amount'])
                    ? (int) $validated['amount']
                    : $siteConfig->defaultDoorToDoorPrice(),
                'payment_method' => $isStaff ? ($validated['payment_method'] ?? 'cash') : 'offline_prepaid',
            ],
            qrCard: $card,
            actor: $request->user(),
        );

        $request->session()->put('qr_handoff_'.$card->code, [
            'business_id' => $result['business']->id,
            'business_name' => $result['business']->name,
            'customer_name' => $result['user']->name,
            'customer_email' => $result['user']->email,
            'customer_phone' => $result['user']->phone,
            'order_number' => $result['order']->order_number,
            'amount' => $result['order']->amount,
            'scan_url' => $card->scan_url,
            'claim_url' => $result['claim_url'],
            'whatsapp_url' => $result['whatsapp_url'],
        ]);

        return redirect()
            ->route('qr-card.activate.success', $card->code)
            ->with('success', 'Stand QR berhasil diaktifkan! Silakan tes scan ulang QR sekarang.');
    }

    public function success(
        Request $request,
        string $code,
        CustomerProvisioningService $provisioning,
    ): Response|RedirectResponse {
        $card = QrCard::query()
            ->with(['business.user'])
            ->where('code', strtoupper(trim($code)))
            ->firstOrFail();

        if ($card->status !== QrCard::STATUS_ACTIVE || ! $card->business) {
            return redirect()->route('qr-card.activate.show', $card->code);
        }

        $sessionHandoff = $request->session()->get('qr_handoff_'.$card->code);
        $isStaff = (bool) $request->user()?->isStaff();

        if (! $sessionHandoff && ! $isStaff) {
            return redirect()->route('qr-card.resolve', $card->code);
        }

        $owner = $card->business->user;
        $claimUrl = $sessionHandoff['claim_url'] ?? ($isStaff ? $owner?->claimAccountUrl() : null);
        $whatsappUrl = $sessionHandoff['whatsapp_url'] ?? ($owner ? $provisioning->buildWhatsAppHandoffUrl(
            phone: (string) ($owner->phone ?: $card->business->phone),
            customerName: $owner->name,
            businessName: $card->business->name,
            scanUrl: $card->scan_url,
            claimUrl: $claimUrl,
        ) : null);

        return Inertia::render('Public/QrActivateSuccess', [
            'handoff' => [
                'code' => $card->code,
                'business_id' => $card->business->id,
                'business_name' => $card->business->name,
                'customer_name' => $owner?->name,
                'customer_email' => $owner?->email,
                'customer_phone' => $owner?->phone,
                'scan_url' => $card->scan_url,
                'claim_url' => $claimUrl,
                'whatsapp_url' => $whatsappUrl,
                'order_number' => $sessionHandoff['order_number'] ?? null,
                'amount' => $sessionHandoff['amount'] ?? null,
            ],
            'isStaff' => $isStaff,
        ]);
    }
}
