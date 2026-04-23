<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Reset Password</title>
  <style>
    body {
      font-family: Arial, sans-serif;
      line-height: 1.6;
      color: #333;
      max-width: 600px;
      margin: 0 auto;
      padding: 20px;
    }

    .container {
      background-color: #f9f9f9;
      border-radius: 10px;
      padding: 30px;
      box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
    }

    .header {
      text-align: center;
      margin-bottom: 30px;
    }

    .header h1 {
      color: #dc2626;
      margin: 0;
    }

    .content {
      background-color: white;
      padding: 20px;
      border-radius: 8px;
      margin-bottom: 20px;
    }

    .otp-code {
      background-color: #dc2626;
      color: white;
      font-size: 32px;
      font-weight: bold;
      text-align: center;
      padding: 20px;
      border-radius: 8px;
      letter-spacing: 8px;
      margin: 20px 0;
    }

    .info {
      background-color: #fef2f2;
      border-left: 4px solid #dc2626;
      padding: 15px;
      margin: 20px 0;
      border-radius: 4px;
    }

    .footer {
      text-align: center;
      color: #666;
      font-size: 14px;
      margin-top: 20px;
    }

    .warning {
      color: #dc2626;
      font-weight: bold;
    }
  </style>
</head>

<body>
  <div class="container">
    <div class="header">
      <h1>{{ config('app.name') }}</h1>
      <p>Reset Password</p>
    </div>

    <div class="content">
      <p>Halo <strong>{{ $userName }}</strong>,</p>

      <p>Kami menerima permintaan untuk mereset password akun Anda. Gunakan kode OTP berikut untuk mereset password:</p>

      <div class="otp-code">
        {{ $token }}
      </div>

      <div class="info">
        <p style="margin: 0;"><strong>⏰ Kode OTP ini berlaku selama 60 menit</strong></p>
      </div>

      <p>Masukkan kode OTP di atas pada aplikasi untuk melanjutkan proses reset password.</p>

      <p class="warning">⚠️ Jika Anda tidak meminta reset password, abaikan email ini. Password Anda tidak akan berubah.</p>
    </div>

    <div class="footer">
      <p>Email ini dikirim secara otomatis, mohon tidak membalas email ini.</p>
      <p>&copy; {{ date('Y') }} {{ config('app.name') }}. All rights reserved.</p>
    </div>
  </div>
</body>

</html>