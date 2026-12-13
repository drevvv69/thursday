<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Your Municipality of Victoria Account Activation and Temporary Password</title>
</head>
<body style="margin:0;padding:28px;background:#f4f6fa;font-family:Arial,sans-serif;color:#20283a">
    <div style="max-width:520px;margin:0 auto;padding:30px;background:#fff;border:1px solid #e5e9f0;border-radius:12px">
        <p style="margin:0 0 8px;color:#0f2f63;font-size:12px;font-weight:bold;letter-spacing:1px;text-transform:uppercase">Municipality of Victoria · Oriental Mindoro</p>
        <h1 style="margin:0 0 14px;font-size:22px;color:#0f2f63">Welcome, {{ $name }}</h1>
        <p style="line-height:1.6;margin:0 0 12px">
            Your {{ strtolower($role ?? 'municipal') }} account has been provisioned. Sign in using your email address (<strong>{{ $email }}</strong>) and this temporary password:
        </p>
        <div style="margin:22px 0;padding:18px;background:#eef2f7;border:1px solid #d5e0f0;border-radius:10px;text-align:center;font-size:22px;font-weight:bold;letter-spacing:2px;color:#0f2f63">{{ $temporaryPassword }}</div>
        @if(!empty($activationCode))
            <p style="line-height:1.6;margin:0 0 8px">Use this 6-digit activation code to verify your email address:</p>
            <div style="margin:12px 0;padding:16px;background:#eef3fa;border:1px solid #d5e0f0;border-radius:10px;text-align:center;font-size:30px;font-weight:bold;letter-spacing:8px;color:#0b2a5b">{{ $activationCode }}</div>
            <p style="line-height:1.6;margin:0 0 10px">This code expires in <strong>{{ $minutes }} minutes</strong> and can only be used once.</p>
        @else
            <p style="line-height:1.6;margin:0 0 10px">Verify the separate 6-digit email activation code first.</p>
        @endif
        <p style="line-height:1.6;margin:0 0 10px">After sign-in, you must choose a new password of at least 8 characters with uppercase and lowercase letters, a number, and a symbol. The temporary password will no longer work after you change it.</p>
        <p style="color:#637087;font-size:13px;line-height:1.6;margin:0">Do not share this temporary password with anyone.</p>
    </div>
</body>
</html>
