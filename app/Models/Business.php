<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Business extends Model
{
    use HasFactory;

    public const CATEGORIES = [
        'Cafe & Restoran',
        'Salon & Barbershop',
        'Klinik & Kesehatan',
        'Bengkel & Otomotif',
        'Hotel & Penginapan',
        'Toko Retail & UMKM',
        'Kantor & Jasa Profesional',
        'Pendidikan & Kursus',
        'Lainnya',
    ];

    public const BRAND_COLORS = [
        ['label' => 'Emerald', 'hex' => '#0F766E'],
        ['label' => 'Royal Blue', 'hex' => '#1D4ED8'],
        ['label' => 'Amber Gold', 'hex' => '#B45309'],
        ['label' => 'Crimson', 'hex' => '#BE123C'],
        ['label' => 'Charcoal', 'hex' => '#1C1917'],
        ['label' => 'Indigo', 'hex' => '#4338CA'],
    ];

    public const CHANNEL_DOOR_TO_DOOR = 'door_to_door';

    public const CHANNEL_MARKETPLACE = 'marketplace';

    public const CHANNEL_WEB_SELF_SERVICE = 'web_self_service';

    public const PAYMENT_UNPAID = 'unpaid';

    public const PAYMENT_PENDING_VERIFICATION = 'pending_verification';

    public const PAYMENT_PAID = 'paid';

    public const PAYMENT_COMPLIMENTARY = 'complimentary';

    public const JOB_IDLE = 'idle';

    public const JOB_QUEUED = 'queued';

    public const JOB_RUNNING = 'running';

    public const JOB_FAILED = 'failed';

    protected $fillable = [
        'user_id',
        'name',
        'slug',
        'category',
        'address',
        'phone',
        'google_place_id',
        'google_review_url',
        'google_rating',
        'google_reviews_total',
        'google_last_synced_at',
        'google_sync_provider',
        'google_sync_error',
        'google_sync_status',
        'ai_analysis_status',
        'ai_analysis_error',
        'google_oauth_email',
        'google_oauth_access_token',
        'google_oauth_refresh_token',
        'google_oauth_expires_at',
        'google_gbp_account_name',
        'google_gbp_location_name',
        'google_gbp_location_title',
        'google_gbp_connected_at',
        'welcome_message',
        'brand_color',
        'logo_path',
        'background_path',
        'redirect_mode',
        'is_active',
        'acquisition_channel',
        'payment_status',
        'paid_at',
        'external_order_ref',
    ];

    protected $hidden = [
        'google_oauth_access_token',
        'google_oauth_refresh_token',
    ];

    protected $appends = [
        'resolved_google_review_url',
        'public_review_url',
        'logo_url',
        'background_url',
        'conversion_rate',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'scans_count' => 'integer',
            'google_clicks_count' => 'integer',
            'google_rating' => 'float',
            'google_reviews_total' => 'integer',
            'google_last_synced_at' => 'datetime',
            'google_oauth_access_token' => 'encrypted',
            'google_oauth_refresh_token' => 'encrypted',
            'google_oauth_expires_at' => 'datetime',
            'google_gbp_connected_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function isUnlocked(): bool
    {
        if ($this->user && $this->user->isDemo()) {
            return false;
        }

        $status = $this->payment_status ?: self::PAYMENT_PAID;

        return in_array($status, [self::PAYMENT_PAID, self::PAYMENT_COMPLIMENTARY], true);
    }

    public function isGoogleBusinessConnected(): bool
    {
        return filled($this->google_oauth_refresh_token)
            && filled($this->google_gbp_account_name)
            && filled($this->google_gbp_location_name);
    }

    public function isSyncInProgress(): bool
    {
        return in_array($this->google_sync_status, [self::JOB_QUEUED, self::JOB_RUNNING], true);
    }

    public function isAnalysisInProgress(): bool
    {
        return in_array($this->ai_analysis_status, [self::JOB_QUEUED, self::JOB_RUNNING], true);
    }

    public function hasGoogleOAuthTokens(): bool
    {
        return filled($this->google_oauth_access_token) || filled($this->google_oauth_refresh_token);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function qrScans(): HasMany
    {
        return $this->hasMany(QrScan::class);
    }

    public function reviewFeedbacks(): HasMany
    {
        return $this->hasMany(ReviewFeedback::class);
    }

    public function googleReviews(): HasMany
    {
        return $this->hasMany(GoogleReview::class);
    }

    public function reviewInsights(): HasMany
    {
        return $this->hasMany(ReviewInsight::class);
    }

    public function latestReviewInsight(): HasOne
    {
        return $this->hasOne(ReviewInsight::class)->latestOfMany('generated_at');
    }

    public function qrCards(): HasMany
    {
        return $this->hasMany(QrCard::class);
    }

    public function activeQrCard(): HasOne
    {
        return $this->hasOne(QrCard::class)->where('status', QrCard::STATUS_ACTIVE)->latestOfMany();
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function latestOrder(): HasOne
    {
        return $this->hasOne(Order::class)->latestOfMany();
    }

    protected function resolvedGoogleReviewUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            $reviewUrl = trim((string) $this->google_review_url);
            $placeId = trim((string) $this->google_place_id);

            if ($placeId !== '' && ($reviewUrl === '' || (! str_contains(strtolower($reviewUrl), 'writereview') && ! str_contains(strtolower($reviewUrl), '/review')))) {
                return 'https://search.google.com/local/writereview?placeid='.urlencode($placeId);
            }

            if ($reviewUrl !== '') {
                return $reviewUrl;
            }

            if ($placeId !== '') {
                return 'https://search.google.com/local/writereview?placeid='.urlencode($placeId);
            }

            return null;
        });
    }

    protected function publicReviewUrl(): Attribute
    {
        return Attribute::get(fn (): string => rtrim((string) config('app.url'), '/').'/r/'.$this->slug);
    }

    protected function logoUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->logo_path
            ? '/storage/'.ltrim($this->logo_path, '/')
            : null);
    }

    protected function backgroundUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->background_path
            ? '/storage/'.ltrim($this->background_path, '/')
            : null);
    }

    protected function conversionRate(): Attribute
    {
        return Attribute::get(function (): float {
            if ($this->scans_count <= 0) {
                return 0.0;
            }

            return round(($this->google_clicks_count / $this->scans_count) * 100, 1);
        });
    }

    public static function generateUniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);

        if ($base === '') {
            $base = 'usaha';
        }

        $candidate = $base;
        $attempt = 0;

        while (static::query()
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->where('slug', $candidate)
            ->exists()) {
            $attempt++;
            $candidate = $base.'-'.Str::lower(Str::random(4));

            if ($attempt > 10) {
                $candidate = $base.'-'.Str::lower(Str::random(8));
            }
        }

        return $candidate;
    }
}
