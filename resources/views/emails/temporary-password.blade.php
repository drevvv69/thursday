<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Your Municipality of Victoria Temporary Password</title>
</head>
<body style="margin:0;padding:28px;background:#f4f6fa;font-family:Arial,sans-serif;color:#20283a">
    <div style="max-width:520px;margin:0 auto;padding:30px;background:#fff;border:1px solid #e5e9f0;border-radius:12px">
        <p style="margin:0 0 8px;color:#0f2f63;font-size:12px;font-weight:bold;letter-spacing:1px;text-transform:uppercase">Municipality of Victoria · Oriental Mindoro</p>
        <h1 style="margin:0 0 14px;font-size:22px;color:#0f2f63">Welcome, {{ $user->name }}</h1>
        <p style="line-height:1.6;margin:0 0 12px">Sign in on the portal using your email address and temporary password below. On your first sign-in, you will be prompted to set a permanent password.</p>
        <p style="line-height:1.6;margin:0 0 8px">Email address: <strong>{{ $email }}</strong></p>
        <div style="margin:22px 0;padding:18px;background:#eef2f7;border:1px solid #d5e0f0;border-radius:10px;text-align:center;font-size:22px;font-weight:bold;letter-spacing:2px;color:#0f2f63">{{ $temporaryPassword }}</div>
        <p style="margin:22px 0;text-align:center">
            <a href="{{ $loginUrl }}" style="display:inline-block;padding:14px 22px;border-radius:8px;background:#0b2a5b;color:#fff;font-weight:bold;text-decoration:none">Sign In to the Portal</a>
        </p>
        <p style="line-height:1.6;margin:0 0 10px">Your permanent password must have at least 8 characters, including uppercase and lowercase letters, a number, and a symbol. The temporary password will no longer work after you change it.</p>
        <p style="color:#637087;font-size:13px;line-height:1.6;margin:0">Do not share this temporary password with anyone.</p>
    </div>
</body>
</html>
