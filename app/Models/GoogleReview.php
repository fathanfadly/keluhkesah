<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoogleReview extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'external_id',
        'source',
        'author_name',
        'author_photo_url',
        'rating',
        'comment',
        'relative_time',
        'published_at',
        'owner_reply',
        'raw_payload',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'published_at' => 'datetime',
            'raw_payload' => 'array',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
