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
├── 📁 Savings
│   ├── GET Accounts
│   ├── GET Account Detail
│   └── GET Total Balance
└── 📁 Marketplace
    ├── 📁 Stores
    │   ├── GET List Stores
    │   ├── GET Store Detail
    │   └── GET Products by Store
    ├── 📁 Products
    │   ├── GET List Products
    │   └── GET Product Detail
    ├── 📁 Categories
    │   ├── GET List Categories
    │   └── GET Category Detail
    ├── 📁 Cart
    │   ├── GET Cart Items
    │   ├── POST Add to Cart
    │   ├── PUT Update Cart Item
    │   └── DELETE Remove from Cart
    └── 📁 Orders
        ├── POST Checkout
        ├── GET List Orders
        ├── GET Order Detail
        ├── PUT Cancel Order
        ├── PUT Confirm Delivery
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

### 4. Marketplace Flow

1. **List Stores** - Lihat daftar toko
2. **Store Detail** - Lihat detail toko
3. **List Products** - Lihat daftar produk
4. **Product Detail** - Lihat detail produk
5. **Add to Cart** - Tambahkan produk ke keranjang
6. **Checkout** - Buat pesanan dari keranjang
7. **List Orders** - Lihat daftar pesanan
8. **Order Detail** - Lihat detail pesanan

---

## 🛒 Marketplace API Examples

### List Stores Request

```http
GET {{base_url}}/stores?type=grocery,pharmacy&per_page=10
Authorization: Bearer {{token}}
Content-Type: application/json
```

### List Products Request

```http
GET {{base_url}}/products?store_id=1&category_id=1&in_stock=true&per_page=15
Authorization: Bearer {{token}}
Content-Type: application/json
```

### Get Cart Items Request

```http
GET {{base_url}}/cart
Authorization: Bearer {{token}}
Content-Type: application/json
```

**Filter by Product Type (Optional):**

```http
# Get only grocery cart items
GET {{base_url}}/cart?type=grocery
Authorization: Bearer {{token}}
Content-Type: application/json
```

```http
# Get only pharmacy cart items
GET {{base_url}}/cart?type=pharmacy
Authorization: Bearer {{token}}
Content-Type: application/json
```

### Add to Cart Request

```http
POST {{base_url}}/cart
Authorization: Bearer {{token}}
Content-Type: application/json

{
    "product_id": 1,
    "quantity": 2
}
```

### Checkout Request (Semua Cart)

```http
POST {{base_url}}/orders/checkout
Authorization: Bearer {{token}}
Content-Type: application/json

{
    "delivery_type": "delivery",
    "delivery_address_id": 1,
    "payment_method_id": 1,
    "order_notes": "Tolong diantar pagi hari",
    "delivery_fee": 0
}
```

### Checkout Request (Hanya Cart Sembako)

```http
POST {{base_url}}/orders/checkout
Authorization: Bearer {{token}}
Content-Type: application/json

{
    "type": "grocery",
    "delivery_type": "delivery",
    "delivery_address_id": 1,
    "payment_method_id": 1,
    "order_notes": "Tolong diantar pagi hari",
    "delivery_fee": 0
}
```

### Checkout Request (Hanya Cart Apotek)

```http
POST {{base_url}}/orders/checkout
Authorization: Bearer {{token}}
Content-Type: application/json

{
    "type": "pharmacy",
    "delivery_type": "delivery",
    "delivery_address_id": 1,
    "payment_method_id": 1,
    "order_notes": "Tolong diantar pagi hari",
    "delivery_fee": 0
}
```

### Checkout dengan Prescription File (Form Data)

```http
POST {{base_url}}/orders/checkout
Authorization: Bearer {{token}}
Content-Type: multipart/form-data

Form Data:
- delivery_type: delivery
- delivery_address_id: 1
- payment_method_id: 1
- prescription_file: [file]
- order_notes: Tolong diantar pagi hari
```

### Checkout dengan Transfer Proof (Form Data)

```http
POST {{base_url}}/orders/checkout
Authorization: Bearer {{token}}
Content-Type: multipart/form-data

Form Data:
- delivery_type: delivery
- delivery_address_id: 1
- payment_method_id: 1
- transfer_proof: [file]
- order_notes: Tolong diantar pagi hari
```

### Checkout dengan Prescription File dan Transfer Proof (Form Data)

```http
POST {{base_url}}/orders/checkout
Authorization: Bearer {{token}}
Content-Type: multipart/form-data

Form Data:
- delivery_type: delivery
- delivery_address_id: 1
- payment_method_id: 1
- prescription_file: [file]
- transfer_proof: [file]
- order_notes: Tolong diantar pagi hari
```

### List Orders Request

```http
GET {{base_url}}/orders?status=pending,confirmed&delivery_type=delivery&per_page=10
Authorization: Bearer {{token}}
Content-Type: application/json
```

### Get Order Detail Request

```http
GET {{base_url}}/orders/1
Authorization: Bearer {{token}}
Content-Type: application/json
```

### Cancel Order Request

```http
PUT {{base_url}}/orders/1/cancel
Authorization: Bearer {{token}}
Content-Type: application/json

{
    "cancellation_reason": "Tidak jadi membeli"
}
```

### Upload Transfer Proof Request

```http
POST {{base_url}}/orders/1/upload-transfer-proof
Authorization: Bearer {{token}}
Content-Type: multipart/form-data

Form Data:
- transfer_proof: [file]
```

### Confirm Delivery Request

```http
PUT {{base_url}}/orders/1/confirm-delivery
Authorization: Bearer {{token}}
Content-Type: application/json
```

---

## 🧪 Marketplace Test Scripts

### Pre-request Script (untuk semua Marketplace endpoints)

```javascript
// Set authorization header
pm.request.headers.add({
    key: "Authorization",
    value: "Bearer " + pm.environment.get("token"),
});

// Set content type (jika bukan multipart/form-data)
if (
    !pm.request.headers.get("Content-Type") ||
    pm.request.headers.get("Content-Type") !== "multipart/form-data"
) {
    pm.request.headers.add({
        key: "Content-Type",
        value: "application/json",
    });
}
```

### Test Script (untuk semua Marketplace endpoints)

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

### Checkout - Test Script (untuk auto-save order_id)

```javascript
pm.test("Status code is 201 Created", function () {
    pm.response.to.have.status(201);
});

// Auto-save order_id dan order_number ke environment
if (pm.response.code === 201) {
    const response = pm.response.json();

    if (response.data.id) {
        pm.environment.set("order_id", response.data.id);
        console.log("Order ID saved:", response.data.id);
    }

    if (response.data.order_number) {
        pm.environment.set("order_number", response.data.order_number);
        console.log("Order Number saved:", response.data.order_number);
    }
}
```

### List Orders - Test Script (untuk validasi pagination)

```javascript
pm.test("Status code is 200 OK", function () {
    pm.response.to.have.status(200);
});

pm.test("Response has pagination", function () {
    const response = pm.response.json();
    pm.expect(response.data).to.have.property("pagination");
    pm.expect(response.data.pagination).to.have.property("current_page");
    pm.expect(response.data.pagination).to.have.property("total");
});

pm.test("Response has orders array", function () {
    const response = pm.response.json();
    pm.expect(response.data).to.have.property("orders");
    pm.expect(response.data.orders).to.be.an("array");
});
```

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

## 📝 Environment Variables untuk Marketplace

Tambahkan variable berikut ke environment untuk testing Marketplace APIs:

```json
{
    "base_url": "http://127.0.0.1:8000/api",
    "token": "",
    "user_id": "",
    "user_name": "",
    "user_email": "",
    "cooperative_id": "",
    "order_id": "",
    "order_number": "",
    "store_id": "",
    "product_id": "",
    "cart_item_id": ""
}
```

---

## 🎯 Complete Testing Workflow

### Marketplace Complete Flow

1. **Authentication**

    - Login untuk mendapatkan token

2. **Browse Marketplace**

    - List stores (grocery/pharmacy)
    - List products dengan filter
    - Get product detail

3. **Shopping Cart**

    - Add products to cart
    - Update cart item quantity
    - View cart items (grouped by store)

4. **Checkout**

    - Create order from cart
    - Upload prescription file (jika diperlukan)
    - Order akan otomatis dibuat dengan status `pending`

5. **Order Management**

    - View order list dengan filter
    - Get order detail

6. **Order Actions**
    - Cancel order (hanya untuk pending/confirmed)
    - Confirm delivery (saat status on_delivery)

### Testing Tips

1. **Gunakan Environment Variables**

    - Simpan `order_id` setelah checkout untuk testing order management

2. **File Upload Testing**

    - Untuk prescription file: gunakan file jpg/png/pdf (max 5MB)
    - Untuk transfer proof: gunakan file jpg/png/pdf (max 5MB)
    - Pastikan Content-Type adalah `multipart/form-data`

3. **Filter Testing**

    - Test dengan multiple status: `status=pending,confirmed,processed`
    - Test dengan date range: `start_date=2025-01-01&end_date=2025-01-31`
    - Test dengan search: `search=ORD-20250127`

4. **Error Scenarios**
    - Test cancel order yang sudah diproses (should fail)
    - Test confirm delivery untuk order yang bukan `on_delivery` (should fail)

---

## 🚀 Ready to Test!

Setup Postman sudah lengkap! Anda bisa langsung mulai testing API dengan collection dan environment yang sudah dikonfigurasi, termasuk Marketplace APIs dan Order Management APIs. 🎉
