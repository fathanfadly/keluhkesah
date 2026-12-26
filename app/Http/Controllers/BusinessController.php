<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBusinessRequest;
use App\Http\Requests\UpdateBusinessRequest;
use App\Models\Business;
use App\Models\Order;
use App\Services\PaymentService;
use App\Services\QrCodeService;
use App\Services\SiteConfigService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class BusinessController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        if ($request->user()->isStaff()) {
            return redirect()->route('admin.businesses.index');
        }

        $businesses = $request->user()
            ->businesses()
            ->with('activeQrCard')
            ->withCount(['reviewFeedbacks', 'googleReviews'])
            ->withAvg('reviewFeedbacks', 'rating')
            ->withAvg('googleReviews', 'rating')
            ->latest()
            ->get()
            ->map(function (Business $b) {
                $internalAvg = $b->review_feedbacks_avg_rating
                    ? round((float) $b->review_feedbacks_avg_rating, 1)
                    : null;
                $googleAvg = $b->google_rating
                    ? round((float) $b->google_rating, 1)
                    : ($b->google_reviews_avg_rating ? round((float) $b->google_reviews_avg_rating, 1) : null);

                return [
                    'id' => $b->id,
                    'name' => $b->name,
                    'slug' => $b->slug,
                    'category' => $b->category,
                    'address' => $b->address,
                    'brand_color' => $b->brand_color,
                    'logo_url' => $b->logo_url,
                    'redirect_mode' => $b->redirect_mode,
                    'is_active' => $b->is_active,
                    'payment_status' => $b->payment_status ?: Business::PAYMENT_PAID,
                    'is_unlocked' => $b->isUnlocked(),
                    'acquisition_channel' => $b->acquisition_channel,
                    'smart_qr_code' => $b->activeQrCard?->code,
                    'scans_count' => $b->scans_count,
                    'google_clicks_count' => $b->google_clicks_count,
                    'conversion_rate' => $b->conversion_rate,
                    'feedbacks_count' => (int) $b->review_feedbacks_count,
                    'google_reviews_count' => (int) $b->google_reviews_count,
                    'google_reviews_total' => (int) $b->google_reviews_total,
                    'avg_rating' => $googleAvg ?? $internalAvg,
                    'rating_source' => $googleAvg !== null ? 'google' : ($internalAvg !== null ? 'internal' : null),
                    'public_review_url' => $b->activeQrCard ? $b->activeQrCard->scan_url : $b->public_review_url,
                    'resolved_google_review_url' => $b->resolved_google_review_url,
                    'created_at' => $b->created_at->translatedFormat('d M Y'),
                ];
            });

        return Inertia::render('Businesses/Index', [
            'businesses' => $businesses,
        ]);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        if ($request->user()->isStaff()) {
            return redirect()->route('admin.businesses.index');
        }

        return Inertia::render('Businesses/Create', [
            'categories' => Business::CATEGORIES,
            'brandColors' => Business::BRAND_COLORS,
            'hasPlacesApi' => filled(config('services.google_places.api_key')),
        ]);
    }

    public function store(StoreBusinessRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $logoPath = null;
        if ($request->hasFile('logo')) {
            $logoPath = $request->file('logo')->store('business-logos', 'public');
        }

        $backgroundPath = null;
        if ($request->hasFile('background')) {
            $backgroundPath = $request->file('background')->store('business-backgrounds', 'public');
        }

        $user = $request->user();

        if ($user->isDemo() && $user->businesses()->count() >= 2) {
            return redirect()
                ->route('businesses.index')
                ->with('error', 'Mode Demo dibatasi maksimal 2 contoh usaha. Buat akun permanen untuk mendaftarkan usaha Anda sendiri.');
        }

        $paywallActive = $user->isDemo() || (app(SiteConfigService::class)->webPaywallEnabled() && ! $user->isStaff());
        $usedQuota = false;

        $business = DB::transaction(function () use ($user, $data, $logoPath, $backgroundPath, $paywallActive, &$usedQuota): Business {
            $requiresPayment = $paywallActive;

            if (! $user->isDemo() && $requiresPayment && $user->consumeDigitalQuota(1)) {
                $requiresPayment = false;
                $usedQuota = true;
            }

            return $user->businesses()->create([
                'name' => $data['name'],
                'slug' => Business::generateUniqueSlug($data['name']),
                'category' => $data['category'],
                'address' => $data['address'] ?? null,
                'phone' => $data['phone'] ?? null,
                'google_place_id' => ! empty($data['google_place_id']) ? trim($data['google_place_id']) : null,
                'google_review_url' => ! empty($data['google_review_url']) ? trim($data['google_review_url']) : null,
                'welcome_message' => $data['welcome_message'] ?? 'Terima kasih telah berkunjung! Bagikan pengalaman Anda di Google Review.',
                'brand_color' => $data['brand_color'],
                'logo_path' => $logoPath,
                'background_path' => $backgroundPath,
                'redirect_mode' => $data['redirect_mode'],
                'is_active' => $requiresPayment ? false : ($data['is_active'] ?? true),
                'acquisition_channel' => Business::CHANNEL_WEB_SELF_SERVICE,
                'payment_status' => $requiresPayment ? Business::PAYMENT_UNPAID : Business::PAYMENT_PAID,
                'paid_at' => $requiresPayment ? null : now(),
            ]);
        });

        if ($user->isDemo()) {
            $flashMessage = 'Pratinjau contoh usaha berhasil dibuat di Mode Demo! Buat akun permanen & pilih paket untuk mendapatkan QR Code aktif dan file PDF siap print.';
        } elseif ($usedQuota) {
            $remaining = (int) $user->fresh()->digital_qr_quota;
            $flashMessage = "Usaha berhasil dibuat & langsung AKTIF menggunakan kuota Paket PDF Anda! (Sisa kuota: {$remaining} barcode usaha).";
        } elseif ($paywallActive) {
            $flashMessage = 'Pratinjau Stand QR usaha Anda sudah siap! Pilih paket aktivasi di bawah untuk membuka QR permanen & unduhan PDF siap print.';
        } else {
            $flashMessage = 'Usaha berhasil didaftarkan! QR Code review Google Anda otomatis dibuat dan siap dicetak.';
        }

        return redirect()
            ->route('businesses.qr', $business)
            ->with('success', $flashMessage);
    }

    public function edit(Request $request, Business $business): Response|RedirectResponse
    {
        Gate::authorize('update', $business);

        if ($request->user()->isStaff() && ! $request->routeIs('admin.businesses.edit')) {
            return redirect()->route('admin.businesses.edit', $business);
        }

        return Inertia::render('Businesses/Edit', [
            'business' => $business,
            'categories' => Business::CATEGORIES,
            'brandColors' => Business::BRAND_COLORS,
            'hasPlacesApi' => filled(config('services.google_places.api_key')),
        ]);
    }

    public function update(UpdateBusinessRequest $request, Business $business): RedirectResponse
    {
        $data = $request->validated();

        if (! empty($data['remove_logo']) && $business->logo_path) {
            Storage::disk('public')->delete($business->logo_path);
            $business->logo_path = null;
        }

        if ($request->hasFile('logo')) {
            if ($business->logo_path) {
                Storage::disk('public')->delete($business->logo_path);
            }
            $business->logo_path = $request->file('logo')->store('business-logos', 'public');
        }

        if (! empty($data['remove_background']) && $business->background_path) {
            Storage::disk('public')->delete($business->background_path);
            $business->background_path = null;
        }

        if ($request->hasFile('background')) {
            if ($business->background_path) {
                Storage::disk('public')->delete($business->background_path);
            }
            $business->background_path = $request->file('background')->store('business-backgrounds', 'public');
        }

        $slug = ! empty($data['slug'])
            ? $data['slug']
            : $business->slug;

        $canActivate = $business->isUnlocked() || $request->user()->isStaff();

        $business->fill([
            'name' => $data['name'],
            'slug' => $slug,
            'category' => $data['category'],
            'address' => $data['address'] ?? null,
            'phone' => $data['phone'] ?? null,
            'google_place_id' => ! empty($data['google_place_id']) ? trim($data['google_place_id']) : null,
            'google_review_url' => ! empty($data['google_review_url']) ? trim($data['google_review_url']) : null,
            'welcome_message' => $data['welcome_message'] ?? null,
            'brand_color' => $data['brand_color'],
            'redirect_mode' => $data['redirect_mode'],
            'is_active' => $canActivate ? ($data['is_active'] ?? $business->is_active) : false,
        ]);

        $business->save();

        $targetRoute = $request->user()->isStaff() ? 'admin.businesses.qr' : 'businesses.qr';

        return redirect()
            ->route($targetRoute, $business)
            ->with('success', 'Profil usaha & konfigurasi QR berhasil diperbarui.');
    }

    public function updateBackground(Request $request, Business $business): RedirectResponse
    {
        Gate::authorize('update', $business);

        $validated = $request->validate([
            'background' => ['nullable', 'image', 'max:4096'],
            'remove_background' => ['boolean'],
        ], [
            'background.image' => 'File background harus berupa gambar (PNG, JPG, WebP).',
            'background.max' => 'Ukuran gambar background maksimal 4MB.',
        ]);

        if (! empty($validated['remove_background']) && $business->background_path) {
            Storage::disk('public')->delete($business->background_path);
            $business->background_path = null;
            $business->save();

            return back()->with('success', 'Background khusus berhasil dihapus.');
        }

        if ($request->hasFile('background')) {
            if ($business->background_path) {
                Storage::disk('public')->delete($business->background_path);
            }
            $business->background_path = $request->file('background')->store('business-backgrounds', 'public');
            $business->save();

            return back()->with('success', 'Background Stand QR berhasil disimpan.');
        }

        return back();
    }

    public function destroy(Request $request, Business $business): RedirectResponse
    {
        Gate::authorize('delete', $business);

        if ($business->logo_path) {
            Storage::disk('public')->delete($business->logo_path);
        }

        if ($business->background_path) {
            Storage::disk('public')->delete($business->background_path);
        }

        $business->delete();

        $targetRoute = $request->user()->isStaff() ? 'admin.businesses.index' : 'businesses.index';

        return redirect()
            ->route($targetRoute)
            ->with('success', 'Usaha dan data QR Code berhasil dihapus.');
    }

    public function qr(
        Request $request,
        Business $business,
        QrCodeService $qrCodeService,
        PaymentService $paymentService,
    ): Response|RedirectResponse {
        Gate::authorize('view', $business);

        if ($request->user()->isStaff() && ! $request->routeIs('admin.businesses.qr')) {
            return redirect()->route('admin.businesses.qr', $business);
        }

        // Actively sync Midtrans transaction status when user returns from payment gateway
        $paymentReturnParam = strtolower(trim((string) $request->query('payment', '')));
        if (in_array($paymentReturnParam, ['return', 'pending'], true) && filled(config('sales.payment.midtrans.server_key'))) {
            $returnOrderNumber = trim((string) $request->query('order', ''));
            $pendingOrder = $returnOrderNumber !== ''
                ? $business->orders()->where('order_number', $returnOrderNumber)->first()
                : $business->orders()->where('status', Order::STATUS_PENDING)->latest()->first();

            if ($pendingOrder) {
                if ($pendingOrder->status === Order::STATUS_PAID || $paymentService->syncMidtransTransactionStatus($pendingOrder)) {
                    $paidOrder = $pendingOrder->fresh(['user']);
                    $remaining = (int) ($paidOrder->user?->digital_qr_quota ?? 0);
                    $bonusText = $remaining > 0 ? " Sisa kuota barcode usaha Anda: {$remaining} slot." : '';

                    return redirect()
                        ->route('businesses.qr', [
                            'business' => $business->id,
                            'payment' => 'success',
                            'order' => $paidOrder->order_number,
                        ])
                        ->with(
                            'success',
                            $paidOrder->isPhysicalNfc()
                                ? "Pembayaran {$paidOrder->order_number} LUNAS! QR & PDF digital langsung aktif, dan Stand Akrilik + NFC Anda masuk antrean cetak & pengiriman.{$bonusText}"
                                : "Pembayaran {$paidOrder->order_number} LUNAS! File PDF siap print sudah terbuka.{$bonusText}"
                        );
                }
            }
        }

        $business->load(['activeQrCard', 'latestOrder.qrCard']);
        $business->loadCount('reviewFeedbacks');
        $business->loadAvg('reviewFeedbacks', 'rating');

        $recentFeedbacks = $business->reviewFeedbacks()
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn ($fb) => [
                'id' => $fb->id,
                'reviewer_name' => $fb->reviewer_name ?: 'Pelanggan Anonim',
                'rating' => $fb->rating,
                'comment' => $fb->comment,
                'redirected_to_google' => $fb->redirected_to_google,
                'created_at_human' => $fb->created_at->diffForHumans(),
            ]);

        $effectiveScanUrl = $business->activeQrCard
            ? $business->activeQrCard->scan_url
            : $business->public_review_url;

        $isDemoUser = (bool) $request->user()?->isDemo();
        $isUnlocked = ! $isDemoUser && ($business->isUnlocked() || (bool) $request->user()?->isStaff());
        $latestOrder = $business->latestOrder;

        // Security: Never expose the real scannable QR SVG to unpaid or demo accounts (prevents screenshot theft)
        $qrEncodedUrl = $isUnlocked ? $effectiveScanUrl : route('register', ['ref' => 'qr-locked']);

        $physicalOrder = $business->orders()
            ->with('qrCard')
            ->where(function ($q) {
                $q->where('fulfillment_type', Order::FULFILLMENT_TYPE_PHYSICAL_NFC)
                    ->orWhereIn('plan_code', ['acrylic_nfc', 'acrylic_nfc_single', 'acrylic_stand']);
            })
            ->whereIn('status', [Order::STATUS_PAID, Order::STATUS_WAITING_VERIFICATION, Order::STATUS_PENDING])
            ->latest()
            ->first();

        $serializeOrder = function (?Order $order) use ($effectiveScanUrl): ?array {
            if (! $order) {
                return null;
            }

            return [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'plan_code' => $order->plan_code,
                'amount' => $order->amount,
                'quota_granted' => (int) $order->quota_granted,
                'status' => $order->status,
                'payment_method' => $order->payment_method,
                'payment_url' => $order->payment_url,
                'payment_proof_note' => $order->payment_proof_note,
                'payment_proof_url' => $order->paymentProofUrl(),
                'fulfillment_type' => $order->fulfillment_type,
                'fulfillment_status' => $order->fulfillment_status,
                'is_physical_nfc' => $order->isPhysicalNfc(),
                'shipping_name' => $order->shipping_name,
                'shipping_phone' => $order->shipping_phone,
                'shipping_address' => $order->shipping_address,
                'shipping_city' => $order->shipping_city,
                'shipping_postal_code' => $order->shipping_postal_code,
                'shipping_notes' => $order->shipping_notes,
                'shipping_courier' => $order->shipping_courier,
                'shipping_tracking_number' => $order->shipping_tracking_number,
                'nfc_url' => $order->qrCard?->scan_url ?: $effectiveScanUrl,
                'paid_at_human' => $order->paid_at?->translatedFormat('d M Y, H:i').' WIB',
                'shipped_at_human' => $order->shipped_at?->translatedFormat('d M Y, H:i').' WIB',
                'created_at_human' => $order->created_at?->diffForHumans(),
            ];
        };

        $siteConfig = app(SiteConfigService::class);
        $validPaymentStates = ['return', 'pending', 'failed', 'success'];

        return Inertia::render('Businesses/QrStand', [
            'business' => [
                'id' => $business->id,
                'name' => $business->name,
                'slug' => $business->slug,
                'category' => $business->category,
                'address' => $business->address,
                'phone' => $business->phone,
                'welcome_message' => $business->welcome_message,
                'brand_color' => $business->brand_color,
                'logo_url' => $business->logo_url,
                'background_url' => $business->background_url,
                'redirect_mode' => $business->redirect_mode,
                'is_active' => $business->is_active,
                'payment_status' => $business->payment_status ?: Business::PAYMENT_PAID,
                'is_unlocked' => $isUnlocked,
                'acquisition_channel' => $business->acquisition_channel,
                'smart_qr_code' => $business->activeQrCard?->code,
                'scans_count' => $business->scans_count,
                'google_clicks_count' => $business->google_clicks_count,
                'conversion_rate' => $business->conversion_rate,
                'feedbacks_count' => (int) $business->review_feedbacks_count,
                'avg_rating' => $business->review_feedbacks_avg_rating
                    ? round((float) $business->review_feedbacks_avg_rating, 1)
                    : null,
                'public_review_url' => $isUnlocked ? $effectiveScanUrl : null,
                'preview_review_url' => $business->public_review_url.'?preview=1',
                'resolved_google_review_url' => $business->resolved_google_review_url,
            ],
            'qrSvg' => $qrCodeService->generateSvg($qrEncodedUrl, 320, '#111827'),
            'qrSvgBranded' => $qrCodeService->generateSvg($qrEncodedUrl, 320, $business->brand_color),
            'pngAvailable' => extension_loaded('imagick'),
            'recentFeedbacks' => $recentFeedbacks,
            'salesPlans' => array_values($siteConfig->activePlans()),
            'paymentDriver' => $siteConfig->paymentDriver(),
            'midtransPaymentScope' => $siteConfig->midtransPaymentScope(),
            'paymentReturnState' => in_array($paymentReturnParam, $validPaymentStates, true) ? $paymentReturnParam : null,
            'manualPayment' => $siteConfig->manualPaymentInfo(),
            'latestOrder' => $serializeOrder($latestOrder),
            'physicalOrder' => $serializeOrder($physicalOrder),
        ]);
    }

    public function downloadQr(Request $request, Business $business, QrCodeService $qrCodeService): HttpResponse
    {
        Gate::authorize('view', $business);

        if ($request->user()?->isDemo() || (! $business->isUnlocked() && ! $request->user()?->isStaff())) {
            abort(403, 'Selesaikan pembayaran aktivasi terlebih dahulu untuk mengunduh file QR Code.');
        }

        $business->load('activeQrCard');
        $effectiveScanUrl = $business->activeQrCard
            ? $business->activeQrCard->scan_url
            : $business->public_review_url;

        $format = strtolower((string) $request->query('format', 'svg'));
        $colorMode = strtolower((string) $request->query('color', 'dark'));
        $fgHex = $colorMode === 'brand' ? $business->brand_color : '#111827';
        $filename = 'qr-review-'.$business->slug;

        if ($format === 'png') {
            $png = $qrCodeService->generatePng($effectiveScanUrl, 900, $fgHex);

            if ($png !== null) {
                return response($png, 200, [
                    'Content-Type' => 'image/png',
                    'Content-Disposition' => 'attachment; filename="'.$filename.'.png"',
                ]);
            }
        }

        $svg = $qrCodeService->generateSvg($effectiveScanUrl, 600, $fgHex);

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.svg"',
        ]);
    }
}
