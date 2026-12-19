<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerFeedback extends Model
{
    protected $table = 'customer_feedbacks';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'product_quality_rating' => 'integer',
            'gift_presentation_rating' => 'integer',
            'delivery_service_rating' => 'integer',
            'surprise_experience_rating' => 'integer',
            'artist_participation_rating' => 'integer',
            'overall_rating' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
