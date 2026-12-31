<?php

namespace App\Models;

use App\Enums\ArtistBookingStatus;
use App\Enums\BuyerMode;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'delivery_date' => 'date',
            'is_anonymous' => 'boolean',
            'inventory_committed_at' => 'datetime',
            'inventory_restocked_at' => 'datetime',
            'paid_at' => 'datetime',
            'payment_receipt_sent_at' => 'datetime',
            'proof_media_paths' => 'array',
            'buyer_mode' => BuyerMode::class,
            'artist_booking_status' => ArtistBookingStatus::class,
            'payment_status' => PaymentStatus::class,
            'status' => OrderStatus::class,
            'subtotal' => 'decimal:2',
            'package_fee' => 'decimal:2',
            'service_fee' => 'decimal:2',
            'artist_fee' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'bundle_delivery_fee' => 'decimal:2',
            'service_delivery_fee' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'cost_gift_procurement' => 'decimal:2',
            'cost_artist_payout' => 'decimal:2',
            'cost_logistics' => 'decimal:2',
            'cost_packaging_other' => 'decimal:2',
        ];
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function assignedStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_staff_id');
    }

    public function occasion(): BelongsTo
    {
        return $this->belongsTo(Occasion::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(SurprisePackage::class, 'surprise_package_id');
    }

    public function servicePackage(): BelongsTo
    {
        return $this->belongsTo(SurprisePackage::class, 'service_package_id');
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(Artist::class);
    }

    public function artistService(): BelongsTo
    {
        return $this->belongsTo(ArtistService::class, 'artist_service_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->oldest();
    }

    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    public function chapaWebhookCalls(): HasMany
    {
        return $this->hasMany(ChapaWebhookCall::class);
    }

    public function showcases(): HasMany
    {
        return $this->hasMany(TestimonialShowcase::class);
    }

    public function feedback(): HasOne
    {
        return $this->hasOne(CustomerFeedback::class);
    }

    public function totalCost(): float
    {
        return (float) $this->cost_gift_procurement
            + (float) $this->cost_artist_payout
            + (float) $this->cost_logistics
            + (float) $this->cost_packaging_other;
    }

    public function netProfit(): float
    {
        return round((float) $this->total_amount - $this->totalCost(), 2);
    }

    public function profitMargin(): float
    {
        $total = (float) $this->total_amount;

        return $total > 0 ? round($this->netProfit() / $total * 100, 2) : 0.0;
    }
}
