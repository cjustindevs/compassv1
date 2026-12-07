<!doctype html>
<html lang="en">
<body style="margin:0;padding:24px;background:#f4f7f5;font-family:Arial,sans-serif;color:#173a2b;line-height:1.6">
    <div style="max-width:520px;margin:0 auto;background:#ffffff;border:1px solid #dce6df;border-radius:12px;padding:28px">
        <h1 style="font-size:22px;margin:0 0 16px">COMPASS</h1>
        <p style="margin:0 0 12px">You are invited to join COMPASS as <strong>{{ $role }}</strong>.</p>
        <p style="margin:0 0 20px">Open the link below to set your name and password. The link works once and expires on {{ $expires }}.</p>
        <p style="margin:0 0 20px"><a href="{{ $link }}" style="display:inline-block;padding:12px 20px;border-radius:8px;background:#078749;color:#ffffff;font-weight:bold;text-decoration:none">Complete registration</a></p>
        <p style="margin:0 0 12px;font-size:13px;color:#475569">If the button does not work, copy this address into your browser:<br><span style="word-break:break-all">{{ $link }}</span></p>
        <p style="margin:0;font-size:13px;color:#475569">If you were not expecting this invitation, ignore this email. No account is made unless the link is used. Never share this link.</p>
    </div>
</body>
</html>
