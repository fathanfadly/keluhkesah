<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Order extends Model
{
    use HasFactory;

    public const CHANNEL_DOOR_TO_DOOR = 'door_to_door';

    public const CHANNEL_MARKETPLACE = 'marketplace';

    public const CHANNEL_WEB_SELF_SERVICE = 'web_self_service';

    public const STATUS_PENDING = 'pending';

    public const STATUS_WAITING_VERIFICATION = 'waiting_verification';

    public const STATUS_PAID = 'paid';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'order_number',
        'user_id',
        'business_id',
        'qr_card_id',
        'created_by_user_id',
        'channel',
        'marketplace_platform',
        'plan_code',
        'amount',
        'status',
        'payment_method',
        'external_ref',
        'payment_url',
        'payment_proof_note',
        'paid_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function qrCard(): BelongsTo
    {
        return $this->belongsTo(QrCard::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function markAsPaid(?string $paymentMethod = null, ?string $externalRef = null): void
    {
        DB::transaction(function () use ($paymentMethod, $externalRef): void {
            $this->forceFill([
                'status' => self::STATUS_PAID,
                'payment_method' => $paymentMethod ?: $this->payment_method,
                'external_ref' => $externalRef ?: $this->external_ref,
                'paid_at' => $this->paid_at ?: now(),
            ])->save();

            if ($this->business) {
                $this->business->forceFill([
                    'payment_status' => Business::PAYMENT_PAID,
                    'paid_at' => $this->business->paid_at ?: now(),
                    'is_active' => true,
                ])->save();
            }
        });
    }

    public static function generateOrderNumber(): string
    {
        $datePrefix = now()->format('Ymd');

        do {
            $candidate = 'INV-'.$datePrefix.'-'.Str::upper(Str::random(6));
        } while (static::query()->where('order_number', $candidate)->exists());

        return $candidate;
    }
}
