<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBusinessRequest;
use App\Http\Requests\UpdateBusinessRequest;
use App\Models\Business;
use App\Services\QrCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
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

        $requiresPayment = (bool) config('sales.web_paywall_enabled', true)
            && ! $request->user()->isStaff();

        $business = $request->user()->businesses()->create([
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

        $flashMessage = $requiresPayment
            ? 'Pratinjau Stand QR usaha Anda sudah siap! Selesaikan pembayaran aktivasi untuk membuka kunci unduhan HD & mengaktifkan scan pelanggan.'
            : 'Usaha berhasil didaftarkan! QR Code review Google Anda otomatis dibuat dan siap dicetak.';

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

    public function qr(Request $request, Business $business, QrCodeService $qrCodeService): Response|RedirectResponse
    {
        Gate::authorize('view', $business);

        if ($request->user()->isStaff() && ! $request->routeIs('admin.businesses.qr')) {
            return redirect()->route('admin.businesses.qr', $business);
        }

        $business->load(['activeQrCard', 'latestOrder']);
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

        $isUnlocked = $business->isUnlocked() || (bool) $request->user()?->isStaff();
        $latestOrder = $business->latestOrder;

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
                'public_review_url' => $effectiveScanUrl,
                'resolved_google_review_url' => $business->resolved_google_review_url,
            ],
            'qrSvg' => $qrCodeService->generateSvg($effectiveScanUrl, 320, '#111827'),
            'qrSvgBranded' => $qrCodeService->generateSvg($effectiveScanUrl, 320, $business->brand_color),
            'pngAvailable' => extension_loaded('imagick'),
            'recentFeedbacks' => $recentFeedbacks,
            'salesPlans' => array_values(config('sales.plans', [])),
            'paymentDriver' => (string) config('sales.payment.driver', 'manual'),
            'manualPayment' => config('sales.payment.manual'),
            'canSimulateWebhook' => ! app()->isProduction(),
            'latestOrder' => $latestOrder ? [
                'id' => $latestOrder->id,
                'order_number' => $latestOrder->order_number,
                'plan_code' => $latestOrder->plan_code,
                'amount' => $latestOrder->amount,
                'status' => $latestOrder->status,
                'payment_method' => $latestOrder->payment_method,
                'payment_url' => $latestOrder->payment_url,
                'payment_proof_note' => $latestOrder->payment_proof_note,
                'created_at_human' => $latestOrder->created_at?->diffForHumans(),
            ] : null,
        ]);
    }

    public function downloadQr(Request $request, Business $business, QrCodeService $qrCodeService): HttpResponse
    {
        Gate::authorize('view', $business);

        if (! $business->isUnlocked() && ! $request->user()?->isStaff()) {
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
