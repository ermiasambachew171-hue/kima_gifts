<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChapaWebhookCall extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'signature_valid' => 'boolean',
            'delivery_count' => 'integer',
            'reverification_count' => 'integer',
            'http_status' => 'integer',
            'request_payload' => 'array',
            'verification_payload' => 'array',
            'processed_payload' => 'array',
            'response_payload' => 'array',
            'processing_started_at' => 'datetime',
            'first_received_at' => 'datetime',
            'last_received_at' => 'datetime',
            'last_reverified_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function paymentTransaction(): BelongsTo
    {
        return $this->belongsTo(PaymentTransaction::class);
    }

    /** @return array<string, mixed> */
    public function toAuditArray(bool $includeSensitive = false): array
    {
        $data = [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'order_number' => $this->order?->order_number,
            'payment_transaction_id' => $this->payment_transaction_id,
            'delivery_count' => $this->delivery_count,
            'reverification_count' => $this->reverification_count,
            'signature_valid' => $this->signature_valid,
            'signature_method' => $this->signature_method,
            'webhook_type' => $this->webhook_type,
            'event' => $this->event,
            'provider_status' => $this->provider_status,
            'mode' => $this->mode,
            'merchant_reference' => $this->merchant_reference,
            'chapa_reference' => $this->chapa_reference,
            'processing_status' => $this->processing_status,
            'http_status' => $this->http_status,
            'verification' => $this->verification_payload,
            'processed' => $this->processed_payload,
            'response' => $this->response_payload,
            'error_message' => $this->error_message,
            'first_received_at' => $this->first_received_at?->toISOString(),
            'last_received_at' => $this->last_received_at?->toISOString(),
            'last_reverified_at' => $this->last_reverified_at?->toISOString(),
            'processed_at' => $this->processed_at?->toISOString(),
        ];

        if ($includeSensitive) {
            $data['payload_hash'] = $this->payload_hash;
            $data['request_payload'] = $this->request_payload;
            $data['ip_address'] = $this->ip_address;
            $data['user_agent'] = $this->user_agent;
        }

        return $data;
    }
}
