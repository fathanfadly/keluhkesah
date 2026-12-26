<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Notifications\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'password', 'role', 'is_demo', 'demo_expires_at', 'phone', 'claim_token', 'claim_token_expires_at', 'digital_qr_quota', 'digital_qr_quota_total'])]
#[Hidden(['password', 'remember_token', 'claim_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_SALES = 'sales';

    public const ROLE_CUSTOMER = 'customer';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'claim_token_expires_at' => 'datetime',
            'demo_expires_at' => 'datetime',
            'is_demo' => 'boolean',
            'password' => 'hashed',
            'digital_qr_quota' => 'integer',
            'digital_qr_quota_total' => 'integer',
        ];
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification((string) $token));
    }

    public function isDemo(): bool
    {
        return (bool) $this->is_demo;
    }

    public function isAdmin(): bool
    {
        return ! $this->isDemo() && $this->role === self::ROLE_ADMIN;
    }

    public function isStaff(): bool
    {
        return ! $this->isDemo() && in_array($this->role, [self::ROLE_ADMIN, self::ROLE_SALES], true);
    }

    public function hasDigitalQuota(): bool
    {
        return ! $this->isDemo() && (int) $this->digital_qr_quota > 0;
    }

    public function consumeDigitalQuota(int $units = 1): bool
    {
        if ($units <= 0) {
            return true;
        }

        $updated = static::query()
            ->whereKey($this->id)
            ->where('digital_qr_quota', '>=', $units)
            ->decrement('digital_qr_quota', $units);

        if ($updated > 0) {
            $this->refresh();

            return true;
        }

        return false;
    }

    public function issueClaimToken(int $validDays = 30): string
    {
        do {
            $token = Str::random(48);
        } while (static::query()->where('claim_token', $token)->exists());

        $this->forceFill([
            'claim_token' => $token,
            'claim_token_expires_at' => now()->addDays($validDays),
        ])->save();

        return $token;
    }

    public function claimAccountUrl(): ?string
    {
        if (! $this->hasPendingClaim()) {
            return null;
        }

        return rtrim((string) config('app.url'), '/').'/claim-account/'.$this->claim_token;
    }

    public function hasPendingClaim(): bool
    {
        if (! $this->claim_token) {
            return false;
        }

        if ($this->claim_token_expires_at && $this->claim_token_expires_at->isPast()) {
            return false;
        }

        return true;
    }

    public function businesses(): HasMany
    {
        return $this->hasMany(Business::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function reviewFeedbacks(): HasManyThrough
    {
        return $this->hasManyThrough(ReviewFeedback::class, Business::class);
    }
}
