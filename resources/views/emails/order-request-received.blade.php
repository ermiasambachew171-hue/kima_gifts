<!DOCTYPE html>
<html lang="en">
<body style="margin:0;background:#faf8f5;font-family:Arial,sans-serif;color:#1e2422">
    <div style="max-width:560px;margin:32px auto;background:#fff;border-radius:16px;overflow:hidden;border:1px solid #e8e2d8">
        <div style="background:#0d3b2e;padding:28px;color:#d4af37;font-size:24px;font-weight:bold">Kima Gifts</div>
        <div style="padding:32px">
            <p>Hello {{ $order->buyer_name }},</p>
            <h1 style="font-size:22px;color:#0d3b2e">We received your order request</h1>
            <p style="line-height:1.7;color:#66736d">Your occasion bundle is saved under your Kima account. @if ($order->payment_gateway === 'demo') This is a local demo only; no real charge or order was placed. @else Complete the secure Chapa payment to confirm the order. @endif</p>
            <p style="padding:16px;background:#faf8f5;border-radius:10px;line-height:1.8"><strong>Order:</strong> {{ $order->order_number }}<br><strong>Occasion:</strong> {{ $order->occasion?->name }}<br><strong>Gift bundle:</strong> {{ $order->package?->name }}<br><strong>Service tier:</strong> {{ $order->servicePackage?->name }}<br><strong>Total:</strong> {{ $order->currency }} {{ number_format((float) $order->total_amount, 2) }}</p>
            <p><a href="{{ route('orders.track', ['order' => $order->order_number]) }}" style="display:inline-block;background:#d4af37;color:#072a21;padding:13px 22px;border-radius:999px;text-decoration:none;font-weight:bold">View order & payment status</a></p>
            <p style="font-size:12px;line-height:1.6;color:#718278">Sign in to the Kima account used for this order to view its history and full tracking details. We will email you when payment is confirmed and when the tracking status changes.</p>
        </div>
    </div>
</body>
</html>
