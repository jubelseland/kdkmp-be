<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Akun Disetujui</title>
</head>
<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
    <table width="100%" cellpadding="0" cellspacing="0" style="background-color: #ffffff; border: 1px solid #e5e7eb;">
        <tr>
            <td style="padding: 30px;">
                <!-- Header -->
                <table width="100%" cellpadding="0" cellspacing="0">
                    <tr>
                        <td style="text-align: center; padding-bottom: 20px; border-bottom: 2px solid #10b981;">
                            <h1 style="color: #10b981; margin: 0; font-size: 24px;">Akun Anda Telah Disetujui</h1>
                        </td>
                    </tr>
                </table>

                <!-- Content -->
                <table width="100%" cellpadding="0" cellspacing="0" style="margin-top: 20px;">
                    <tr>
                        <td>
                            <p>Yth. {{ $user->name }},</p>

                            <p>Akun Anda di {{ config('app.name') }} telah disetujui dan siap digunakan.</p>

                            <!-- Info Box -->
                            <table width="100%" cellpadding="0" cellspacing="0" style="margin: 20px 0; background-color: #f9fafb; border-left: 4px solid #10b981;">
                                <tr>
                                    <td style="padding: 15px;">
                                        <p style="margin: 5px 0; font-weight: bold;">Status Akun</p>
                                        <p style="margin: 5px 0;">Status: Disetujui</p>
                                        <p style="margin: 5px 0;">Email: {{ $user->email }}</p>
                                        <p style="margin: 5px 0;">Koperasi: {{ $user->cooperative->name ?? config('app.name') }}</p>
                                        <p style="margin: 5px 0;">Tanggal: {{ $user->approved_at ? $user->approved_at->format('d F Y') : now()->format('d F Y') }}</p>
                                    </td>
                                </tr>
                            </table>

                            <p>Anda sekarang dapat login ke sistem menggunakan email dan password yang telah Anda daftarkan.</p>

                            <!-- Login Info -->
                            <table width="100%" cellpadding="0" cellspacing="0" style="margin: 20px 0; background-color: #fffbeb; border-left: 4px solid #f59e0b;">
                                <tr>
                                    <td style="padding: 15px;">
                                        <p style="margin: 5px 0; font-weight: bold;">Informasi Login</p>
                                        <p style="margin: 5px 0;">URL: {{ config('app.url') }}/login</p>
                                        <p style="margin: 5px 0;">Email: {{ $user->email }}</p>
                                        <p style="margin: 5px 0;">Password: Gunakan password saat registrasi</p>
                                    </td>
                                </tr>
                            </table>

                            <p>Fitur yang dapat Anda akses:</p>
                            <ul style="margin: 10px 0; padding-left: 20px;">
                                <li>Dashboard koperasi</li>
                                <li>Informasi simpanan</li>
                                <li>Riwayat transaksi</li>
                                <li>Pengajuan pinjaman</li>
                            </ul>

                            <p>Jika Anda memiliki pertanyaan, silakan hubungi kami.</p>

                            <p style="margin-top: 30px;">
                                Terima kasih,<br>
                                {{ $user->cooperative->name ?? config('app.name') }}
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

