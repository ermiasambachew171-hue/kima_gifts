<?php

namespace App\Models;

use App\Enums\SurpriseTier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class TestimonialShowcase extends Model
{
    protected $table = 'testimonials_showcases';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'surprise_tier' => SurpriseTier::class,
            'rating' => 'integer',
            'is_featured' => 'boolean',
            'is_approved' => 'boolean',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(Artist::class);
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('is_approved', true);
    }

    public function mediaUrl(): string
    {
        return str_starts_with($this->media_path, '/')
            ? $this->media_path
            : Storage::disk('public')->url($this->media_path);
    }
}
