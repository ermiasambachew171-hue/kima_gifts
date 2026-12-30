<!DOCTYPE html>
<html lang="en">
<body style="margin:0;background:#faf8f5;font-family:Arial,sans-serif;color:#1e2422">
    <div style="max-width:560px;margin:32px auto;background:#fff;border-radius:16px;overflow:hidden;border:1px solid #e8e2d8">
        <div style="background:#0d3b2e;padding:28px;color:#d4af37;font-size:24px;font-weight:bold">Kima Gifts</div>
        <div style="padding:32px">
            <p>Hello {{ $order->buyer_name }},</p>
            <h1 style="font-size:22px;color:#0d3b2e">{{ $order->status->label() }}</h1>
            <p style="line-height:1.7;color:#66736d">{{ $history->public_note }}</p>
            <p style="padding:16px;background:#faf8f5;border-radius:10px"><strong>Order:</strong> {{ $order->order_number }}</p>
            <p style="line-height:1.7"><strong>Occasion:</strong> {{ $order->occasion?->name }}<br><strong>Gift bundle:</strong> {{ $order->package?->name }}<br><strong>Service tier:</strong> {{ $order->servicePackage?->name }}@if ($order->artist)<br><strong>Assigned artist:</strong> {{ $order->artist->name }} ({{ $order->artist_service }})@endif</p>
            <p><a href="{{ url('/track?order='.$order->order_number) }}" style="display:inline-block;background:#d4af37;color:#072a21;padding:13px 22px;border-radius:999px;text-decoration:none;font-weight:bold">Track your surprise</a></p>
            <p style="font-size:12px;color:#718278">For your privacy, sign in with the buyer email or phone used at checkout to view full tracking details.</p>
        </div>
    </div>
</body>
</html>
