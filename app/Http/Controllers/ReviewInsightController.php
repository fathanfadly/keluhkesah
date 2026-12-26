<?php

namespace App\Http\Controllers;

use App\Jobs\AnalyzeBusinessReviewsJob;
use App\Jobs\SyncGoogleReviewsJob;
use App\Models\Business;
use App\Models\GoogleReview;
use App\Services\ComplaintInsightService;
use App\Services\GoogleReviewSyncService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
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

        $tab = $request->query('tab') === 'list' ? 'list' : 'summary';
        $quickFilter = in_array($request->query('quick'), ['all', 'complaints', 'positive'], true)
            ? (string) $request->query('quick')
            : 'all';
        $starFilter = in_array((string) $request->query('star'), ['1', '2', '3', '4', '5'], true)
            ? (string) $request->query('star')
            : 'all';
        $sourceFilter = in_array($request->query('source'), ['all', 'google', 'internal'], true)
            ? (string) $request->query('source')
            : 'all';
        $search = trim((string) $request->query('q', ''));

        $reviewsPaginator = new LengthAwarePaginator([], 0, 15, 1, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);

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
            // Exact SQL aggregates across ALL reviews (never truncated at 150)
            $googleDist = DB::table('google_reviews')
                ->selectRaw('rating, COUNT(*) as cnt')
                ->where('business_id', $selectedBusiness->id)
                ->groupBy('rating')
                ->pluck('cnt', 'rating');

            $internalDist = DB::table('review_feedbacks')
                ->selectRaw('rating, COUNT(*) as cnt')
                ->where('business_id', $selectedBusiness->id)
                ->groupBy('rating')
                ->pluck('cnt', 'rating');

            $storedGoogleCount = 0;
            $internalFeedbackCount = 0;
            $ratingWeightedSum = 0;

            for ($star = 1; $star <= 5; $star++) {
                $gCount = (int) ($googleDist[$star] ?? 0);
                $fCount = (int) ($internalDist[$star] ?? 0);
                $storedGoogleCount += $gCount;
                $internalFeedbackCount += $fCount;
                $ratingDistribution[$star] = $gCount + $fCount;
                $ratingWeightedSum += ($gCount + $fCount) * $star;
            }

            $totalStored = $storedGoogleCount + $internalFeedbackCount;
            $positiveCount = $ratingDistribution[5] + $ratingDistribution[4];
            $neutralCount = $ratingDistribution[3];
            $negativeCount = $ratingDistribution[2] + $ratingDistribution[1];
            $complaintsCount = $neutralCount + $negativeCount;

            $stats = [
                'google_rating' => $selectedBusiness->google_rating,
                'google_reviews_total' => (int) $selectedBusiness->google_reviews_total,
                'stored_google_count' => $storedGoogleCount,
                'internal_feedback_count' => $internalFeedbackCount,
                'total_stored_reviews' => $totalStored,
                'complaints_count' => $complaintsCount,
                'complaints_percentage' => $totalStored > 0 ? round(($complaintsCount / $totalStored) * 100, 1) : 0.0,
                'stored_avg_rating' => $totalStored > 0 ? round($ratingWeightedSum / $totalStored, 1) : null,
                'sentiment' => [
                    'positive' => $positiveCount,
                    'neutral' => $neutralCount,
                    'negative' => $negativeCount,
                ],
            ];

            // Server-side unified paginated reviews query (Google + Internal Scan QR)
            $googleSub = DB::table('google_reviews')
                ->where('business_id', $selectedBusiness->id)
                ->selectRaw("
                    id as raw_id,
                    CAST('google' AS TEXT) as origin,
                    CAST(source AS TEXT) as source,
                    CAST(author_name AS TEXT) as author_name,
                    CAST(author_photo_url AS TEXT) as author_photo_url,
                    CAST(rating AS INTEGER) as rating,
                    CAST(comment AS TEXT) as comment,
                    CAST(owner_reply AS TEXT) as owner_reply,
                    CAST(relative_time AS TEXT) as relative_time,
                    COALESCE(published_at, created_at) as sort_at
                ");

            $internalSub = DB::table('review_feedbacks')
                ->where('business_id', $selectedBusiness->id)
                ->selectRaw("
                    id as raw_id,
                    CAST('internal' AS TEXT) as origin,
                    CAST('qr_scan' AS TEXT) as source,
                    CAST(COALESCE(NULLIF(reviewer_name, ''), 'Pelanggan Anonim') AS TEXT) as author_name,
                    CAST(NULL AS TEXT) as author_photo_url,
                    CAST(rating AS INTEGER) as rating,
                    CAST(comment AS TEXT) as comment,
                    CAST(NULL AS TEXT) as owner_reply,
                    CAST(NULL AS TEXT) as relative_time,
                    created_at as sort_at
                ");

            $unionQuery = $googleSub->unionAll($internalSub);

            $reviewsPaginator = DB::query()
                ->fromSub($unionQuery, 'unified_reviews')
                ->when($sourceFilter !== 'all', fn ($q) => $q->where('origin', $sourceFilter))
                ->when($starFilter !== 'all', function ($q) use ($starFilter): void {
                    $q->where('rating', (int) $starFilter);
                }, function ($q) use ($quickFilter): void {
                    if ($quickFilter === 'complaints') {
                        $q->where('rating', '<=', 3);
                    } elseif ($quickFilter === 'positive') {
                        $q->where('rating', '>=', 4);
                    }
                })
                ->when($search !== '', function ($q) use ($search): void {
                    $like = '%'.mb_strtolower($search).'%';
                    $q->where(function ($sub) use ($like): void {
                        $sub->whereRaw('LOWER(COALESCE(author_name, \'\')) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(comment, \'\')) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(owner_reply, \'\')) LIKE ?', [$like]);
                    });
                })
                ->orderByDesc('sort_at')
                ->orderByDesc('raw_id')
                ->paginate(15)
                ->withQueryString()
                ->through(function (object $row): array {
                    $isGoogle = $row->origin === 'google';
                    $sortAt = $row->sort_at ? Carbon::parse($row->sort_at) : null;

                    return [
                        'id' => ($isGoogle ? 'g-' : 'f-').$row->raw_id,
                        'raw_id' => (int) $row->raw_id,
                        'origin' => $row->origin,
                        'source' => $row->source,
                        'author_name' => $row->author_name,
                        'author_photo_url' => $row->author_photo_url,
                        'rating' => (int) $row->rating,
                        'comment' => $row->comment,
                        'owner_reply' => $row->owner_reply,
                        'time_label' => $row->relative_time ?: ($sortAt?->diffForHumans() ?? ''),
                        'can_delete' => $isGoogle,
                    ];
                });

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
                'google_sync_status' => $b->google_sync_status ?: Business::JOB_IDLE,
                'ai_analysis_status' => $b->ai_analysis_status ?: Business::JOB_IDLE,
                'ai_analysis_error' => $b->ai_analysis_error,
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
            'reviews' => [
                'data' => $reviewsPaginator->items(),
                'current_page' => $reviewsPaginator->currentPage(),
                'last_page' => $reviewsPaginator->lastPage(),
                'per_page' => $reviewsPaginator->perPage(),
                'total' => $reviewsPaginator->total(),
                'from' => $reviewsPaginator->firstItem(),
                'to' => $reviewsPaginator->lastItem(),
                'prev_page_url' => $reviewsPaginator->previousPageUrl(),
                'next_page_url' => $reviewsPaginator->nextPageUrl(),
            ],
            'filters' => [
                'tab' => $tab,
                'quick' => $quickFilter,
                'star' => $starFilter,
                'source' => $sourceFilter,
                'q' => $search,
            ],
            'providerStatus' => $this->syncService->providerStatus(),
            'engineStatus' => $this->insightService->engineStatus(),
        ]);
    }

    public function status(Business $business): JsonResponse
    {
        Gate::authorize('view', $business);

        $latestInsightId = $business->latestReviewInsight()->value('id');

        return response()->json([
            'business_id' => $business->id,
            'google_sync_status' => $business->google_sync_status ?: Business::JOB_IDLE,
            'google_sync_error' => $business->google_sync_error,
            'google_last_synced_human' => $business->google_last_synced_at?->diffForHumans(),
            'ai_analysis_status' => $business->ai_analysis_status ?: Business::JOB_IDLE,
            'ai_analysis_error' => $business->ai_analysis_error,
            'latest_insight_id' => $latestInsightId,
        ]);
    }

    public function sync(Request $request, Business $business): RedirectResponse
    {
        Gate::authorize('update', $business);

        $validated = $request->validate([
            'provider' => ['nullable', 'in:auto,google_business_profile,google_places,serpapi'],
            'auto_analyze' => ['nullable', 'boolean'],
        ]);

        $provider = $validated['provider'] ?? 'auto';
        $shouldAnalyze = array_key_exists('auto_analyze', $validated)
            ? (bool) $validated['auto_analyze']
            : true;

        // Production async queue path (prevents HTTP 504 timeouts for large review sets)
        if (config('queue.default') !== 'sync') {
            if ($business->isSyncInProgress()) {
                return redirect()
                    ->route('reviews.index', ['business' => $business->id])
                    ->with('success', 'Sinkronisasi ulasan sedang berjalan di latar belakang. Mohon tunggu beberapa saat.');
            }

            $business->forceFill([
                'google_sync_status' => Business::JOB_QUEUED,
                'google_sync_error' => null,
            ])->save();

            SyncGoogleReviewsJob::dispatch($business->id, $provider, $shouldAnalyze);

            return redirect()
                ->route('reviews.index', ['business' => $business->id])
                ->with('success', 'Sinkronisasi ulasan Google dimasukkan ke antrean latar belakang. Halaman akan otomatis diperbarui setelah selesai.');
        }

        try {
            $result = $this->syncService->sync($business, $provider);

            $business->forceFill([
                'google_sync_status' => Business::JOB_IDLE,
                'google_sync_error' => null,
            ])->save();

            if ($shouldAnalyze && ($result['fetched_count'] > 0 || $business->googleReviews()->exists())) {
                $this->insightService->generate($business);
                $business->forceFill([
                    'ai_analysis_status' => Business::JOB_IDLE,
                    'ai_analysis_error' => null,
                ])->save();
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
            $business->forceFill([
                'google_sync_status' => Business::JOB_FAILED,
                'google_sync_error' => mb_substr($e->getMessage(), 0, 500),
            ])->save();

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

        $engine = $validated['engine'] ?? 'auto';

        if (config('queue.default') !== 'sync') {
            if ($business->isAnalysisInProgress()) {
                return redirect()
                    ->route('reviews.index', ['business' => $business->id])
                    ->with('success', 'Analisis keluh kesah sedang berjalan di latar belakang. Mohon tunggu beberapa saat.');
            }

            $business->forceFill([
                'ai_analysis_status' => Business::JOB_QUEUED,
                'ai_analysis_error' => null,
            ])->save();

            AnalyzeBusinessReviewsJob::dispatch($business->id, $engine);

            return redirect()
                ->route('reviews.index', ['business' => $business->id])
                ->with('success', 'Analisis keluh kesah dimasukkan ke antrean latar belakang. Rangkuman akan muncul otomatis setelah selesai.');
        }

        $result = $this->insightService->generate($business, $engine);
        $insight = $result['insight'];

        $business->forceFill([
            'ai_analysis_status' => Business::JOB_IDLE,
            'ai_analysis_error' => null,
        ])->save();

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
            'mode' => ['required', 'in:single,bulk'],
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

        if ($validated['mode'] === 'single') {
            if (empty($validated['rating'])) {
                return redirect()
                    ->route('reviews.index', ['business' => $business->id])
                    ->with('error', 'Pilih rating bintang (1–5) terlebih dahulu.');
            }

            $counts = $this->syncService->importReviews(
                $business,
                [[
                    'author_name' => ($validated['author_name'] ?? '') ?: 'Pelanggan Google',
                    'rating' => (int) $validated['rating'],
                    'comment' => $validated['comment'] ?? '',
                    'relative_time' => ($validated['relative_time'] ?? '') ?: 'Baru ditambahkan',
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
