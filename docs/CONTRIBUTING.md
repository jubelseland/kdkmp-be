# 🤝 Contributing Guide

Terima kasih telah tertarik untuk berkontribusi pada dokumentasi API sistem koperasi!

## 📋 Table of Contents

-   [Code of Conduct](#code-of-conduct)
-   [Getting Started](#getting-started)
-   [Documentation Standards](#documentation-standards)
-   [API Development Guidelines](#api-development-guidelines)
-   [Testing Guidelines](#testing-guidelines)
-   [Pull Request Process](#pull-request-process)

---

## 📜 Code of Conduct

### Our Pledge

Kami berkomitmen untuk membuat kontribusi menjadi pengalaman yang menyenangkan dan inklusif untuk semua orang.

### Expected Behavior

-   ✅ Menggunakan bahasa yang sopan dan konstruktif
-   ✅ Menghormati pendapat dan perspektif yang berbeda
-   ✅ Menerima kritik yang membangun
-   ✅ Fokus pada apa yang terbaik untuk komunitas

### Unacceptable Behavior

-   ❌ Bahasa kasar atau komentar yang merendahkan
-   ❌ Trolling, komentar yang menghina atau menyerang
-   ❌ Publikasi informasi pribadi tanpa izin
-   ❌ Perilaku yang tidak pantas secara profesional

---

## 🚀 Getting Started

### Prerequisites

-   PHP 8.1+
-   Laravel 11
-   Composer
-   Git
-   Text Editor (VS Code, PhpStorm, dll)

### Setup Development Environment

1. **Clone Repository**

    ```bash
    git clone https://github.com/your-repo/koperasi-api.git
    cd koperasi-api
    ```

2. **Install Dependencies**

    ```bash
    composer install
    ```

3. **Environment Setup**

    ```bash
    cp .env.example .env
    php artisan key:generate
    ```

4. **Database Setup**

    ```bash
    php artisan migrate
    php artisan db:seed
    ```

5. **Start Development Server**
    ```bash
    php artisan serve
    ```

---

## 📚 Documentation Standards

### File Structure

```
docs/
├── README.md                 # Main documentation index
├── CHANGELOG.md             # Version history
├── CONTRIBUTING.md          # This file
└── api/
    ├── README.md            # API documentation index
    ├── auth/
    │   └── README.md        # Authentication API
    ├── savings/
    │   └── README.md        # Savings API
    ├── program-tabungan/
    │   └── README.md        # Program Tabungan API
    ├── marketplace/
    │   └── README.md        # Marketplace / Order / Cart API
    ├── loan/
    │   └── README.md        # Loan API
    ├── member/
    │   └── README.md        # Member API (alamat, bank, resign, SHU, notifikasi)
    ├── report/
    │   └── README.md        # Report API
    ├── courier/
    │   └── README.md        # Courier API
    ├── article/
    │   └── README.md        # Article API (publik)
    ├── geocoding/
    │   └── README.md        # Geocoding API
    ├── payment/
    │   ├── README.md        # Payment methods & session polling
    │   └── gateway.md       # VA BTN panduan FE
    ├── _conventions/        # Envelope, error code, pagination, versioning, idempotency
    ├── postman-setup.md     # Postman setup guide
    └── error-handling.md    # Error handling guide (lihat juga _conventions/)
```

### Code Structure (Updated November 2025)

**API Controllers** - Organized by domain:
```
app/Http/Controllers/Api/
├── Auth/                    # Authentication & User Management
│   └── AuthController.php
├── Loan/                    # Pinjaman (Loans)
│   ├── LoanController.php
│   ├── LoanPaymentController.php
│   ├── LoanScheduleController.php
│   └── LoanTypeController.php
├── Order/                   # Belanja/Transaksi (Shopping/Transactions)
│   ├── CartController.php
│   └── OrderController.php
├── Saving/                  # Simpanan (Savings)
│   ├── SavingController.php
│   └── SavingWithdrawalController.php
├── Store/                   # Toko & Produk (Store & Products)
│   ├── StoreController.php
│   ├── ProductController.php
│   └── ProductCategoryController.php
└── Member/                  # Data Anggota (Member Data)
    ├── MemberBankAccountController.php
    ├── NotificationController.php
    └── PaymentMethodController.php
```

**API Resources** - Organized by domain:
```
app/Http/Resources/
├── Auth/
│   ├── UserResource.php
│   └── MemberResource.php
├── Loan/
│   ├── LoanResource.php
│   ├── LoanPaymentResource.php
│   ├── LoanScheduleResource.php
│   └── LoanTypeResource.php
├── Order/
│   ├── OrderResource.php
│   └── OrderDetailResource.php
├── Saving/
│   ├── SavingAccountResource.php
│   └── SavingTransactionResource.php
├── Store/
│   ├── StoreResource.php
│   ├── ProductResource.php
│   └── ProductCategoryResource.php
└── Member/
    └── NotificationResource.php
```

**Form Requests** - Organized by domain:
```
app/Http/Requests/
├── Auth/
│   ├── CompleteMemberDataRequest.php
│   ├── LoginRequest.php
│   └── RegisterRequest.php
├── Loan/
│   ├── PayLoanRequest.php
│   ├── StoreLoanRequest.php
│   └── UpdateLoanRequest.php
├── Order/
│   ├── CancelOrderRequest.php
│   └── CheckoutRequest.php
└── Saving/
    ├── DepositRequest.php
    ├── PayObligationRequest.php
    └── WithdrawalRequest.php
```

### Writing Guidelines

#### 1. Language

-   **Bahasa Indonesia** untuk semua dokumentasi
-   **Bahasa Inggris** untuk kode dan technical terms
-   Konsisten dalam penggunaan terminologi

#### 2. Format

-   Gunakan **Markdown** format
-   Ikuti struktur yang sudah ada
-   Gunakan emoji untuk meningkatkan readability

#### 3. Content Structure

````markdown
# Title

Brief description

## Section

Content with examples

### Subsection

Detailed information

#### Code Example

```json
{
    "example": "data"
}
```
````

````

#### 4. Code Examples
- Selalu sertakan **request** dan **response** examples
- Gunakan **realistic data** (bukan dummy data)
- Sertakan **error cases** jika relevan

---

## 🔧 API Development Guidelines

### 1. Controller Structure

```php
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class ExampleController extends Controller
{
    /**
     * Brief description of the method
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function methodName(Request $request)
    {
        try {
            // Implementation
            return response()->json([
                'success' => true,
                'message' => 'Success message',
                'data' => $data
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error message: ' . $e->getMessage()
            ], 500);
        }
    }
}
````

### 2. Response Format

#### Success Response

```json
{
    "success": true,
    "message": "Pesan sukses",
    "data": {
        // Response data
    }
}
```

#### Error Response

```json
{
    "success": false,
    "message": "Pesan error",
    "errors": {
        // Validation errors (optional)
    }
}
```

### 3. Validation Rules

```php
$validator = Validator::make($request->all(), [
    'field_name' => ['required', 'string', 'max:255'],
    'email' => ['required', 'email', 'unique:users,email'],
    'amount' => ['required', 'numeric', 'min:0'],
]);

if ($validator->fails()) {
    return response()->json([
        'success' => false,
        'message' => 'Validasi gagal',
        'errors' => $validator->errors()
    ], 422);
}
```

### 4. Authentication

```php
// Check authentication
$user = Auth::user();
if (!$user) {
    return response()->json([
        'success' => false,
        'message' => 'User tidak terautentikasi'
    ], 401);
}

// Check member status
$member = Member::where('user_id', $user->id)->first();
if (!$member) {
    return response()->json([
        'success' => false,
        'message' => 'Data anggota tidak ditemukan'
    ], 404);
}
```

---

## 🧪 Testing Guidelines

### 1. Unit Tests

```php
<?php

namespace Tests\Unit;

use Tests\TestCase;
use App\Models\User;

class UserTest extends TestCase
{
    public function test_user_can_be_created()
    {
        $user = User::factory()->create();

        $this->assertDatabaseHas('users', [
            'id' => $user->id
        ]);
    }
}
```

### 2. Feature Tests

```php
<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;

class AuthTest extends TestCase
{
    public function test_user_can_login()
    {
        $user = User::factory()->create();

        $response = $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'password'
        ]);

        $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'message' => 'Login berhasil'
                ]);
    }
}
```

### 3. Postman Testing

-   Sertakan **Pre-request Scripts** untuk setup
-   Sertakan **Test Scripts** untuk validation
-   Test semua **success** dan **error** scenarios

---

## 🔄 Pull Request Process

### 1. Before Submitting

-   [ ] Code follows style guidelines
-   [ ] Self-review completed
-   [ ] Tests added/updated
-   [ ] Documentation updated
-   [ ] No breaking changes (or documented)

### 2. PR Template

```markdown
## Description

Brief description of changes

## Type of Change

-   [ ] Bug fix
-   [ ] New feature
-   [ ] Documentation update
-   [ ] Breaking change

## Testing

-   [ ] Unit tests pass
-   [ ] Feature tests pass
-   [ ] Postman tests pass
-   [ ] Manual testing completed

## Checklist

-   [ ] Code follows style guidelines
-   [ ] Self-review completed
-   [ ] Documentation updated
-   [ ] No console.log statements
-   [ ] No commented code
```

### 3. Review Process

1. **Automated Checks** - CI/CD pipeline
2. **Code Review** - Team review
3. **Testing** - Manual testing
4. **Documentation** - Review documentation updates
5. **Approval** - Merge to main branch

---

## 📝 Commit Message Guidelines

### Format

```
type(scope): description

[optional body]

[optional footer]
```

### Types

-   `feat`: New feature
-   `fix`: Bug fix
-   `docs`: Documentation changes
-   `style`: Code style changes
-   `refactor`: Code refactoring
-   `test`: Adding tests
-   `chore`: Maintenance tasks

### Examples

```
feat(auth): add member verification API
fix(savings): correct balance calculation
docs(api): update authentication documentation
test(savings): add unit tests for saving controller
```

---

## 🆘 Getting Help

### Resources

-   **Documentation**: [docs/README.md](./README.md)
-   **Issues**: GitHub Issues
-   **Discussions**: GitHub Discussions
-   **Email**: dev@koperasi.com

### Questions

-   Technical questions: Create GitHub Issue
-   General questions: Use GitHub Discussions
-   Urgent issues: Email team directly

---

## 🎉 Recognition

Kontributor akan diakui di:

-   README.md contributors section
-   Release notes
-   Team meetings
-   Company newsletter

---

**Terima kasih telah berkontribusi!** 🚀
