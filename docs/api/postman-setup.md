# 📱 Postman Setup Guide

Panduan lengkap untuk setup Postman collection dan environment untuk testing API.

## 🚀 Quick Setup

### 1. Environment Variables

Buat environment baru di Postman dengan nama `Koperasi API`:

```json
{
    "base_url": "http://127.0.0.1:8000/api",
    "token": "",
    "user_id": "",
    "user_name": "",
    "user_email": "",
    "cooperative_id": ""
}
```

### 2. Collection Structure

Buat collection dengan struktur berikut:

```
📁 Koperasi API
├── 📁 Authentication
│   ├── POST Login
│   ├── POST Register
│   ├── POST Logout
│   ├── GET Profile
│   ├── POST Verify Member
│   └── GET Member Verification Status
├── 📁 Location Data
│   ├── GET Provinces
│   ├── GET Regencies
│   ├── GET Districts
│   ├── GET Villages
│   ├── GET Cooperatives
│   └── GET Cooperative Location
└── 📁 Savings
    ├── GET Accounts
    ├── GET Account Detail
    └── GET Total Balance
```

---

## 🔐 Authentication Scripts

### Login - Pre-request Script

```javascript
// Clear previous token
pm.environment.set("token", "");
pm.environment.set("user_id", "");
pm.environment.set("user_name", "");
pm.environment.set("user_email", "");
pm.environment.set("cooperative_id", "");
```

### Login - Test Script

```javascript
pm.test("Status code is 200 OK", function () {
    pm.response.to.have.status(200);
});

// Auto-save token dan data user ke environment
if (pm.response.code === 200) {
    const response = pm.response.json();

    if (response.data.access_token) {
        pm.environment.set("token", response.data.access_token);
        console.log("Token saved:", response.data.access_token);
    }

    if (response.data.user) {
        pm.environment.set("user_id", response.data.user.id);
        pm.environment.set("user_name", response.data.user.name);
        pm.environment.set("user_email", response.data.user.email);
        pm.environment.set("cooperative_id", response.data.user.cooperative_id);
        console.log("User data saved:", response.data.user.name);
    }
}
```

### Logout - Test Script

```javascript
pm.test("Status code is 200 OK", function () {
    pm.response.to.have.status(200);
});

// Clear all user data after successful logout
if (pm.response.code === 200) {
    pm.environment.set("token", "");
    pm.environment.set("user_id", "");
    pm.environment.set("user_name", "");
    pm.environment.set("user_email", "");
    pm.environment.set("cooperative_id", "");
    console.log("All user data cleared from environment.");
}
```

---

## 🏦 Savings API Scripts

### Pre-request Script (untuk semua endpoint simpanan)

```javascript
// Set authorization header
pm.request.headers.add({
    key: "Authorization",
    value: "Bearer " + pm.environment.get("token"),
});

// Set content type
pm.request.headers.add({
    key: "Content-Type",
    value: "application/json",
});
```

### Test Script (untuk semua endpoint simpanan)

```javascript
pm.test("Status code is 200 OK", function () {
    pm.response.to.have.status(200);
});

pm.test("Response has success field", function () {
    const response = pm.response.json();
    pm.expect(response).to.have.property("success");
    pm.expect(response.success).to.be.true;
});

pm.test("Response has message field", function () {
    const response = pm.response.json();
    pm.expect(response).to.have.property("message");
});

pm.test("Response has data field", function () {
    const response = pm.response.json();
    pm.expect(response).to.have.property("data");
});
```

---

## 📋 Collection Examples

### Login Request

```http
POST {{base_url}}/auth/login
Content-Type: application/json

{
    "email": "john@example.com",
    "password": "password123"
}
```

### Register Request

```http
POST {{base_url}}/auth/register
Content-Type: application/json

{
    "name": "John Doe",
    "email": "john@example.com",
    "password": "password123",
    "password_confirmation": "password123",
    "province_id": 1,
    "regency_id": 1,
    "district_id": 1,
    "village_id": 1,
    "cooperative_id": 1
}
```

### Verify Member Request

```http
POST {{base_url}}/auth/verify-member
Authorization: Bearer {{token}}
Content-Type: multipart/form-data

Form Data:
- nik: 1234567890123456
- full_name: John Doe
- gender: male
- address: Jl. Contoh No. 123
- phone: 08123456789
- ktp_photo: [file]
- selfie_photo: [file]
```

### Get Accounts Request

```http
GET {{base_url}}/savings/accounts
Authorization: Bearer {{token}}
Content-Type: application/json
```

---

## 🎯 Testing Workflow

### 1. Authentication Flow

1. **Login** - Dapatkan token dan user data
2. **Profile** - Verifikasi data user
3. **Verify Member** - Upload dokumen (jika belum)
4. **Member Status** - Cek status verifikasi

### 2. Savings Flow

1. **Total Balance** - Lihat ringkasan saldo
2. **Accounts** - Lihat daftar rekening
3. **Account Detail** - Lihat detail rekening tertentu

### 3. Location Data Flow

1. **Provinces** - Pilih provinsi
2. **Regencies** - Pilih kabupaten/kota
3. **Districts** - Pilih kecamatan
4. **Villages** - Pilih kelurahan/desa
5. **Cooperatives** - Pilih koperasi

---

## 🔧 Environment Management

### Development Environment

```json
{
    "base_url": "http://127.0.0.1:8000/api",
    "token": "",
    "user_id": "",
    "user_name": "",
    "user_email": "",
    "cooperative_id": ""
}
```

### Production Environment

```json
{
    "base_url": "https://api.koperasi.com/api",
    "token": "",
    "user_id": "",
    "user_name": "",
    "user_email": "",
    "cooperative_id": ""
}
```

---

## 📱 Mobile App Integration Tips

### 1. Token Management

```javascript
// Save token to secure storage
const token = response.data.access_token;
await SecureStore.setItemAsync('auth_token', token);

// Use token in subsequent requests
const token = await SecureStore.getItemAsync('auth_token');
headers: {
    'Authorization': `Bearer ${token}`,
    'Content-Type': 'application/json'
}
```

### 2. Error Handling

```javascript
// Handle different error scenarios
if (response.status === 401) {
    // Token expired, redirect to login
    navigation.navigate("Login");
} else if (response.status === 422) {
    // Validation errors
    setErrors(response.data.errors);
} else if (response.status === 500) {
    // Server error
    showError("Terjadi kesalahan server");
}
```

### 3. Data Formatting

```javascript
// Use raw values for calculations
const balance = response.data.balance_raw;
const total = balance + newAmount;

// Use formatted values for display
const displayBalance = response.data.balance; // "1.500.000,00"
```

---

## 🚀 Ready to Test!

Setup Postman sudah lengkap! Anda bisa langsung mulai testing API dengan collection dan environment yang sudah dikonfigurasi. 🎉
