# Code Structure & Organization

Struktur kode KDMP (Koperasi Digital Management Platform): organisasi domain, pola API, dan lokasi file penting.

**Last Updated:** 22 Juli 2026  
**Stack:** PHP 8.2+ / Laravel 12 (lihat `composer.json` / `AGENTS.md`)

---

## Overview

Project memakai **domain-based folder structure**. File API digroup per domain bisnis di Controllers, Resources, dan Form Requests.

Domain API saat ini: **Auth**, **Saving**, **ProgramTabungan**, **Order**, **Store**, **Loan**, **Member**, **Report**, **Courier**, **Article**, plus endpoint khusus **Geocoding**, **Payment Gateway**, dan inbound **Simkopdes**.

Kontrak response: `ApiResponder` / envelope `success` + `message` + `data` (+ `code` pada error). Detail: [docs/api/_conventions/](../api/_conventions/overview.md).

---

## Folder Structure

### API Controllers

**Location:** `app/Http/Controllers/Api/`

```
app/Http/Controllers/Api/
├── Auth/
│   └── AuthController.php
├── Saving/
│   ├── SavingController.php
│   ├── SavingTypeController.php
│   └── SavingWithdrawalController.php
├── ProgramTabungan/
│   ├── ProgramTypeController.php
│   ├── ProgramPackageController.php
│   ├── ProgramAccountController.php
│   ├── ProgramObligationController.php
│   └── ProgramTransactionController.php
├── Order/
│   ├── CartController.php
│   └── OrderController.php
├── Store/
│   ├── StoreController.php
│   ├── ProductController.php
│   └── ProductCategoryController.php
├── Loan/
│   ├── LoanController.php
│   ├── LoanPaymentController.php
│   ├── LoanScheduleController.php
│   └── LoanTypeController.php
├── Member/
│   ├── MemberAddressController.php
│   ├── MemberBankAccountController.php
│   ├── MemberResignationController.php
│   ├── NotificationController.php
│   ├── PaymentMethodController.php
│   └── ShuController.php
├── Report/
│   └── ReportController.php
├── Courier/
│   └── CourierController.php
├── Article/
│   └── ArticleController.php
├── Simkopdes/
│   ├── SimkopdesPartnerAuthController.php
│   └── SimkopdesCooperativeMemberController.php
├── GeocodingController.php
├── PaymentGatewayCallbackController.php
└── PaymentGatewaySessionController.php
```

**Namespace:** `App\Http\Controllers\Api\{Domain}`

**Routes:** kanonik di `routes/api_v1.php` (prefix `/api/v1`). Legacy: `routes/api.php` (deprecated).

---

### API Resources

**Location:** `app/Http/Resources/`

Satu domain boleh punya beberapa Resource per konteks (`List`, `Detail`, `Payment`, dll.) — jangan satu Resource dengan banyak percabangan.

```
app/Http/Resources/
├── Auth/           # User, Member, CooperativeList, …
├── Saving/         # Account, Transaction, Obligation, Withdrawal, Type, …
├── ProgramTabungan/
├── Order/          # Cart, Order list/show/mutation, ShippingQuote, …
├── Store/          # Store, Product list/detail, Category, …
├── Loan/           # List/Detail, Schedule, Payment, Type, Summary, …
├── Member/         # Address, Bank, Resignation, Notification, SHU, PaymentMethod, …
├── Report/
├── Courier/
└── Article/        # ArticleList, ArticleDetail
```

**Anti-N+1:** Resource hanya akses relasi lewat `whenLoaded()` / `when()` dengan Closure. Eager load di repository/service, bukan di Resource.

---

### Form Requests

**Location:** `app/Http/Requests/`

```
app/Http/Requests/
├── Auth/
├── Saving/
├── ProgramTabungan/
├── Order/
├── Store/
├── Loan/
├── Member/
├── Report/
├── Courier/
├── Article/
├── Geocoding/
└── Simkopdes/
```

Validasi di Form Request; jangan inline di controller.

---

## Design Patterns

### 1. Repository

**Location:** `app/Repositories/` (+ `Contracts/`)

Contoh kontrak: `SavingRepositoryInterface`, `OrderRepositoryInterface`, `LoanRepositoryInterface`, `ProgramRepositoryInterface`, `MarketplaceRepositoryInterface`, `CourierRepositoryInterface`, `ReportRepositoryInterface`, `ArticleRepositoryInterface`, member/SHU/notification, dll.

Implementasi Eloquent di root `app/Repositories/` (bukan subfolder `Eloquent/` untuk kebanyakan repo saat ini).

```php
use App\Repositories\Contracts\LoanRepositoryInterface;

class LoanController extends Controller
{
    public function __construct(
        protected LoanRepositoryInterface $loanRepository
    ) {}
}
```

### 2. Service layer

**Location:** `app/Services/`

Logika bisnis dan operasi multi-langkah ada di service. Contoh di root:

- Savings: `SavingDepositService`, `SavingWithdrawalService`, `SavingObligationPaymentService`, …
- Order: `CartService`, `OrderCheckoutService`, `OrderLifecycleService`, `DeliveryFeeCalculator`, …
- Loan / Member / Courier / Report / Article / journal / SHU, dll.

Subfolder khusus:

```
app/Services/
├── Auth/
├── Idempotency/
├── PaymentGateway/
├── Settlement/
└── Simkopdes/
```

### 3. Observer

**Location:** `app/Observers/`

Termasuk (tidak terbatas): Loan, Order, SavingTransaction/Withdrawal, ProgramTransaction, Product, POS, Courier/DeliveryTracking, Cooperative, Journal, Inventory, PaymentMethod, dll.

### 4. Middleware

**Location:** `app/Http/Middleware/`

| Class | Alias / pemakaian |
| --- | --- |
| `SecurityHeaders` | Global (`bootstrap/app.php`) |
| `EnsureMemberExists` | `member.exists` |
| `ProcessIdempotencyKey` | `idempotency` |
| `LegacyApiDeprecationHeaders` | `legacy.api` |
| `AuthenticateSimkopdesInbound` | `simkopdes.inbound` |

```php
Route::middleware(['auth:sanctum', 'member.exists'])->group(function () {
    // ...
});
```

---

## Import Patterns

### Controller

```php
namespace App\Http\Controllers\Api\Loan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Loan\StoreLoanRequest;
use App\Http\Resources\Loan\LoanDetailResource;
use App\Repositories\Contracts\LoanRepositoryInterface;
```

### Resource (relasi aman)

```php
'order_details' => OrderDetailResource::collection(
    $this->whenLoaded('orderDetails')
),
```

### Routes

```php
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Loan\LoanController;
use App\Http\Controllers\Api\Order\CartController;
// tambahkan import per domain di routes/api_v1.php
```

---

## Domain Definitions (ringkas)

| Domain | Purpose | Controllers utama |
| --- | --- | --- |
| Auth | Login, OTP, profil, lokasi/koperasi | `AuthController` |
| Saving | Simpanan, tagihan, setoran, penarikan | `Saving*`, `SavingWithdrawal*` |
| ProgramTabungan | Program tabungan berjangka | `Program*` |
| Order | Keranjang & pesanan marketplace | `CartController`, `OrderController` |
| Store | Toko & produk | `Store*`, `Product*` |
| Loan | Pengajuan, jadwal, cicilan | `Loan*` |
| Member | Alamat, bank, resign, SHU, notif, metode bayar | `Member*`, `Shu*`, … |
| Report | Ringkasan & feed transaksi | `ReportController` |
| Courier | Kurir, wallet, delivery | `CourierController` |
| Article | Artikel publik | `ArticleController` |
| Simkopdes | Inbound TPM partner/member | `Simkopdes*` |
| (root) | Geocoding, payment gateway session/callback | `Geocoding*`, `PaymentGateway*` |

Detail kontrak HTTP: [docs/api/](../api/README.md). Integrasi SIMKOPDES: [integrations/simkopdes/](../integrations/simkopdes/README.md).

---

## Best Practices

### Naming

- Controllers: singular + `Controller` → `LoanController`
- Resources: konteks jelas → `LoanListResource`, `OrderShowResource`
- Requests: aksi + noun + `Request` → `StoreLoanRequest`, `CheckoutRequest`

### Organization

- Group by domain; namespace konsisten
- Controller tipis → Form Request + Service/Repository + Resource
- Operasi tulis multi-langkah: `DB::transaction()`; race: `lockForUpdate()`
- Route baru di `routes/api_v1.php`; dokumentasi di `docs/api/{modul}/`
- Feature/contract test Pest untuk perubahan API; jalankan Pint pada PHP yang diubah

### Menambah fitur

1. Tentukan domain
2. Form Request di `app/Http/Requests/{Domain}/`
3. Resource di `app/Http/Resources/{Domain}/` (per konteks jika perlu)
4. Service/Repository bila ada logika atau query reusable
5. Controller di `app/Http/Controllers/Api/{Domain}/`
6. Daftarkan route di `routes/api_v1.php`
7. Update `docs/api/...` + test

```bash
# contoh
app/Http/Requests/Loan/ApproveLoanRequest.php
app/Http/Controllers/Api/Loan/LoanController.php
routes/api_v1.php
docs/api/loan/README.md
tests/Feature/...
```

---

## Migration (flat → domain)

Struktur flat lama sudah diganti domain. Namespace kanonik:

```php
use App\Http\Controllers\Api\Loan\LoanController;
use App\Http\Resources\Loan\LoanListResource;
```

Setelah pindah file: update import/route, lalu `php artisan optimize:clear`.

---

## Support

- Hub docs: [docs/README.md](../README.md)
- Contributing: [docs/CONTRIBUTING.md](../CONTRIBUTING.md)
- Workflow: [docs/guides/workflow.md](./workflow.md)

**Last Updated:** 22 Juli 2026
