<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\GoogleReview;
use App\Services\ComplaintInsightService;
use App\Services\GoogleReviewSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ReviewInsightController extends Controller
{
    public function __construct(
        protected GoogleReviewSyncService $syncService,
        protected ComplaintInsightService $insightService,
    ) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user->isStaff()) {
            return redirect()->route('admin.businesses.index');
        }

        $businesses = $user->businesses()
            ->withCount(['googleReviews', 'reviewFeedbacks'])
            ->latest()
            ->get();

        $requestedBusinessId = $request->integer('business');
        $selectedBusiness = $requestedBusinessId
            ? $businesses->firstWhere('id', $requestedBusinessId)
            : $businesses->first();

        if ($selectedBusiness === null && $businesses->isNotEmpty()) {
            $selectedBusiness = $businesses->first();
        }

        $reviews = collect();
        $ratingDistribution = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        $latestInsight = null;
        $stats = [
            'google_rating' => null,
            'google_reviews_total' => 0,
            'stored_google_count' => 0,
            'internal_feedback_count' => 0,
            'total_stored_reviews' => 0,
            'complaints_count' => 0,
            'complaints_percentage' => 0.0,
            'stored_avg_rating' => null,
            'sentiment' => ['positive' => 0, 'neutral' => 0, 'negative' => 0],
        ];

        if ($selectedBusiness) {
            $googleReviews = $selectedBusiness->googleReviews()
                ->orderByRaw('COALESCE(published_at, created_at) DESC')
                ->limit(150)
                ->get()
                ->map(fn (GoogleReview $r) => [
                    'id' => 'g-'.$r->id,
                    'raw_id' => $r->id,
                    'origin' => 'google',
                    'source' => $r->source,
                    'author_name' => $r->author_name,
                    'author_photo_url' => $r->author_photo_url,
                    'rating' => $r->rating,
                    'comment' => $r->comment,
                    'owner_reply' => $r->owner_reply,
                    'time_label' => $r->relative_time ?: ($r->published_at ?? $r->created_at)->diffForHumans(),
                    'sort_timestamp' => ($r->published_at ?? $r->created_at)->getTimestamp(),
                    'can_delete' => true,
                ]);

            $internalFeedbacks = $selectedBusiness->reviewFeedbacks()
                ->latest()
                ->limit(100)
                ->get()
                ->map(fn ($fb) => [
                    'id' => 'f-'.$fb->id,
                    'raw_id' => $fb->id,
                    'origin' => 'internal',
                    'source' => 'qr_scan',
                    'author_name' => $fb->reviewer_name ?: 'Pelanggan Anonim',
                    'author_photo_url' => null,
                    'rating' => (int) $fb->rating,
                    'comment' => $fb->comment,
                    'owner_reply' => null,
                    'time_label' => $fb->created_at->diffForHumans(),
                    'sort_timestamp' => $fb->created_at->getTimestamp(),
                    'can_delete' => false,
                ]);

            $reviews = $googleReviews
                ->concat($internalFeedbacks)
                ->sortByDesc('sort_timestamp')
                ->values();

            foreach ($reviews as $review) {
                $star = max(1, min(5, (int) $review['rating']));
                $ratingDistribution[$star]++;
            }

            $totalStored = $reviews->count();
            $complaintsCount = $reviews->filter(fn (array $r) => $r['rating'] <= 3)->count();
            $positiveCount = $reviews->filter(fn (array $r) => $r['rating'] >= 4)->count();
            $neutralCount = $reviews->filter(fn (array $r) => $r['rating'] === 3)->count();
            $negativeCount = $reviews->filter(fn (array $r) => $r['rating'] <= 2)->count();

            $stats = [
                'google_rating' => $selectedBusiness->google_rating,
                'google_reviews_total' => (int) $selectedBusiness->google_reviews_total,
                'stored_google_count' => $googleReviews->count(),
                'internal_feedback_count' => $internalFeedbacks->count(),
                'total_stored_reviews' => $totalStored,
                'complaints_count' => $complaintsCount,
                'complaints_percentage' => $totalStored > 0 ? round(($complaintsCount / $totalStored) * 100, 1) : 0.0,
                'stored_avg_rating' => $totalStored > 0 ? round((float) $reviews->avg('rating'), 1) : null,
                'sentiment' => [
                    'positive' => $positiveCount,
                    'neutral' => $neutralCount,
                    'negative' => $negativeCount,
                ],
            ];

            $insightModel = $selectedBusiness->latestReviewInsight()->first();
            if ($insightModel) {
                $latestInsight = [
                    'id' => $insightModel->id,
                    'engine' => $insightModel->engine,
                    'model_name' => $insightModel->model_name,
                    'analyzed_reviews_count' => $insightModel->analyzed_reviews_count,
                    'complaint_reviews_count' => $insightModel->complaint_reviews_count,
                    'average_rating' => $insightModel->average_rating,
                    'executive_summary' => $insightModel->executive_summary,
                    'top_complaints' => $insightModel->top_complaints ?? [],
                    'strengths' => $insightModel->strengths ?? [],
                    'action_recommendations' => $insightModel->action_recommendations ?? [],
                    'sentiment_breakdown' => $insightModel->sentiment_breakdown ?? [],
                    'generated_at_human' => $insightModel->generated_at?->diffForHumans(),
                    'generated_at_formatted' => $insightModel->generated_at?->translatedFormat('d M Y, H:i'),
                ];
            }
        }

        $pendingLocations = $selectedBusiness
            ? $request->session()->get("gbp_pending_locations.{$selectedBusiness->id}", [])
            : [];

        return Inertia::render('Reviews/Index', [
            'businesses' => $businesses->map(fn (Business $b) => [
                'id' => $b->id,
                'name' => $b->name,
                'slug' => $b->slug,
                'category' => $b->category,
                'brand_color' => $b->brand_color,
                'google_place_id' => $b->google_place_id,
                'google_rating' => $b->google_rating,
                'google_reviews_total' => (int) $b->google_reviews_total,
                'google_sync_provider' => $b->google_sync_provider,
                'google_sync_error' => $b->google_sync_error,
                'google_last_synced_human' => $b->google_last_synced_at?->diffForHumans(),
                'google_reviews_count' => (int) $b->google_reviews_count,
                'review_feedbacks_count' => (int) $b->review_feedbacks_count,
                'resolved_google_review_url' => $b->resolved_google_review_url,
                'is_gbp_connected' => $b->isGoogleBusinessConnected(),
                'google_oauth_email' => $b->google_oauth_email,
                'google_gbp_location_title' => $b->google_gbp_location_title,
                'google_gbp_connected_human' => $b->google_gbp_connected_at?->diffForHumans(),
            ])->values(),
            'selectedBusinessId' => $selectedBusiness?->id,
            'pendingLocations' => array_values(is_array($pendingLocations) ? $pendingLocations : []),
            'stats' => $stats,
            'ratingDistribution' => $ratingDistribution,
            'latestInsight' => $latestInsight,
            'reviews' => $reviews,
            'providerStatus' => $this->syncService->providerStatus(),
            'engineStatus' => $this->insightService->engineStatus(),
        ]);
    }

    public function sync(Request $request, Business $business): RedirectResponse
    {
        Gate::authorize('update', $business);

        $validated = $request->validate([
            'provider' => ['nullable', 'in:auto,google_business_profile,google_places,serpapi'],
            'auto_analyze' => ['nullable', 'boolean'],
        ]);

        try {
            $result = $this->syncService->sync($business, $validated['provider'] ?? 'auto');

            $shouldAnalyze = array_key_exists('auto_analyze', $validated)
                ? (bool) $validated['auto_analyze']
                : true;

            if ($shouldAnalyze && ($result['fetched_count'] > 0 || $business->googleReviews()->exists())) {
                $this->insightService->generate($business);
            }

            $providerLabel = match ($result['provider']) {
                GoogleReviewSyncService::PROVIDER_GOOGLE_BUSINESS_PROFILE => 'Google Business Profile (OAuth)',
                GoogleReviewSyncService::PROVIDER_SERPAPI => 'SerpAPI',
                default => 'Google Places API',
            };

            return redirect()
                ->route('reviews.index', ['business' => $business->id])
                ->with(
                    'success',
                    sprintf(
                        'Sinkronisasi %s berhasil! %d ulasan ditarik (%d baru, %d diperbarui)%s.',
                        $providerLabel,
                        $result['fetched_count'],
                        $result['created_count'],
                        $result['updated_count'],
                        $result['google_rating'] ? " · Rating Google {$result['google_rating']}/5.0" : ''
                    )
                );
        } catch (Throwable $e) {
            return redirect()
                ->route('reviews.index', ['business' => $business->id])
                ->with('error', $e->getMessage());
        }
    }

    public function analyze(Request $request, Business $business): RedirectResponse
    {
        Gate::authorize('update', $business);

        $validated = $request->validate([
            'engine' => ['nullable', 'in:auto,gemini,openai,local'],
        ]);

        $result = $this->insightService->generate($business, $validated['engine'] ?? 'auto');
        $insight = $result['insight'];

        $engineLabel = match ($insight->engine) {
            ComplaintInsightService::ENGINE_GEMINI => 'AI Gemini',
            ComplaintInsightService::ENGINE_OPENAI => 'AI OpenAI',
            default => 'Analisis Lokal Otomatis',
        };

        $message = "Rangkuman keluh kesah berhasil diperbarui menggunakan {$engineLabel} ({$insight->analyzed_reviews_count} ulasan dianalisis).";
        if ($result['used_fallback']) {
            $message .= ' (Fallback ke analisis lokal karena panggilan AI gagal: '.$result['fallback_reason'].')';
        }

        return redirect()
            ->route('reviews.index', ['business' => $business->id])
            ->with('success', $message);
    }

    public function import(Request $request, Business $business): RedirectResponse
    {
        Gate::authorize('update', $business);

        $validated = $request->validate([
            'mode' => ['required', 'in:sample,single,bulk'],
            'author_name' => ['nullable', 'string', 'max:120'],
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'relative_time' => ['nullable', 'string', 'max:80'],
            'bulk_text' => ['nullable', 'string', 'max:30000'],
            'google_rating' => ['nullable', 'numeric', 'min:1', 'max:5'],
            'google_reviews_total' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ]);

        $overrideRating = isset($validated['google_rating']) && $validated['google_rating'] !== null
            ? (float) $validated['google_rating']
            : null;
        $overrideTotal = isset($validated['google_reviews_total']) && $validated['google_reviews_total'] !== null
            ? (int) $validated['google_reviews_total']
            : null;

        if ($validated['mode'] === 'sample') {
            $counts = $this->syncService->seedSampleReviews($business);
            $this->insightService->generate($business);

            return redirect()
                ->route('reviews.index', ['business' => $business->id])
                ->with(
                    'success',
                    "Data contoh ulasan Google berhasil dimuat ({$counts['created_count']} baru) dan Rangkuman Keluh Kesah langsung dibuat!"
                );
        }

        if ($validated['mode'] === 'single') {
            if (empty($validated['rating'])) {
                return redirect()
                    ->route('reviews.index', ['business' => $business->id])
                    ->with('error', 'Pilih rating bintang (1–5) terlebih dahulu.');
            }

            $counts = $this->syncService->importReviews(
                $business,
                [[
                    'author_name' => $validated['author_name'] ?: 'Pelanggan Google',
                    'rating' => (int) $validated['rating'],
                    'comment' => $validated['comment'] ?? '',
                    'relative_time' => $validated['relative_time'] ?: 'Baru ditambahkan',
                ]],
                $overrideRating,
                $overrideTotal,
            );

            $this->insightService->generate($business);

            return redirect()
                ->route('reviews.index', ['business' => $business->id])
                ->with('success', "1 ulasan Google berhasil disimpan ({$counts['created_count']} baru) dan rangkuman diperbarui.");
        }

        // Bulk mode: supports JSON array OR line format "rating | nama | komentar"
        $rawBulk = trim((string) ($validated['bulk_text'] ?? ''));
        if ($rawBulk === '') {
            return redirect()
                ->route('reviews.index', ['business' => $business->id])
                ->with('error', 'Tempelkan daftar ulasan (JSON atau format baris) terlebih dahulu.');
        }

        $parsedItems = $this->parseBulkReviews($rawBulk);
        if (empty($parsedItems)) {
            return redirect()
                ->route('reviews.index', ['business' => $business->id])
                ->with('error', 'Format teks impor tidak terbaca. Gunakan format: "2 | Budi | Pelayanan agak lama" per baris atau JSON array.');
        }

        $counts = $this->syncService->importReviews($business, $parsedItems, $overrideRating, $overrideTotal);
        $this->insightService->generate($business);

        return redirect()
            ->route('reviews.index', ['business' => $business->id])
            ->with(
                'success',
                sprintf(
                    'Berhasil mengimpor %d ulasan (%d baru, %d diperbarui) dan memperbarui rangkuman keluh kesah.',
                    count($parsedItems),
                    $counts['created_count'],
                    $counts['updated_count']
                )
            );
    }

    public function destroyReview(Business $business, GoogleReview $googleReview): RedirectResponse
    {
        Gate::authorize('update', $business);

        if ($googleReview->business_id !== $business->id) {
            abort(404);
        }

        $googleReview->delete();

        return redirect()
            ->route('reviews.index', ['business' => $business->id])
            ->with('success', 'Ulasan berhasil dihapus.');
    }

    /**
     * Parse either JSON array or pipe-delimited lines ("rating | nama | komentar").
     *
     * @return array<int, array{author_name: string, rating: int, comment: string}>
     */
    protected function parseBulkReviews(string $raw): array
    {
        if (str_starts_with($raw, '[')) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return collect($decoded)
                    ->filter(fn ($row) => is_array($row) && isset($row['rating']))
                    ->map(fn ($row) => [
                        'author_name' => (string) ($row['author_name'] ?? $row['author'] ?? $row['name'] ?? 'Pelanggan Google'),
                        'rating' => max(1, min(5, (int) $row['rating'])),
                        'comment' => (string) ($row['comment'] ?? $row['text'] ?? $row['snippet'] ?? ''),
                        'relative_time' => isset($row['relative_time']) ? (string) $row['relative_time'] : null,
                    ])
                    ->values()
                    ->all();
            }
        }

        $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        $items = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $parts = array_map('trim', explode('|', $line, 3));
            if (count($parts) === 3 && is_numeric($parts[0])) {
                $items[] = [
                    'rating' => max(1, min(5, (int) $parts[0])),
                    'author_name' => $parts[1] !== '' ? $parts[1] : 'Pelanggan Google',
                    'comment' => $parts[2],
                ];
            } elseif (count($parts) === 2 && is_numeric($parts[0])) {
                $items[] = [
                    'rating' => max(1, min(5, (int) $parts[0])),
                    'author_name' => 'Pelanggan Google',
                    'comment' => $parts[1],
                ];
            }
        }

        return $items;
    }
}
