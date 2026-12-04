<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewFeedback extends Model
{
    use HasFactory;

    protected $table = 'review_feedbacks';

    protected $fillable = [
        'business_id',
        'qr_scan_id',
        'reviewer_name',
        'rating',
        'comment',
        'redirected_to_google',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'redirected_to_google' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function qrScan(): BelongsTo
    {
        return $this->belongsTo(QrScan::class);
    }
}
