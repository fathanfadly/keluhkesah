<?php

namespace App\Http\Controllers;

use App\Models\GoogleReview;
use App\Models\QrScan;
use App\Models\ReviewFeedback;
use App\Models\ReviewInsight;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user->isStaff()) {
            return redirect()->route('admin.dashboard');
        }

        $businesses = $user->businesses()
            ->withCount(['reviewFeedbacks', 'googleReviews'])
            ->withAvg('reviewFeedbacks', 'rating')
            ->withAvg('googleReviews', 'rating')
            ->latest()
            ->get()
            ->map(function ($business) {
                $internalAvg = $business->review_feedbacks_avg_rating
                    ? round((float) $business->review_feedbacks_avg_rating, 1)
                    : null;
                $googleAvg = $business->google_rating
                    ? round((float) $business->google_rating, 1)
                    : ($business->google_reviews_avg_rating ? round((float) $business->google_reviews_avg_rating, 1) : null);

                return [
                    'id' => $business->id,
                    'name' => $business->name,
                    'slug' => $business->slug,
                    'category' => $business->category,
                    'brand_color' => $business->brand_color,
                    'logo_url' => $business->logo_url,
                    'redirect_mode' => $business->redirect_mode,
                    'is_active' => $business->is_active,
                    'scans_count' => $business->scans_count,
                    'google_clicks_count' => $business->google_clicks_count,
                    'conversion_rate' => $business->conversion_rate,
                    'feedbacks_count' => (int) $business->review_feedbacks_count,
                    'google_reviews_count' => (int) $business->google_reviews_count,
                    'google_reviews_total' => (int) $business->google_reviews_total,
                    'google_rating' => $googleAvg,
                    'avg_rating' => $googleAvg ?? $internalAvg,
                    'rating_source' => $googleAvg !== null ? 'google' : ($internalAvg !== null ? 'internal' : null),
                    'public_review_url' => $business->public_review_url,
                    'resolved_google_review_url' => $business->resolved_google_review_url,
                ];
            });

        $businessIds = $businesses->pluck('id');

        $totalScans = (int) $businesses->sum('scans_count');
        $totalGoogleClicks = (int) $businesses->sum('google_clicks_count');
        $conversionRate = $totalScans > 0 ? round(($totalGoogleClicks / $totalScans) * 100, 1) : 0.0;

        // Prefer official synced Google rating if available; otherwise fallback to internal scan feedback rating
        $googleRatings = $businesses->pluck('google_rating')->filter(fn ($r) => $r !== null);
        $totalGoogleReviews = (int) $businesses->sum(fn ($b) => max($b['google_reviews_total'], $b['google_reviews_count']));

        if ($googleRatings->isNotEmpty()) {
            $avgRating = round((float) $googleRatings->avg(), 1);
            $ratingSource = 'google';
        } elseif ($businessIds->isNotEmpty()) {
            $internalAvg = ReviewFeedback::query()->whereIn('business_id', $businessIds)->avg('rating');
            $avgRating = $internalAvg ? round((float) $internalAvg, 1) : null;
            $ratingSource = $avgRating !== null ? 'internal' : null;
        } else {
            $avgRating = null;
            $ratingSource = null;
        }

        // 14-day daily trend using PostgreSQL-compatible date grouping
        $startDate = Carbon::today()->subDays(13);
        $rawDaily = $businessIds->isNotEmpty()
            ? QrScan::query()
                ->select([
                    DB::raw('CAST(created_at AS DATE) as scan_date'),
                    DB::raw('COUNT(*) as scans'),
                    DB::raw('SUM(CASE WHEN clicked_google THEN 1 ELSE 0 END) as google_clicks'),
                ])
                ->whereIn('business_id', $businessIds)
                ->where('created_at', '>=', $startDate)
                ->groupBy(DB::raw('CAST(created_at AS DATE)'))
                ->orderBy('scan_date')
                ->get()
                ->keyBy('scan_date')
            : collect();

        $dailyTrend = [];
        for ($i = 0; $i < 14; $i++) {
            $date = $startDate->copy()->addDays($i);
            $key = $date->toDateString();
            $row = $rawDaily->get($key);

            $dailyTrend[] = [
                'date' => $key,
                'label' => $date->translatedFormat('d M'),
                'scans' => $row ? (int) $row->scans : 0,
                'google_clicks' => $row ? (int) $row->google_clicks : 0,
            ];
        }

        // Merge recent Google Reviews & internal Review Feedbacks
        $recentFeedbacks = collect();
        if ($businessIds->isNotEmpty()) {
            $googleItems = GoogleReview::query()
                ->with('business:id,name,slug,brand_color')
                ->whereIn('business_id', $businessIds)
                ->orderByRaw('COALESCE(published_at, created_at) DESC')
                ->limit(8)
                ->get()
                ->map(fn ($r) => [
                    'id' => 'g-'.$r->id,
                    'reviewer_name' => $r->author_name,
                    'rating' => (int) $r->rating,
                    'comment' => $r->comment,
                    'is_google' => true,
                    'source_label' => 'Google Maps',
                    'created_at_human' => $r->relative_time ?: ($r->published_at ?? $r->created_at)->diffForHumans(),
                    'sort_ts' => ($r->published_at ?? $r->created_at)->getTimestamp(),
                    'business' => $r->business ? [
                        'id' => $r->business->id,
                        'name' => $r->business->name,
                        'brand_color' => $r->business->brand_color,
                    ] : null,
                ]);

            $internalItems = ReviewFeedback::query()
                ->with('business:id,name,slug,brand_color')
                ->whereIn('business_id', $businessIds)
                ->latest()
                ->limit(8)
                ->get()
                ->map(fn ($fb) => [
                    'id' => 'f-'.$fb->id,
                    'reviewer_name' => $fb->reviewer_name ?: 'Pelanggan Anonim',
                    'rating' => (int) $fb->rating,
                    'comment' => $fb->comment,
                    'is_google' => (bool) $fb->redirected_to_google,
                    'source_label' => $fb->redirected_to_google ? 'Scan → Google' : 'Scan QR',
                    'created_at_human' => $fb->created_at->diffForHumans(),
                    'sort_ts' => $fb->created_at->getTimestamp(),
                    'business' => $fb->business ? [
                        'id' => $fb->business->id,
                        'name' => $fb->business->name,
                        'brand_color' => $fb->business->brand_color,
                    ] : null,
                ]);

            $recentFeedbacks = $googleItems
                ->concat($internalItems)
                ->sortByDesc('sort_ts')
                ->take(8)
                ->values();
        }

        // Latest complaint insight across user's businesses
        $latestInsight = null;
        if ($businessIds->isNotEmpty()) {
            $insightModel = ReviewInsight::query()
                ->with('business:id,name')
                ->whereIn('business_id', $businessIds)
                ->latest('generated_at')
                ->first();

            if ($insightModel) {
                $latestInsight = [
                    'business_id' => $insightModel->business_id,
                    'business_name' => $insightModel->business?->name,
                    'engine' => $insightModel->engine,
                    'analyzed_reviews_count' => $insightModel->analyzed_reviews_count,
                    'complaint_reviews_count' => $insightModel->complaint_reviews_count,
                    'executive_summary' => $insightModel->executive_summary,
                    'top_complaints' => array_slice($insightModel->top_complaints ?? [], 0, 3),
                    'generated_at_human' => $insightModel->generated_at?->diffForHumans(),
                ];
            }
        }

        return Inertia::render('Dashboard', [
            'stats' => [
                'total_businesses' => $businesses->count(),
                'active_businesses' => $businesses->where('is_active', true)->count(),
                'total_scans' => $totalScans,
                'total_google_clicks' => $totalGoogleClicks,
                'conversion_rate' => $conversionRate,
                'avg_rating' => $avgRating,
                'rating_source' => $ratingSource,
                'total_google_reviews' => $totalGoogleReviews,
            ],
            'businesses' => $businesses,
            'dailyTrend' => $dailyTrend,
            'recentFeedbacks' => $recentFeedbacks,
            'latestInsight' => $latestInsight,
        ]);
    }
}
