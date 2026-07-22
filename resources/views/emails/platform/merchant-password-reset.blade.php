<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $subject }}</title>
</head>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <p>Hi {{ $user->name }},</p>
    <p>We received a request to reset your Shopindy password.</p>
    <p><a href="{{ $resetUrl }}">{{ $resetUrl }}</a></p>
    <p>This password reset link will expire in {{ config('auth.passwords.users.expire', 60) }} minutes.</p>
    <p>If you did not request this, you can ignore this email.</p>
</body>
</html>
