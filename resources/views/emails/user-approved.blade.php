<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Akun Disetujui</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            line-height: 1.6;
            color: #333;
            max-width: 600px;
            margin: 0 auto;
            padding: 20px;
            background-color: #f4f4f4;
        }
        .container {
            background-color: #ffffff;
            border-radius: 10px;
            padding: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .header {
            text-align: center;
            padding-bottom: 20px;
            border-bottom: 3px solid #10b981;
        }
        .header h1 {
            color: #10b981;
            margin: 0;
            font-size: 28px;
        }
        .content {
            padding: 30px 0;
        }
        .info-box {
            background-color: #f0fdf4;
            border-left: 4px solid #10b981;
            padding: 15px;
            margin: 20px 0;
            border-radius: 5px;
        }
        .info-box h3 {
            margin-top: 0;
            color: #059669;
        }
        .login-box {
            background-color: #fffbeb;
            border-left: 4px solid #f59e0b;
            padding: 15px;
            margin: 20px 0;
            border-radius: 5px;
        }
        .login-box h4 {
            margin-top: 0;
            color: #d97706;
        }
        .footer {
            text-align: center;
            padding-top: 20px;
            border-top: 1px solid #e5e7eb;
            color: #6b7280;
            font-size: 14px;
        }
        .contact-box {
            background-color: #f0f9ff;
            border-left: 4px solid #3b82f6;
            padding: 15px;
            margin: 20px 0;
            border-radius: 5px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Pemberitahuan Pendaftaran</h1>
            <p style="margin: 10px 0 0 0; color: #6b7280;">Status Pendaftaran Akun</p>
        </div>

        <div class="content">
            <p>Yth. <strong>{{ $user->name }}</strong>,</p>

            <p>Terima kasih atas minat Anda untuk bergabung dengan <strong>{{ $user->cooperative->name ?? config('app.name') }}</strong>.</p>

            <div class="info-box">
                <h3>Status Pendaftaran</h3>
                <p style="margin: 5px 0;">Kami dengan senang hati memberitahukan bahwa akun Anda telah <strong>disetujui</strong> dan siap digunakan.</p>
            </div>

            <p>Anda sekarang dapat login ke sistem dan mengakses semua fitur yang tersedia.</p>

            <div class="login-box">
                <h4>Informasi Login</h4>
                <p style="margin: 5px 0;"><strong>URL:</strong> {{ config('app.url') }}/login</p>
                <p style="margin: 5px 0;"><strong>Email:</strong> {{ $user->email }}</p>
                <p style="margin: 5px 0;"><strong>Password:</strong> Gunakan password yang Anda buat saat registrasi</p>
            </div>

            <p><strong>Fitur yang dapat Anda akses:</strong></p>
            <ul style="margin: 10px 0;">
                <li>Dashboard koperasi</li>
                <li>Informasi simpanan</li>
                <li>Riwayat transaksi</li>
                <li>Pengajuan pinjaman</li>
                <li>Dan fitur lainnya</li>
            </ul>

            <div class="contact-box">
                <h4 style="margin-top: 0; color: #1e40af;">Butuh Bantuan?</h4>
                <p style="margin: 5px 0;">Jika Anda mengalami kesulitan saat login atau memiliki pertanyaan, silakan hubungi kami melalui:</p>
                <ul style="margin: 10px 0;">
                    <li>Email: {{ config('mail.from.address') }}</li>
                    <li>Atau kunjungi kantor kami</li>
                </ul>
            </div>

            <p style="margin-top: 30px;">
                Terima kasih telah bergabung dengan kami.<br>
                <strong>{{ $user->cooperative->name ?? config('app.name') }}</strong>
            </p>
        </div>

        <div class="footer">
            <p>Email ini dikirim secara otomatis. Mohon tidak membalas email ini.</p>
            <p>&copy; {{ date('Y') }} {{ config('app.name') }}. All rights reserved.</p>
        </div>
    </div>
</body>
</html>

