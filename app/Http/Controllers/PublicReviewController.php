<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\QrScan;
use App\Models\ReviewFeedback;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PublicReviewController extends Controller
{
    public function demoShowcase(): Response
    {
        return Inertia::render('Public/ReviewPage', [
            'business' => [
                'id' => 0,
                'name' => 'Kopi Senja Nusantara (Contoh)',
                'slug' => 'demo-showcase',
                'category' => 'Cafe & Restoran',
                'address' => 'Jl. Kemang Raya No. 48, Jakarta Selatan',
                'phone' => null,
                'welcome_message' => 'Ini adalah contoh tampilan halaman yang dilihat pelanggan Anda saat memindai QR Code atau menempelkan HP ke Stand NFC '.app(\App\Services\SiteConfigService::class)->get('brand_name', config('app.name')).'.',
                'brand_color' => '#065F46',
                'logo_url' => null,
                'background_url' => null,
                'resolved_google_review_url' => 'https://search.google.com/local/writereview?placeid=ChIJLbFk59L1aS4RyLzp4OHWKj0',
                'redirect_mode' => 'landing',
            ],
            'scanId' => null,
            'isPreview' => true,
        ]);
    }

    public function show(Request $request, string $slug): Response|RedirectResponse
    {
        $business = Business::query()->with('user')->where('slug', $slug)->firstOrFail();

        return $this->renderBusiness($request, $business);
    }

    public function renderBusiness(Request $request, Business $business): Response|RedirectResponse
    {
        $business->loadMissing('user');

        $viewer = $request->user();
        $isOwnerOrStaff = $viewer && ((int) $viewer->id === (int) $business->user_id || $viewer->isStaff());

        // Preview bypass is STRICTLY restricted to the authenticated owner or admin/staff — never public guests
        $isPreview = $request->boolean('preview') && $isOwnerOrStaff;

        $isDemoBusiness = (bool) $business->user?->isDemo();
        $isPubliclyActive = ! $isDemoBusiness && $business->is_active && $business->isUnlocked();

        if (! $isPubliclyActive && ! $isPreview) {
            return Inertia::render('Public/InactiveBusiness', [
                'businessName' => $business->name,
            ]);
        }

        $scan = null;

        if (! $isPreview) {
            $scan = $business->qrScans()->create([
                'ip_hash' => $request->ip() ? hash('sha256', $request->ip().'|'.config('app.key')) : null,
                'device_type' => QrScan::detectDeviceType($request->userAgent()),
                'user_agent' => substr((string) $request->userAgent(), 0, 500),
                'referer' => $request->headers->get('referer'),
            ]);

            $business->increment('scans_count');
        }

        // Direct redirect mode: immediately forward scanned user to Google Review page
        if ($business->redirect_mode === 'direct' && ! $isPreview && $business->resolved_google_review_url) {
            if ($scan) {
                $scan->update([
                    'clicked_google' => true,
                    'clicked_google_at' => now(),
                ]);
            }
            $business->increment('google_clicks_count');

            return redirect()->away($business->resolved_google_review_url);
        }

        return Inertia::render('Public/ReviewPage', [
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
                'resolved_google_review_url' => $business->resolved_google_review_url,
                'redirect_mode' => $business->redirect_mode,
            ],
            'scanId' => $scan?->id,
            'isPreview' => $isPreview,
        ]);
    }

    public function trackGoogleClick(Request $request, string $slug): JsonResponse
    {
        $business = Business::query()->where('slug', $slug)->firstOrFail();

        $validated = $request->validate([
            'scan_id' => ['nullable', 'integer'],
            'is_preview' => ['boolean'],
        ]);

        if (empty($validated['is_preview'])) {
            $shouldIncrement = true;

            if (! empty($validated['scan_id'])) {
                $scan = QrScan::query()
                    ->where('id', $validated['scan_id'])
                    ->where('business_id', $business->id)
                    ->first();

                if ($scan) {
                    $shouldIncrement = ! $scan->clicked_google;
                    $scan->update([
                        'clicked_google' => true,
                        'clicked_google_at' => now(),
                    ]);
                }
            }

            if ($shouldIncrement) {
                $business->increment('google_clicks_count');
            }
        }

        return response()->json([
            'ok' => true,
            'google_review_url' => $business->resolved_google_review_url,
        ]);
    }

    public function submitFeedback(Request $request, string $slug): JsonResponse
    {
        $business = Business::query()->where('slug', $slug)->firstOrFail();

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'reviewer_name' => ['nullable', 'string', 'max:120'],
            'comment' => ['nullable', 'string', 'max:1500'],
            'scan_id' => ['nullable', 'integer'],
            'redirect_to_google' => ['boolean'],
            'is_preview' => ['boolean'],
        ], [
            'rating.required' => 'Pilih jumlah bintang terlebih dahulu.',
            'rating.min' => 'Rating minimal 1 bintang.',
            'rating.max' => 'Rating maksimal 5 bintang.',
        ]);

        $redirectToGoogle = (bool) ($validated['redirect_to_google'] ?? false);

        if (empty($validated['is_preview'])) {
            $scan = null;
            if (! empty($validated['scan_id'])) {
                $scan = QrScan::query()
                    ->where('id', $validated['scan_id'])
                    ->where('business_id', $business->id)
                    ->first();
            }

            ReviewFeedback::create([
                'business_id' => $business->id,
                'qr_scan_id' => $scan?->id,
                'reviewer_name' => ! empty($validated['reviewer_name']) ? trim($validated['reviewer_name']) : null,
                'rating' => $validated['rating'],
                'comment' => ! empty($validated['comment']) ? trim($validated['comment']) : null,
                'redirected_to_google' => $redirectToGoogle,
            ]);

            if ($redirectToGoogle) {
                $shouldIncrement = true;

                if ($scan) {
                    $shouldIncrement = ! $scan->clicked_google;
                    $scan->update([
                        'clicked_google' => true,
                        'clicked_google_at' => now(),
                    ]);
                }

                if ($shouldIncrement) {
                    $business->increment('google_clicks_count');
                }
            }
        }

        return response()->json([
            'ok' => true,
            'google_review_url' => $business->resolved_google_review_url,
        ]);
    }
}
