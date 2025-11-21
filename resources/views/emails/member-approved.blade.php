<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pendaftaran Anggota Disetujui</title>
</head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
    <table width="100%" cellpadding="0" cellspacing="0" style="background-color: #ffffff; border: 1px solid #e5e7eb;">
        <tr>
            <td style="padding: 30px;">
                <!-- Header -->
                <table width="100%" cellpadding="0" cellspacing="0">
                    <tr>
                        <td style="text-align: center; padding-bottom: 20px; border-bottom: 2px solid #10b981;">
                            <h1 style="color: #10b981; margin: 0; font-size: 24px;">Pendaftaran Anggota Disetujui</h1>
                        </td>
                    </tr>
                </table>

                <!-- Content -->
                <table width="100%" cellpadding="0" cellspacing="0" style="margin-top: 20px;">
                    <tr>
                        <td>
                            <p>Yth. {{ $member->full_name }},</p>

                            <p>Pendaftaran Anda sebagai anggota {{ $member->cooperative->name ?? config('app.name') }} telah disetujui.</p>

                            <!-- Info Box -->
                            <table width="100%" cellpadding="0" cellspacing="0" style="margin: 20px 0; background-color: #f9fafb; border-left: 4px solid #10b981;">
                                <tr>
                                    <td style="padding: 15px;">
                                        <p style="margin: 5px 0; font-weight: bold;">Informasi Keanggotaan</p>
                                        <p style="margin: 5px 0;">Nomor Anggota: {{ $member->member_number }}</p>
                                        <p style="margin: 5px 0;">Nama: {{ $member->full_name }}</p>
                                        <p style="margin: 5px 0;">Tanggal Bergabung: {{ $member->join_date->format('d F Y') }}</p>
                                        <p style="margin: 5px 0;">Status: AKTIF</p>
                                    </td>
                                </tr>
                            </table>

                            <p>Rekening simpanan Anda telah dibuat dan siap digunakan. Silakan login ke sistem untuk melihat detail lengkap.</p>

                            <p>Jika Anda memiliki pertanyaan, silakan hubungi kami.</p>

                            <p style="margin-top: 30px;">
                                Salam,<br>
                                {{ $member->cooperative->name ?? config('app.name') }}
                            </p>
                        </td>
                    </tr>
                </table>

                <!-- Footer -->
                <table width="100%" cellpadding="0" cellspacing="0" style="margin-top: 20px; padding-top: 20px; border-top: 1px solid #e5e7eb;">
                    <tr>
                        <td style="text-align: center; color: #6b7280; font-size: 12px;">
                            <p>Email ini dikirim secara otomatis.</p>
                            <p>&copy; {{ date('Y') }} {{ config('app.name') }}</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>

