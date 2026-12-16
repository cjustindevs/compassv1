@php $shown = preg_replace('#^https?://#', '', $login); @endphp
<!doctype html>
<html lang="en">
<body style="margin:0;padding:24px;background:#f4f7f5;font-family:Arial,sans-serif;color:#173a2b;line-height:1.6">
    <div style="max-width:520px;margin:0 auto;background:#ffffff;border:1px solid #dce6df;border-radius:12px;padding:28px">
        <h1 style="font-size:22px;margin:0 0 16px">COMPASS</h1>
        <p style="margin:0 0 12px">Your COMPASS nickname is <strong>{{ $nickname }}</strong>. Sign in at <a href="{{ $login }}" style="color:#078749">{{ $shown }}</a>.</p>
        <p style="margin:0 0 20px"><a href="{{ $login }}" style="display:inline-block;padding:12px 20px;border-radius:8px;background:#078749;color:#ffffff;font-weight:bold;text-decoration:none">Sign in</a></p>
        <p style="margin:0;font-size:13px;color:#475569">You get this email because someone asked for the nickname of the COMPASS account that uses this address. If it was not you, you can ignore it; your account has not changed.</p>
    </div>
</body>
</html>
