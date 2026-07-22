<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $subject }}</title>
</head>
<body style="font-family: Arial, sans-serif; color: #111827; line-height: 1.6;">
    <p>Halo {{ $pendingRegistration->name }},</p>
    <p>Gunakan kode berikut untuk memverifikasi pendaftaran akun Shopindy Anda:</p>
    <p style="font-size: 30px; font-weight: 700; letter-spacing: 8px;">{{ $verificationCode }}</p>
    <p>Kode ini berlaku selama 10 menit.</p>
    <p>Jika Anda tidak memulai pendaftaran ini, abaikan email ini.</p>
</body>
</html>
