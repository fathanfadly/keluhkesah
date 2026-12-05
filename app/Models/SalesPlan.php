<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesPlan extends Model
{
    public const FULFILLMENT_DIGITAL = 'digital';

    public const FULFILLMENT_PHYSICAL_NFC = 'physical_nfc';

    protected $fillable = [
        'code',
        'name',
        'badge',
        'price',
        'quota',
        'fulfillment_type',
        'is_highlighted',
        'description',
        'features',
        'cta_label',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'quota' => 'integer',
            'is_highlighted' => 'boolean',
            'features' => 'array',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function isPhysicalNfc(): bool
    {
        return $this->fulfillment_type === self::FULFILLMENT_PHYSICAL_NFC;
    }

    /**
     * Format plan as a normalized associative array for frontend & PaymentService.
     *
     * @return array<string, mixed>
     */
    public function toPlanArray(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'badge' => $this->badge,
            'price' => (int) $this->price,
            'quota' => max(1, (int) $this->quota),
            'extra_digital_quota' => max(0, (int) $this->quota - 1),
            'fulfillment_type' => $this->fulfillment_type,
            'is_highlighted' => (bool) $this->is_highlighted,
            'description' => $this->description ?? '',
            'features' => array_values(array_filter(is_array($this->features) ? $this->features : [], fn ($v) => trim((string) $v) !== '')),
            'cta_label' => $this->cta_label,
            'sort_order' => (int) $this->sort_order,
            'is_active' => (bool) $this->is_active,
        ];
    }
}
