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
        .member-box {
            background-color: #fffbeb;
            border-left: 4px solid #f59e0b;
            padding: 15px;
            margin: 20px 0;
            border-radius: 5px;
        }
        .member-box h4 {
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
                <p style="margin: 5px 0;">Kami dengan senang hati memberitahukan bahwa pendaftaran Anda sebagai anggota telah <strong>disetujui</strong>.</p>
            </div>

            <div class="member-box">
                <h4>Informasi Keanggotaan</h4>
                <p style="margin: 5px 0;"><strong>Nomor Anggota:</strong> {{ $member->member_number }}</p>
                <p style="margin: 5px 0;"><strong>Nama Lengkap:</strong> {{ $member->full_name }}</p>
                <p style="margin: 5px 0;"><strong>Tanggal Bergabung:</strong> {{ $member->join_date->format('d F Y') }}</p>
                <p style="margin: 5px 0;"><strong>Status:</strong> AKTIF</p>
            </div>

            <p>Rekening simpanan Anda telah dibuat dan siap digunakan. Anda dapat login ke sistem untuk melihat detail lengkap keanggotaan dan transaksi Anda.</p>

            <div class="contact-box">
                <h4 style="margin-top: 0; color: #1e40af;">Butuh Bantuan?</h4>
                <p style="margin: 5px 0;">Jika Anda memiliki pertanyaan atau memerlukan informasi lebih lanjut, silakan hubungi kami melalui:</p>
                <ul style="margin: 10px 0;">
                    <li>Email: {{ config('mail.from.address') }}</li>
                    <li>Atau kunjungi kantor kami</li>
                </ul>
            </div>

            <p style="margin-top: 30px;">
                Terima kasih telah bergabung dengan kami.<br>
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

