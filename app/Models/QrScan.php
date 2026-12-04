<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class QrScan extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'ip_hash',
        'device_type',
        'user_agent',
        'referer',
        'clicked_google',
        'clicked_google_at',
    ];

    protected function casts(): array
    {
        return [
            'clicked_google' => 'boolean',
            'clicked_google_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function reviewFeedback(): HasOne
    {
        return $this->hasOne(ReviewFeedback::class);
    }

    public static function detectDeviceType(?string $userAgent): string
    {
        if (! $userAgent) {
            return 'desktop';
        }

        $ua = strtolower($userAgent);

        if (str_contains($ua, 'ipad') || str_contains($ua, 'tablet')) {
            return 'tablet';
        }

        if (str_contains($ua, 'mobile') || str_contains($ua, 'android') || str_contains($ua, 'iphone')) {
            return 'mobile';
        }

        return 'desktop';
    }
}
