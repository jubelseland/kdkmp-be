# API Endpoint: Forgot Password & Reset Password

## Overview
API endpoint untuk fitur lupa password yang digunakan oleh aplikasi mobile (Flutter). Menggunakan sistem **OTP (One-Time Password) 6 digit** yang dikirim via email.

## Base URL
```
http://127.0.0.1:8000/api/auth
```

## Flow Diagram

```
User (Flutter App)
    ↓
1. Input Email → POST /forgot-password
    ↓
Backend: Generate OTP → Kirim ke Email
    ↓
2. User: Cek Email → Input OTP di App
    ↓
3. Cek OTP → POST /verify-otp
    ↓
Backend: Return Valid/Invalid
    ↓
4. Input Password Baru → POST /reset-password
    ↓
Backend: Validasi OTP lagi → Update Password
    ↓
5. Success → User login dengan password baru
```

---

## Endpoints

### 1. Forgot Password (Request OTP)
Mengirim kode OTP 6 digit ke email user untuk reset password.

**Endpoint:**
```
POST /api/auth/forgot-password
```

**Headers:**
```
Content-Type: application/json
Accept: application/json
```

**Request Body:**
```json
{
  "email": "user@example.com"
}
```

**Response Success (200):**
```json
{
  "success": true,
  "message": "Kode OTP telah dikirim ke email Anda. Kode berlaku selama 60 menit.",
  "data": {
    "email": "user@example.com"
  }
}
```

**Response Error - Validation (422):**
```json
{
  "success": false,
  "message": "Validasi gagal",
  "errors": {
    "email": [
      "Email wajib diisi",
      "Format email tidak valid",
      "Email tidak terdaftar"
    ]
  }
}
```

**Response Error - Email Failed (500):**
```json
{
  "success": false,
  "message": "Gagal mengirim email. Silakan coba lagi nanti."
}
```

---

### 2. Verify OTP (Cek Validitas Token)
Memverifikasi apakah kode OTP valid dan belum expired. Digunakan di Halaman Input OTP sebelum lanjut ke Input Password.

**Endpoint:**
```
POST /api/auth/verify-otp
```

**Headers:**
```
Content-Type: application/json
Accept: application/json
```

**Request Body:**
```json
{
  "email": "user@example.com",
  "token": "123456"
}
```

**Response Success (200):**
```json
{
  "success": true,
  "message": "Kode OTP valid"
}
```

**Response Error - Invalid/Expired (422):**
```json
{
  "success": false,
  "message": "Kode OTP tidak valid" 
}
```

---

### 3. Reset Password (Update Password)
Memverifikasi kode OTP (sekali lagi) dan mengupdate password user.

**Endpoint:**
```
POST /api/auth/reset-password
```

**Headers:**
```
Content-Type: application/json
Accept: application/json
```

**Request Body:**
```json
{
  "email": "user@example.com",
  "token": "123456",
  "password": "NewPassword123!",
  "password_confirmation": "NewPassword123!"
}
```

**Response Success (200):**
```json
{
  "success": true,
  "message": "Password berhasil direset. Silakan login dengan password baru Anda."
}
```

**Response Error - Invalid OTP (422):**
```json
{
  "success": false,
  "message": "Kode OTP tidak valid"
}
```

**Response Error - Expired OTP (422):**
```json
{
  "success": false,
  "message": "Token sudah kadaluarsa. Silakan request token baru."
}
```

**Response Error - Password Mismatch (422):**
```json
{
  "success": false,
  "message": "Validasi gagal",
  "errors": {
    "password": [
      "Konfirmasi password tidak cocok"
    ]
  }
}
```

**Response Error - Validation (422):**
```json
{
  "success": false,
  "message": "Validasi gagal",
  "errors": {
    "email": ["Email wajib diisi"],
    "token": ["Token wajib diisi"],
    "password": ["Password minimal 8 karakter"]
  }
}
```

---

## Field Descriptions

### Forgot Password Request
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `email` | string | Yes | Email user yang terdaftar |

### Reset Password Request
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| `email` | string | Yes | Email user yang terdaftar |
| `token` | string | Yes | Kode OTP 6 digit yang diterima via email |
| `password` | string | Yes | Password baru (minimal 8 karakter) |
| `password_confirmation` | string | Yes | Konfirmasi password baru (harus sama dengan password) |

---

## Security Features

### 1. **OTP Expiration**
- OTP berlaku selama **60 menit**
- Setelah expired, user harus request OTP baru

### 2. **Token Hashing**
- OTP di-hash menggunakan bcrypt sebelum disimpan di database
- Tidak mungkin melihat OTP asli dari database

### 3. **Rate Limiting**
- Endpoint dilindungi dengan throttle `auth` middleware
- Mencegah brute force attack

### 4. **Token Revocation**
- Setelah password berhasil direset, semua access token user di-revoke
- User harus login ulang dengan password baru

### 5. **Generic Error Messages**
- Untuk keamanan, tidak mengungkapkan apakah email terdaftar atau tidak
- Menghindari email enumeration attack

---

## Example Usage in Flutter

### 1. Request OTP (Forgot Password)

```dart
import 'package:http/http.dart' as http;
import 'dart:convert';

Future<void> requestPasswordReset(String email) async {
  final url = Uri.parse('http://127.0.0.1:8000/api/auth/forgot-password');
  
  try {
    final response = await http.post(
      url,
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
      },
      body: jsonEncode({
        'email': email,
      }),
    );

    final data = jsonDecode(response.body);

    if (response.statusCode == 200 && data['success']) {
      // OTP sent successfully
      print('OTP sent to: ${data['data']['email']}');
      // Navigate to OTP input screen
    } else {
      // Handle error
      print('Error: ${data['message']}');
    }
  } catch (e) {
    print('Network error: $e');
  }
}
```

### 2. Reset Password with OTP

```dart
Future<void> resetPassword({
  required String email,
  required String otp,
  required String newPassword,
  required String confirmPassword,
}) async {
  final url = Uri.parse('http://127.0.0.1:8000/api/auth/reset-password');
  
  try {
    final response = await http.post(
      url,
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
      },
      body: jsonEncode({
        'email': email,
        'token': otp,
        'password': newPassword,
        'password_confirmation': confirmPassword,
      }),
    );

    final data = jsonDecode(response.body);

    if (response.statusCode == 200 && data['success']) {
      // Password reset successful
      print('Success: ${data['message']}');
      // Navigate to login screen
    } else {
      // Handle error
      print('Error: ${data['message']}');
      
      // Check for specific errors
      if (data['message'].contains('tidak valid')) {
        print('Invalid OTP');
      } else if (data['message'].contains('kadaluarsa')) {
        print('OTP expired');
      }
    }
  } catch (e) {
    print('Network error: $e');
  }
}
```

### 3. Complete Flutter Flow Example

```dart
class ForgotPasswordScreen extends StatefulWidget {
  @override
  _ForgotPasswordScreenState createState() => _ForgotPasswordScreenState();
}

class _ForgotPasswordScreenState extends State<ForgotPasswordScreen> {
  final _emailController = TextEditingController();
  bool _isLoading = false;

  Future<void> _sendOTP() async {
    setState(() => _isLoading = true);
    
    try {
      await requestPasswordReset(_emailController.text);
      
      // Navigate to OTP screen
      Navigator.push(
        context,
        MaterialPageRoute(
          builder: (context) => OTPVerificationScreen(
            email: _emailController.text,
          ),
        ),
      );
    } catch (e) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('Gagal mengirim OTP: $e')),
      );
    } finally {
      setState(() => _isLoading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text('Lupa Password')),
      body: Padding(
        padding: EdgeInsets.all(16.0),
        child: Column(
          children: [
            TextField(
              controller: _emailController,
              decoration: InputDecoration(
                labelText: 'Email',
                hintText: 'Masukkan email Anda',
              ),
              keyboardType: TextInputType.emailAddress,
            ),
            SizedBox(height: 20),
            ElevatedButton(
              onPressed: _isLoading ? null : _sendOTP,
              child: _isLoading
                  ? CircularProgressIndicator()
                  : Text('Kirim Kode OTP'),
            ),
          ],
        ),
      ),
    );
  }
}
```

---

## Testing with cURL

### 1. Request OTP
```bash
curl -X POST "http://127.0.0.1:8000/api/auth/forgot-password" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{
    "email": "user@example.com"
  }'
```

### 2. Reset Password
```bash
curl -X POST "http://127.0.0.1:8000/api/auth/reset-password" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{
    "email": "user@example.com",
    "token": "123456",
    "password": "NewPassword123!",
    "password_confirmation": "NewPassword123!"
  }'
```

---

## Email Configuration

Untuk production, pastikan konfigurasi email sudah benar di `.env`:

### Gmail SMTP
```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=your-email@gmail.com
MAIL_PASSWORD=your-app-password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS="noreply@kdmp.orumah.com"
MAIL_FROM_NAME="KDMP"
```

### Development (Log)
```env
MAIL_MAILER=log
```

Email akan disimpan di `storage/logs/laravel.log`

---

## Notes

1. **OTP Format**: 6 digit angka (000000 - 999999)
2. **Expiration**: 60 menit sejak request
3. **One-Time Use**: Setelah berhasil reset, token otomatis dihapus
4. **Security**: Semua access token user di-revoke setelah reset password
5. **Email Template**: Customizable di `resources/views/emails/password-reset.blade.php`

---

## Troubleshooting

### Email tidak terkirim
- Cek konfigurasi MAIL_* di `.env`
- Cek log di `storage/logs/laravel.log`
- Pastikan firewall tidak memblokir port SMTP

### OTP tidak valid
- Pastikan OTP yang diinput benar (6 digit)
- Cek apakah OTP sudah expired (>60 menit)
- Pastikan email yang digunakan sama dengan saat request OTP

### Password tidak berubah
- Cek validasi password (minimal 8 karakter)
- Pastikan password dan password_confirmation sama
- Cek response error untuk detail masalah
