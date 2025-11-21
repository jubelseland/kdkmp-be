<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pendaftaran Anggota Disetujui</title>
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
        .info-item {
            margin: 10px 0;
        }
        .info-label {
            font-weight: bold;
            color: #555;
        }
        .info-value {
            color: #333;
        }
        .highlight {
            background-color: #fef3c7;
            padding: 15px;
            border-radius: 5px;
            margin: 20px 0;
            border-left: 4px solid #f59e0b;
        }
        .footer {
            text-align: center;
            padding-top: 20px;
            border-top: 1px solid #e5e7eb;
            color: #6b7280;
            font-size: 14px;
        }
        .button {
            display: inline-block;
            padding: 12px 30px;
            background-color: #10b981;
            color: #ffffff;
            text-decoration: none;
            border-radius: 5px;
            margin: 20px 0;
            font-weight: bold;
        }
        .button:hover {
            background-color: #059669;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🎉 Selamat!</h1>
            <p style="margin: 10px 0 0 0; color: #6b7280;">Pendaftaran Anda Telah Disetujui</p>
        </div>

        <div class="content">
            <p>Yth. <strong>{{ $member->full_name }}</strong>,</p>

            <p>Kami dengan senang hati memberitahukan bahwa pendaftaran Anda sebagai anggota <strong>{{ $member->cooperative->name ?? config('app.name') }}</strong> telah <strong>DISETUJUI</strong>.</p>

            <div class="info-box">
                <h3>Informasi Keanggotaan Anda:</h3>
                <div class="info-item">
                    <span class="info-label">Nomor Anggota:</span>
                    <span class="info-value">{{ $member->member_number }}</span>
                </div>
                <div class="info-item">
                    <span class="info-label">Nama Lengkap:</span>
                    <span class="info-value">{{ $member->full_name }}</span>
                </div>
                <div class="info-item">
                    <span class="info-label">Tanggal Bergabung:</span>
                    <span class="info-value">{{ $member->join_date->format('d F Y') }}</span>
                </div>
                <div class="info-item">
                    <span class="info-label">Status:</span>
                    <span class="info-value" style="color: #10b981; font-weight: bold;">AKTIF</span>
                </div>
            </div>

            <p>Silakan login ke sistem untuk melihat detail lengkap keanggotaan dan rekening simpanan Anda.</p>

            <p>Jika Anda memiliki pertanyaan, jangan ragu untuk menghubungi kami.</p>

            <p style="margin-top: 30px;">
                Salam hangat,<br>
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

