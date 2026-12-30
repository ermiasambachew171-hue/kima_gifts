<!DOCTYPE html>
<html lang="en">
<body style="margin:0;background:#faf8f5;font-family:Arial,sans-serif;color:#1e2422">
    <div style="max-width:560px;margin:32px auto;background:#fff;border-radius:16px;overflow:hidden;border:1px solid #e8e2d8">
        <div style="background:#0d3b2e;padding:28px;color:#d4af37;font-size:24px;font-weight:bold">Kima Gifts</div>
        <div style="padding:32px">
            <p>Hello {{ $user->name }},</p>
            <h1 style="font-size:22px;color:#0d3b2e">Welcome to Kima Gifts</h1>
            <p style="line-height:1.7;color:#66736d">Your account is ready. You can order now—no email-verification step is required. Save recipients, follow every tracking stage, and keep your order history together.</p>
            <p><a href="{{ route('checkout') }}" style="display:inline-block;background:#d4af37;color:#072a21;padding:13px 22px;border-radius:999px;text-decoration:none;font-weight:bold">Start a surprise</a></p>
            <p style="font-size:12px;line-height:1.6;color:#718278">You can also visit <a href="{{ route('dashboard') }}" style="color:#0d3b2e">your Kima account</a>. If you did not create this account, contact Kima Care through our website.</p>
        </div>
    </div>
</body>
</html>
