<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewInsight extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'engine',
        'model_name',
        'analyzed_reviews_count',
        'complaint_reviews_count',
        'average_rating',
        'executive_summary',
        'top_complaints',
        'strengths',
        'action_recommendations',
        'sentiment_breakdown',
        'generated_at',
    ];

    protected function casts(): array
    {
        return [
            'analyzed_reviews_count' => 'integer',
            'complaint_reviews_count' => 'integer',
            'average_rating' => 'float',
            'top_complaints' => 'array',
            'strengths' => 'array',
            'action_recommendations' => 'array',
            'sentiment_breakdown' => 'array',
            'generated_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
