<?php

namespace App\Enums;

enum OrderStatus: string
{
    case OrderReceived = 'order_received';
    case PaymentConfirmed = 'payment_confirmed';
    case OrderAccepted = 'order_accepted';
    case GiftPreparation = 'gift_preparation';
    case SurpriseArrangement = 'surprise_arrangement';
    case OutForDelivery = 'out_for_delivery';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::OrderReceived => 'Order Received',
            self::PaymentConfirmed => 'Payment Confirmed',
            self::OrderAccepted => 'Order Accepted',
            self::GiftPreparation => 'Gift Preparation',
            self::SurpriseArrangement => 'Surprise Arrangement',
            self::OutForDelivery => 'Out for Delivery / Event Live',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Completed => 'success',
            self::Cancelled => 'danger',
            self::OutForDelivery, self::SurpriseArrangement => 'warning',
            default => 'info',
        };
    }

    public function publicNote(): string
    {
        return match ($this) {
            self::OrderReceived => 'Your order has been received.',
            self::PaymentConfirmed => 'Payment was successfully processed.',
            self::OrderAccepted => 'Your order is now being processed.',
            self::GiftPreparation => 'Your gift is being prepared with care.',
            self::SurpriseArrangement => 'Our team is arranging the selected occasion services and surprise for the recipient.',
            self::OutForDelivery => 'Your surprise is on the way!',
            self::Completed => 'Your gift was delivered. We hope it made their day!',
            self::Cancelled => 'This order was cancelled. Please contact support for assistance.',
        };
    }

    public function next(): ?self
    {
        return match ($this) {
            self::OrderReceived => self::PaymentConfirmed,
            self::PaymentConfirmed => self::OrderAccepted,
            self::OrderAccepted => self::GiftPreparation,
            self::GiftPreparation => self::SurpriseArrangement,
            self::SurpriseArrangement => self::OutForDelivery,
            self::OutForDelivery => self::Completed,
            self::Completed, self::Cancelled => null,
        };
    }

    /** @return list<self> */
    public static function trackingStages(): array
    {
        return [
            self::OrderReceived, self::PaymentConfirmed, self::OrderAccepted,
            self::GiftPreparation, self::SurpriseArrangement, self::OutForDelivery, self::Completed,
        ];
    }
}
