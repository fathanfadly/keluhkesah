<?php

namespace App\Jobs;

use App\Models\Business;
use App\Services\ComplaintInsightService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class AnalyzeBusinessReviewsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 90;

    public function __construct(
        public int $businessId,
        public string $engine = 'auto',
    ) {}

    public function handle(ComplaintInsightService $insightService): void
    {
        $business = Business::query()->find($this->businessId);
        if (! $business) {
            return;
        }

        $business->forceFill([
            'ai_analysis_status' => Business::JOB_RUNNING,
            'ai_analysis_error' => null,
        ])->save();

        try {
            $insightService->generate($business, $this->engine);

            $business->forceFill([
                'ai_analysis_status' => Business::JOB_IDLE,
                'ai_analysis_error' => null,
            ])->save();
        } catch (Throwable $e) {
            $business->forceFill([
                'ai_analysis_status' => Business::JOB_FAILED,
                'ai_analysis_error' => mb_substr($e->getMessage(), 0, 500),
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

        $business->forceFill([
            'ai_analysis_status' => Business::JOB_FAILED,
            'ai_analysis_error' => mb_substr($exception?->getMessage() ?: 'Analisis keluh kesah gagal.', 0, 500),
        ])->save();
    }
}
