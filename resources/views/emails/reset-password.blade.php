<!DOCTYPE html>
<html lang="en">
<body style="margin:0;background:#faf8f5;font-family:Arial,sans-serif;color:#1e2422">
    <div style="max-width:560px;margin:32px auto;background:#fff;border-radius:16px;overflow:hidden;border:1px solid #e8e2d8">
        <div style="background:#0d3b2e;padding:28px;color:#d4af37;font-size:24px;font-weight:bold">Kima Gifts</div>
        <div style="padding:32px">
            <p>Hello {{ $name }},</p>
            <h1 style="font-size:22px;color:#0d3b2e">Reset your password</h1>
            <p style="line-height:1.7;color:#66736d">We received a request to reset your Kima Gifts password. Choose a new password using the secure button below.</p>
            <p><a href="{{ $url }}" style="display:inline-block;background:#d4af37;color:#072a21;padding:13px 22px;border-radius:999px;text-decoration:none;font-weight:bold">Choose a new password</a></p>
            <p style="line-height:1.7;color:#66736d">This secure link expires in <strong>{{ $expires }} minutes</strong>. If you did not request a password reset, you can ignore this email. Your password will not change.</p>
            <p style="font-size:12px;line-height:1.6;color:#718278">If the button does not open, copy this link into your browser:<br><a href="{{ $url }}" style="color:#0d3b2e;overflow-wrap:anywhere">{{ $url }}</a></p>
        </div>
    </div>
</body>
</html>
