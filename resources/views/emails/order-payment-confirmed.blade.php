<!DOCTYPE html>
<html lang="en">
<body style="margin:0;background:#faf8f5;font-family:Arial,sans-serif;color:#1e2422">
    <div style="max-width:640px;margin:32px auto;background:#fff;border-radius:16px;overflow:hidden;border:1px solid #e8e2d8">
        <div style="background:#0d3b2e;padding:28px;color:#d4af37;font-size:24px;font-weight:bold">Kima Gifts</div>
        <div style="padding:32px">
            <p>Hello {{ $order->buyer_name }},</p>
            <h1 style="font-size:24px;color:#0d3b2e">Payment confirmed</h1>
            <p style="line-height:1.7;color:#66736d">We verified and recorded your payment. This is your itemized receipt for order <strong>{{ $order->order_number }}</strong>. Fulfillment follows the current tracking status shown below.</p>

            <h2 style="font-size:17px;color:#0d3b2e;margin-top:28px">Payment</h2>
            <p style="padding:16px;background:#faf8f5;border-radius:10px;line-height:1.8">
                <strong>Amount paid:</strong> {{ $order->currency }} {{ number_format((float) $order->total_amount, 2) }}<br>
                <strong>Payment method:</strong> {{ ucfirst($order->payment_gateway) }}<br>
                <strong>Payment reference:</strong> {{ $order->payment_reference }}<br>
                <strong>Paid at:</strong> {{ $order->paid_at?->format('M d, Y H:i T') }}<br>
                <strong>Current order status:</strong> {{ $order->status->label() }}
            </p>

            <h2 style="font-size:17px;color:#0d3b2e;margin-top:28px">Buyer</h2>
            <p style="line-height:1.8;color:#66736d">
                {{ $order->buyer_name }}<br>
                {{ $order->buyer_email }}<br>
                {{ $order->buyer_phone }}<br>
                {{ $order->buyer_country }}@if ($order->buyer_city), {{ $order->buyer_city }}@endif
            </p>

            <h2 style="font-size:17px;color:#0d3b2e;margin-top:28px">Recipient and delivery</h2>
            <p style="line-height:1.8;color:#66736d">
                <strong>{{ $order->recipient_name }}</strong><br>
                {{ $order->recipient_phone }}@if ($order->recipient_alternate_phone)<br>Alternate: {{ $order->recipient_alternate_phone }}@endif
                @if ($order->recipient_email)<br>{{ $order->recipient_email }}@endif
            </p>
            <p style="padding:16px;background:#faf8f5;border-radius:10px;line-height:1.8;color:#66736d">
                {{ $order->delivery_address }}<br>
                {{ $order->sub_city }}, {{ $order->delivery_city }}@if ($order->nearby_landmark)<br>Landmark: {{ $order->nearby_landmark }}@endif
                <br><strong>Date:</strong> {{ $order->delivery_date?->format('M d, Y') }}<br>
                <strong>Time:</strong> {{ $order->delivery_time_window }}@if ($order->special_instructions)<br><strong>Instructions:</strong> {{ $order->special_instructions }}@endif
            </p>

            <h2 style="font-size:17px;color:#0d3b2e;margin-top:28px">Occasion and itemized charges</h2>
            <p style="line-height:1.8;color:#66736d"><strong>Occasion:</strong> {{ $summary['occasion']['name'] ?? 'Occasion gift order' }}</p>
            <table role="presentation" style="width:100%;border-collapse:collapse;font-size:14px">
                <tbody>
                @foreach ($summary['items'] as $item)
                    <tr><td style="padding:10px 0;border-bottom:1px solid #e8e2d8;vertical-align:top">
                        <strong>{{ $item['quantity'] }} × {{ $item['name'] }}</strong>
                        @foreach ($item['options'] as $option)<br><span style="color:#718278">{{ $option }}</span>@endforeach
                    </td><td style="padding:10px 0;border-bottom:1px solid #e8e2d8;text-align:right;vertical-align:top">{{ $order->currency }} {{ number_format($item['total'], 2) }}</td></tr>
                @endforeach
                @if ($summary['giftBundle'])<tr><td style="padding:10px 0;border-bottom:1px solid #e8e2d8">{{ $summary['giftBundle']['name'] }} fee</td><td style="padding:10px 0;border-bottom:1px solid #e8e2d8;text-align:right">{{ $order->currency }} {{ number_format($summary['giftBundle']['total'], 2) }}</td></tr>@endif
                @if ($summary['serviceTier'])<tr><td style="padding:10px 0;border-bottom:1px solid #e8e2d8">{{ $summary['serviceTier']['name'] }} fee</td><td style="padding:10px 0;border-bottom:1px solid #e8e2d8;text-align:right">{{ $order->currency }} {{ number_format($summary['serviceTier']['total'], 2) }}</td></tr>@endif
                @if ($summary['artist'])<tr><td style="padding:10px 0;border-bottom:1px solid #e8e2d8">{{ $summary['artist']['name'] }}<br><span style="color:#718278">{{ $summary['artist']['service'] }}</span></td><td style="padding:10px 0;border-bottom:1px solid #e8e2d8;text-align:right;vertical-align:top">{{ $order->currency }} {{ number_format($summary['artist']['total'], 2) }}</td></tr>@endif
                <tr><td style="padding:10px 0;border-bottom:1px solid #e8e2d8">Gifts and extras subtotal</td><td style="padding:10px 0;border-bottom:1px solid #e8e2d8;text-align:right">{{ $order->currency }} {{ number_format($summary['subtotal'], 2) }}</td></tr>
                <tr><td style="padding:10px 0;border-bottom:1px solid #e8e2d8">Bundle delivery</td><td style="padding:10px 0;border-bottom:1px solid #e8e2d8;text-align:right">{{ $order->currency }} {{ number_format($summary['bundleDeliveryFee'], 2) }}</td></tr>
                <tr><td style="padding:10px 0;border-bottom:1px solid #e8e2d8">Tier delivery / equipment</td><td style="padding:10px 0;border-bottom:1px solid #e8e2d8;text-align:right">{{ $order->currency }} {{ number_format($summary['serviceDeliveryFee'], 2) }}</td></tr>
                <tr><td style="padding:14px 0;font-size:17px"><strong>Total paid</strong></td><td style="padding:14px 0;text-align:right;font-size:17px"><strong>{{ $order->currency }} {{ number_format($summary['total'], 2) }}</strong></td></tr>
                </tbody>
            </table>

            @if ($order->greeting_card_message)<h2 style="font-size:17px;color:#0d3b2e;margin-top:28px">Gift message</h2><p style="padding:16px;background:#faf8f5;border-radius:10px;line-height:1.7">{!! nl2br(e($order->greeting_card_message)) !!}</p>@endif
            <p style="line-height:1.7;color:#66736d"><strong>Sender preference:</strong> {{ $order->is_anonymous ? 'Anonymous sender' : 'Named sender' }}</p>
            <p><a href="{{ route('orders.track', ['order' => $order->order_number]) }}" style="display:inline-block;background:#d4af37;color:#072a21;padding:13px 22px;border-radius:999px;text-decoration:none;font-weight:bold">Track your order</a></p>
            <p style="font-size:12px;line-height:1.6;color:#718278">Sign in to the Kima account used for this order to view its private delivery details and full tracking history. Please keep your payment reference for support.</p>
        </div>
    </div>
</body>
</html>
