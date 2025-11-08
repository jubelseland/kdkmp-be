# 📁 Code Structure & Organization

Dokumentasi lengkap tentang struktur kode dan organisasi file dalam project KDMP (Koperasi Digital Management Platform).

**Last Updated:** November 2025
**Version:** 2.0.0

---

## 🎯 Overview

Project ini menggunakan **domain-based folder structure** untuk meningkatkan maintainability, scalability, dan team collaboration. Semua file diorganisir berdasarkan business domain (Auth, Loan, Order, Saving, Store, Member).

---

## 📂 Folder Structure

### API Controllers

**Location:** `app/Http/Controllers/Api/`

Controllers diorganisir berdasarkan domain bisnis:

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

**Namespace Pattern:**
```php
namespace App\Http\Controllers\Api\{Domain};

// Examples:
namespace App\Http\Controllers\Api\Auth;
namespace App\Http\Controllers\Api\Loan;
namespace App\Http\Controllers\Api\Order;
```

---

### API Resources

**Location:** `app/Http/Resources/`

Resources diorganisir berdasarkan domain yang sama dengan Controllers:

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

**Namespace Pattern:**
```php
namespace App\Http\Resources\{Domain};

// Examples:
namespace App\Http\Resources\Auth;
namespace App\Http\Resources\Loan;
namespace App\Http\Resources\Order;
```

---

### Form Requests

**Location:** `app/Http/Requests/`

Form Requests juga diorganisir berdasarkan domain:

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

**Namespace Pattern:**
```php
namespace App\Http\Requests\{Domain};

// Examples:
namespace App\Http\Requests\Auth;
namespace App\Http\Requests\Loan;
namespace App\Http\Requests\Order;
```

---

## 🎨 Design Patterns

### 1. Repository Pattern

**Location:** `app/Repositories/`

```
app/Repositories/
├── Contracts/
│   ├── LoanRepositoryInterface.php
│   ├── OrderRepositoryInterface.php


### 2. Service Layer Pattern

**Location:** `app/Services/`

```
app/Services/
├── CacheService.php
├── CashLedgerService.php
└── NotificationService.php
```

**Usage:**
```php
use App\Services\NotificationService;

class LoanObserver
{
    public function __construct(
        protected NotificationService $notificationService
    ) {}
}
```

### 3. Observer Pattern

**Location:** `app/Observers/`

```
app/Observers/
├── LoanObserver.php
├── LoanPaymentObserver.php
├── OrderObserver.php
├── SavingTransactionObserver.php
└── SavingWithdrawalObserver.php
```

### 4. Middleware Pattern

**Location:** `app/Http/Middleware/`

```
app/Http/Middleware/
└── EnsureMemberExists.php
```

**Usage in Routes:**
```php
Route::middleware(['auth:sanctum', 'member.exists'])->group(function () {
    // Routes that require authenticated member
});
```

---

## 🔄 Import Patterns

### Controller Imports

```php
<?php

namespace App\Http\Controllers\Api\Loan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Loan\StoreLoanRequest;
use App\Http\Resources\Loan\LoanResource;
use App\Repositories\Contracts\LoanRepositoryInterface;
use Illuminate\Http\JsonResponse;

class LoanController extends Controller
{
    // Controller code
}
```

### Resource Imports

```php
<?php

namespace App\Http\Resources\Order;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'order_details' => OrderDetailResource::collection(
                $this->whenLoaded('orderDetails')
            ),
        ];
    }
}
```

### Routes Imports

```php
<?php

use Illuminate\Support\Facades\Route;

// Auth Controllers
use App\Http\Controllers\Api\Auth\AuthController;

// Loan Controllers
use App\Http\Controllers\Api\Loan\LoanController;
use App\Http\Controllers\Api\Loan\LoanTypeController;

// Order Controllers
use App\Http\Controllers\Api\Order\CartController;
use App\Http\Controllers\Api\Order\OrderController;
```

---

## 📋 Domain Definitions

### 1. Auth Domain
**Purpose:** Authentication & User Management
**Controllers:** AuthController
**Resources:** UserResource, MemberResource
**Requests:** LoginRequest, RegisterRequest, CompleteMemberDataRequest

### 2. Loan Domain
**Purpose:** Pinjaman (Loans)
**Controllers:** LoanController, LoanPaymentController, LoanScheduleController, LoanTypeController
**Resources:** LoanResource, LoanPaymentResource, LoanScheduleResource, LoanTypeResource
**Requests:** StoreLoanRequest, UpdateLoanRequest, PayLoanRequest

### 3. Order Domain
**Purpose:** Belanja/Transaksi (Shopping/Transactions)
**Controllers:** CartController, OrderController
**Resources:** OrderResource, OrderDetailResource
**Requests:** CheckoutRequest, CancelOrderRequest

### 4. Saving Domain
**Purpose:** Simpanan (Savings)
**Controllers:** SavingController, SavingWithdrawalController
**Resources:** SavingAccountResource, SavingTransactionResource
**Requests:** DepositRequest, WithdrawalRequest, PayObligationRequest

### 5. Store Domain
**Purpose:** Toko & Produk (Store & Products)
**Controllers:** StoreController, ProductController, ProductCategoryController
**Resources:** StoreResource, ProductResource, ProductCategoryResource
**Requests:** (None yet)

### 6. Member Domain
**Purpose:** Data Anggota (Member Data)
**Controllers:** MemberBankAccountController, NotificationController, PaymentMethodController
**Resources:** NotificationResource
**Requests:** (None yet)

---

## ✅ Best Practices

### 1. Naming Conventions

**Controllers:**
- Singular noun + "Controller"
- Example: `LoanController`, `OrderController`

**Resources:**
- Singular noun + "Resource"
- Example: `LoanResource`, `OrderResource`

**Requests:**
- Action + noun + "Request"
- Example: `StoreLoanRequest`, `CheckoutRequest`

### 2. File Organization

- ✅ **DO:** Group related files by domain
- ✅ **DO:** Use consistent namespace patterns
- ✅ **DO:** Keep domain folders focused on single responsibility
- ❌ **DON'T:** Mix different domains in same folder
- ❌ **DON'T:** Create deep nested folder structures

### 3. Adding New Features

When adding new features, follow this pattern:

1. **Identify the domain** - Which business domain does this belong to?
2. **Create Request (if needed)** - Add to `app/Http/Requests/{Domain}/`
3. **Create Resource (if needed)** - Add to `app/Http/Resources/{Domain}/`
4. **Create/Update Controller** - Add to `app/Http/Controllers/Api/{Domain}/`
5. **Update Routes** - Add route with proper domain import

**Example: Adding Loan Approval Feature**

```bash
# 1. Create Request
app/Http/Requests/Loan/ApproveLoanRequest.php

# 2. Update Controller
app/Http/Controllers/Api/Loan/LoanController.php

# 3. Update Routes
routes/api.php
```

---

## 🔍 Migration Guide

### From Flat Structure to Domain Structure

**Before (Flat):**
```php
use App\Http\Controllers\Api\LoanController;
use App\Http\Resources\LoanResource;
```

**After (Domain-Based):**
```php
use App\Http\Controllers\Api\Loan\LoanController;
use App\Http\Resources\Loan\LoanResource;
```

### Steps to Migrate New Code

1. **Update namespace** in the file
2. **Update imports** in files that use the class
3. **Update routes** if it's a controller
4. **Clear cache**: `php artisan optimize:clear`

---

## 📊 Benefits

### 1. Better Organization
- Easy to find related files
- Clear separation of concerns
- Reduced cognitive load

### 2. Scalability
- Easy to add new features
- Won't get cluttered as project grows
- Clear structure for new team members

### 3. Maintainability
- Changes in one domain don't affect others
- Easier to refactor domain-specific logic
- Better code navigation in IDE

### 4. Team Collaboration
- Multiple developers can work on different domains
- Clear ownership of code by domain
- Easier code reviews

---

## 📞 Support

Untuk pertanyaan tentang struktur kode:

- **Documentation:** [docs/CONTRIBUTING.md](./CONTRIBUTING.md)
- **Issues:** GitHub Issues
- **Contact:** Tim Development

---

**Last Updated:** November 2025
**Version:** 2.0.0

│   └── SavingRepositoryInterface.php
└── Eloquent/
    ├── LoanRepository.php
    ├── OrderRepository.php
    └── SavingRepository.php
```

**Usage in Controllers:**
```php
use App\Repositories\Contracts\LoanRepositoryInterface;

class LoanController extends Controller
{
    public function __construct(
        protected LoanRepositoryInterface $loanRepository
    ) {}
}
```

