<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pendaftaran Anggota Ditolak</title>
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
            border-bottom: 3px solid #ef4444;
        }
        .header h1 {
            color: #ef4444;
            margin: 0;
            font-size: 28px;
        }
        .content {
            padding: 30px 0;
        }
        .info-box {
            background-color: #fef2f2;
            border-left: 4px solid #ef4444;
            padding: 15px;
            margin: 20px 0;
            border-radius: 5px;
        }
        .info-box h3 {
            margin-top: 0;
            color: #dc2626;
        }
        .reason-box {
            background-color: #fffbeb;
            border-left: 4px solid #f59e0b;
            padding: 15px;
            margin: 20px 0;
            border-radius: 5px;
        }
        .reason-box h4 {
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
            <p style="margin: 10px 0 0 0; color: #6b7280;">Status Pendaftaran Anggota</p>
        </div>

        <div class="content">
            <p>Yth. <strong>{{ $member->full_name }}</strong>,</p>

            <p>Terima kasih atas minat Anda untuk bergabung dengan <strong>{{ $member->cooperative->name ?? config('app.name') }}</strong>.</p>

            <div class="info-box">
                <h3>Status Pendaftaran</h3>
                <p style="margin: 5px 0;">Mohon maaf, pendaftaran Anda sebagai anggota <strong>belum dapat disetujui</strong> pada saat ini.</p>
            </div>

            @if($reason)
            <div class="reason-box">
                <h4>Alasan:</h4>
                <p style="margin: 5px 0;">{{ $reason }}</p>
            </div>
            @endif

            <p>Kami menghargai waktu dan usaha Anda dalam proses pendaftaran ini. Keputusan ini diambil setelah pertimbangan yang matang.</p>

            <div class="contact-box">
                <h4 style="margin-top: 0; color: #1e40af;">Butuh Informasi Lebih Lanjut?</h4>
                <p style="margin: 5px 0;">Jika Anda memiliki pertanyaan atau memerlukan klarifikasi lebih lanjut mengenai keputusan ini, silakan hubungi kami melalui:</p>
                <ul style="margin: 10px 0;">
                    <li>Email: {{ config('mail.from.address') }}</li>
                    <li>Atau kunjungi kantor kami</li>
                </ul>
            </div>

            <p>Anda dapat mendaftar kembali di masa mendatang setelah memenuhi persyaratan yang diperlukan.</p>

            <p style="margin-top: 30px;">
                Terima kasih atas pengertian Anda.<br>
                <strong>{{ $member->cooperative->name ?? config('app.name') }}</strong>
            </p>
        </div>

        <div class="footer">
            <p>Email ini dikirim secara otomatis. Mohon tidak membalas email ini.</p>
            <p>&copy; {{ date('Y') }} {{ config('app.name') }}. All rights reserved.</p>
        </div>
    </div>
</body>
</html>

