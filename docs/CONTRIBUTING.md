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

-   PHP 8.2+ (lingkungan tim: 8.3 — lihat `AGENTS.md`)
-   Laravel 12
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
├── README.md                 # Hub dokumentasi proyek
├── CHANGELOG.md              # Version history
├── CONTRIBUTING.md           # This file
├── guides/
│   ├── workflow.md           # Panduan fitur baru → merge
│   └── code-structure.md     # Domain folder structure
├── integrations/
│   └── simkopdes/
│       ├── README.md         # Spesifikasi & status
│       ├── uji-lokal.md
│       └── uat-persiapan.md
├── uat/
│   └── multi-satuan-pos.md
├── security/
│   ├── headers.md
│   └── file-upload.md
└── api/
    ├── README.md            # API documentation index
    ├── auth/
    │   └── README.md
    ├── savings/
    │   └── README.md
    ├── program-tabungan/
    │   └── README.md
    ├── marketplace/
    │   └── README.md
    ├── loan/
    │   └── README.md
    ├── member/
    │   └── README.md
    ├── report/
    │   └── README.md
    ├── courier/
    │   └── README.md
    ├── article/
    │   └── README.md
    ├── geocoding/
    │   └── README.md
    ├── payment/
    │   ├── README.md
    │   └── gateway.md
    └── _conventions/        # Envelope, error code, pagination, versioning, idempotency
```

### Code Structure

Organisasi domain (Controllers, Resources, Requests, Services, Repositories, Middleware): lihat panduan lengkap **[guides/code-structure.md](./guides/code-structure.md)** (diperbarui Juli 2026).

Ringkas: file API digroup per domain (`Auth`, `Saving`, `ProgramTabungan`, `Order`, `Store`, `Loan`, `Member`, `Report`, `Courier`, `Article`, `Simkopdes`, …). Route kanonik: `routes/api_v1.php` (`/api/v1`).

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

        $response = $this->postJson('/api/v1/auth/login', [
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

### 3. Manual / API client (opsional)

Pengujian formal wajib lewat **Pest** (feature/contract). Uji manual dengan Bruno/Postman/HTTP client boleh sebagai tambahan (mis. UAT SIMKOPDES), tetapi bukan pengganti test otomatis.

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
-   [ ] Manual testing completed (jika relevan)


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
