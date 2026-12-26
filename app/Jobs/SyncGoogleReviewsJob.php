<?php

namespace App\Jobs;

use App\Models\Business;
use App\Services\ComplaintInsightService;
use App\Services\GoogleReviewSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SyncGoogleReviewsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 180;

    public function __construct(
        public int $businessId,
        public string $provider = 'auto',
        public bool $autoAnalyze = true,
    ) {}

    public function handle(
        GoogleReviewSyncService $syncService,
        ComplaintInsightService $insightService,
    ): void {
        $business = Business::query()->find($this->businessId);
        if (! $business) {
            return;
        }

        $business->forceFill([
            'google_sync_status' => Business::JOB_RUNNING,
            'google_sync_error' => null,
        ])->save();

        try {
            $result = $syncService->sync($business, $this->provider);

            $business->forceFill([
                'google_sync_status' => Business::JOB_IDLE,
                'google_sync_error' => null,
            ])->save();

            if ($this->autoAnalyze && ($result['fetched_count'] > 0 || $business->googleReviews()->exists())) {
                $business->forceFill([
                    'ai_analysis_status' => Business::JOB_RUNNING,
                    'ai_analysis_error' => null,
                ])->save();

                try {
                    $insightService->generate($business);

                    $business->forceFill([
                        'ai_analysis_status' => Business::JOB_IDLE,
                        'ai_analysis_error' => null,
                    ])->save();
                } catch (Throwable $aiError) {
                    $business->forceFill([
                        'ai_analysis_status' => Business::JOB_FAILED,
                        'ai_analysis_error' => mb_substr($aiError->getMessage(), 0, 500),
                    ])->save();
                }
            }
        } catch (Throwable $e) {
            $business->forceFill([
                'google_sync_status' => Business::JOB_FAILED,
                'google_sync_error' => mb_substr($e->getMessage(), 0, 500),
            ])->save();

            throw $e;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $business = Business::query()->find($this->businessId);
        if (! $business) {
            return;
        }

        $updates = [
            'google_sync_status' => Business::JOB_FAILED,
            'google_sync_error' => mb_substr($exception?->getMessage() ?: 'Sinkronisasi ulasan Google gagal.', 0, 500),
        ];

        if ($business->isAnalysisInProgress()) {
            $updates['ai_analysis_status'] = Business::JOB_IDLE;
        }

        $business->forceFill($updates)->save();
    }
}
