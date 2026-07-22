<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $subject }}</title>
</head>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <p>Hi {{ $user->name }},</p>
    <p>Verify your Shopindy account email by opening this secure link:</p>
    <p><a href="{{ $verificationUrl }}">{{ $verificationUrl }}</a></p>
    <p>If you did not create a Shopindy account, you can ignore this email.</p>
</body>
</html>
