<?php

namespace App\Console\Commands;

use App\Models\Business;
use App\Services\ComplaintInsightService;
use App\Services\GoogleReviewSyncService;
use Illuminate\Console\Command;
use Throwable;

class SyncGoogleReviewsCommand extends Command
{
    protected $signature = 'reviews:sync-google
                            {--business= : ID usaha tertentu untuk disinkronkan}
                            {--provider=auto : Provider (auto, google_places, serpapi)}
                            {--analyze : Perbarui juga Rangkuman Keluh Kesah setelah sinkronisasi}';

    protected $description = 'Sinkronkan rating & ulasan Google Maps untuk usaha yang memiliki Google Place ID';

    public function handle(
        GoogleReviewSyncService $syncService,
        ComplaintInsightService $insightService,
    ): int {
        $query = Business::query()
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where(function ($placeQ) {
                    $placeQ->whereNotNull('google_place_id')
                        ->where('google_place_id', '!=', '');
                })->orWhere(function ($gbpQ) {
                    $gbpQ->whereNotNull('google_oauth_refresh_token')
                        ->whereNotNull('google_gbp_account_name')
                        ->whereNotNull('google_gbp_location_name');
                });
            });

        if ($businessId = $this->option('business')) {
            $query->where('id', (int) $businessId);
        }

        $businesses = $query->get();

        if ($businesses->isEmpty()) {
            $this->info('Tidak ada usaha aktif yang terhubung ke Google Bisnis atau memiliki Google Place ID.');

            return self::SUCCESS;
        }

        $provider = (string) $this->option('provider');
        $shouldAnalyze = (bool) $this->option('analyze');
        $failures = 0;

        foreach ($businesses as $business) {
            try {
                $result = $syncService->sync($business, $provider);
                $this->info(sprintf(
                    '[%s] OK (%s): %d ulasan ditarik (%d baru), rating=%s',
                    $business->name,
                    $result['provider'],
                    $result['fetched_count'],
                    $result['created_count'],
                    $result['google_rating'] ?? '-'
                ));

                if ($shouldAnalyze) {
                    $insight = $insightService->generate($business)['insight'];
                    $this->line("   ↳ Insight diperbarui ({$insight->engine}, {$insight->analyzed_reviews_count} ulasan).");
                }
            } catch (Throwable $e) {
                $failures++;
                $this->error("[{$business->name}] Gagal: {$e->getMessage()}");
            }
        }

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
