<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QrCard extends Model
{
    use HasFactory;

    public const STATUS_UNCLAIMED = 'unclaimed';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_DISABLED = 'disabled';

    protected $fillable = [
        'batch_name',
        'code',
        'activation_pin',
        'status',
        'business_id',
        'activated_by_user_id',
        'activated_channel',
        'activated_at',
        'notes',
    ];

    protected $hidden = [
        'activation_pin',
    ];

    protected $appends = [
        'scan_url',
        'activate_url',
    ];

    protected function casts(): array
    {
        return [
            'activation_pin' => 'encrypted',
            'activated_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function activatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by_user_id');
    }

    protected function scanUrl(): Attribute
    {
        return Attribute::get(fn (): string => rtrim((string) config('app.url'), '/').'/q/'.$this->code);
    }

    protected function activateUrl(): Attribute
    {
        return Attribute::get(fn (): string => rtrim((string) config('app.url'), '/').'/activate/'.$this->code);
    }

    public function verifyPin(string $inputPin): bool
    {
        $stored = preg_replace('/\D+/', '', (string) $this->activation_pin);
        $given = preg_replace('/\D+/', '', $inputPin);

        return $stored !== '' && hash_equals($stored, $given);
    }

    public static function generateUniqueCode(): string
    {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $maxIdx = strlen($alphabet) - 1;

        do {
            $suffix = '';
            for ($i = 0; $i < 6; $i++) {
                $suffix .= $alphabet[random_int(0, $maxIdx)];
            }
            $code = 'KK-'.$suffix;
        } while (static::query()->where('code', $code)->exists());

        return $code;
    }

    public static function generatePin(): string
    {
        return str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
    }
}
