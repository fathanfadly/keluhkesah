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

    public const FULFILLMENT_TYPE_DIGITAL = 'digital';

    public const FULFILLMENT_TYPE_PHYSICAL_NFC = 'physical_nfc';

    public const FULFILLMENT_COMPLETED = 'completed';

    public const FULFILLMENT_PENDING_PRODUCTION = 'pending_production';

    public const FULFILLMENT_PRINTING_NFC = 'printing_and_nfc';

    public const FULFILLMENT_SHIPPED = 'shipped';

    public const FULFILLMENT_DELIVERED = 'delivered';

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
        'quantity',
        'quota_granted',
        'quota_applied_at',
        'fulfillment_type',
        'fulfillment_status',
        'shipping_name',
        'shipping_phone',
        'shipping_address',
        'shipping_city',
        'shipping_postal_code',
        'shipping_notes',
        'shipping_courier',
        'shipping_tracking_number',
        'shipped_at',
        'delivered_at',
        'status',
        'payment_method',
        'external_ref',
        'payment_url',
        'payment_proof_note',
        'payment_proof_path',
        'paid_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'quantity' => 'integer',
            'quota_granted' => 'integer',
            'quota_applied_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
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

    public function isPhysicalNfc(): bool
    {
        return $this->fulfillment_type === self::FULFILLMENT_TYPE_PHYSICAL_NFC
            || in_array($this->plan_code, ['acrylic_nfc', 'acrylic_nfc_single', 'acrylic_stand'], true);
    }

    public function paymentProofUrl(): ?string
    {
        if (! $this->payment_proof_path) {
            return null;
        }

        return route('orders.payment-proof', $this);
    }

    public function markAsPaid(?string $paymentMethod = null, ?string $externalRef = null): void
    {
        DB::transaction(function () use ($paymentMethod, $externalRef): void {
            /** @var self $locked */
            $locked = static::query()->whereKey($this->id)->lockForUpdate()->firstOrFail();

            $isPhysical = $locked->isPhysicalNfc();
            $fulfillmentStatus = $locked->fulfillment_status;

            if ($isPhysical) {
                if (! in_array($fulfillmentStatus, [
                    self::FULFILLMENT_PENDING_PRODUCTION,
                    self::FULFILLMENT_PRINTING_NFC,
                    self::FULFILLMENT_SHIPPED,
                    self::FULFILLMENT_DELIVERED,
                ], true)) {
                    $fulfillmentStatus = self::FULFILLMENT_PENDING_PRODUCTION;
                }
            } else {
                $fulfillmentStatus = self::FULFILLMENT_COMPLETED;
            }

            $locked->forceFill([
                'status' => self::STATUS_PAID,
                'payment_method' => $paymentMethod ?: $locked->payment_method,
                'external_ref' => $externalRef ?: $locked->external_ref,
                'paid_at' => $locked->paid_at ?: now(),
                'fulfillment_type' => $isPhysical ? self::FULFILLMENT_TYPE_PHYSICAL_NFC : self::FULFILLMENT_TYPE_DIGITAL,
                'fulfillment_status' => $fulfillmentStatus,
            ])->save();

            $businessWasUnlocked = false;
            if ($locked->business) {
                $businessWasUnlocked = $locked->business->isUnlocked();
                $locked->business->forceFill([
                    'payment_status' => Business::PAYMENT_PAID,
                    'paid_at' => $locked->business->paid_at ?: now(),
                    'is_active' => true,
                ])->save();
            }

            // Grant remaining digital barcode quota idempotently:
            // e.g., Paket PDF 5 Usaha (quota=5) -> 1 used now + 4 remaining
            // e.g., Paket Komplit 3 Usaha (quota=3, physical_nfc) -> 1 used for this physical stand + 2 remaining digital barcode quotas
            // e.g., Paket Akrilik+NFC Satuan (quota=1, physical_nfc) -> 1 used now + 0 remaining
            $quotaGranted = (int) $locked->quota_granted;
            if ($quotaGranted > 0 && $locked->quota_applied_at === null && $locked->user) {
                $consumedNow = ($locked->business && (! $businessWasUnlocked || $isPhysical)) ? 1 : 0;
                $remainingToAdd = max(0, $quotaGranted - $consumedNow);

                User::query()->whereKey($locked->user_id)->increment('digital_qr_quota_total', $quotaGranted);
                if ($remainingToAdd > 0) {
                    User::query()->whereKey($locked->user_id)->increment('digital_qr_quota', $remainingToAdd);
                }

                $locked->forceFill(['quota_applied_at' => now()])->save();
            }

            // For physical Acrylic + NFC stand orders, auto-provision a permanent Smart QR/NFC card URL (/q/KK-XXXXXX)
            if ($isPhysical && $locked->business && ! $locked->qr_card_id) {
                $card = $locked->business->activeQrCard;

                if (! $card) {
                    $card = QrCard::create([
                        'batch_name' => 'WEB-NFC-'.now()->format('Ym'),
                        'code' => QrCard::generateUniqueCode(),
                        'activation_pin' => QrCard::generatePin(),
                        'status' => QrCard::STATUS_ACTIVE,
                        'business_id' => $locked->business_id,
                        'activated_by_user_id' => $locked->user_id,
                        'activated_channel' => self::CHANNEL_WEB_SELF_SERVICE,
                        'activated_at' => now(),
                        'notes' => 'Auto-dibuat untuk Stand Akrilik + NFC ('.$locked->order_number.')',
                    ]);
                }

                $locked->forceFill(['qr_card_id' => $card->id])->save();
            }

            $this->refresh();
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
