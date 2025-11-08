<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Auth Controllers
use App\Http\Controllers\Api\Auth\AuthController;

// Saving Controllers
use App\Http\Controllers\Api\Saving\SavingController;
use App\Http\Controllers\Api\Saving\SavingWithdrawalController;

// Loan Controllers
use App\Http\Controllers\Api\Loan\LoanController;
use App\Http\Controllers\Api\Loan\LoanTypeController;
use App\Http\Controllers\Api\Loan\LoanScheduleController;
use App\Http\Controllers\Api\Loan\LoanPaymentController;

// Order Controllers
use App\Http\Controllers\Api\Order\CartController;
use App\Http\Controllers\Api\Order\OrderController;

// Store Controllers
use App\Http\Controllers\Api\Store\StoreController;
use App\Http\Controllers\Api\Store\ProductController;
use App\Http\Controllers\Api\Store\ProductCategoryController;

// Member Controllers
use App\Http\Controllers\Api\Member\NotificationController;
use App\Http\Controllers\Api\Member\PaymentMethodController;
use App\Http\Controllers\Api\Member\MemberBankAccountController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
  return $request->user();
});

/*
|--------------------------------------------------------------------------
| Authentication Routes
|--------------------------------------------------------------------------
*/
Route::prefix('auth')->group(function () {
  // Public routes (no authentication required) - with auth rate limiter
  Route::middleware('throttle:auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/register', [AuthController::class, 'register']);
  });

  // Location data endpoints for registration form
  Route::get('/provinces', [AuthController::class, 'getProvinces']);
  Route::get('/regencies', [AuthController::class, 'getRegencies']);
  Route::get('/districts', [AuthController::class, 'getDistricts']);
  Route::get('/villages', [AuthController::class, 'getVillages']);
  Route::get('/cooperatives', [AuthController::class, 'getCooperatives']);
  Route::get('/cooperative-location', [AuthController::class, 'getCooperativeLocation']);

  // Protected routes (authentication required)
  Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/profile', [AuthController::class, 'profile']);

    Route::post('/verify-member', [AuthController::class, 'verifyMember']);
    Route::get('/member-verification-status', [AuthController::class, 'getMemberVerificationStatus']);
  });
});

/*
|--------------------------------------------------------------------------
| Savings Routes
|--------------------------------------------------------------------------
*/
Route::prefix('savings')->middleware(['auth:sanctum', 'member.exists', 'throttle:api'])->group(function () {
  // Information endpoints
  Route::get('/accounts', [SavingController::class, 'getSavingAccounts']);
  Route::get('/accounts/{account_id}', [SavingController::class, 'getSavingAccountDetail']);
  Route::get('/total-balance', [SavingController::class, 'getTotalBalance']);

  // Transaction endpoints - with transaction rate limiter
  Route::middleware('throttle:transactions')->group(function () {
    Route::post('/deposit', [SavingController::class, 'deposit']);
    Route::post('/obligations/pay', [SavingController::class, 'paySavingObligation']);
  });

  Route::get('/transactions', [SavingController::class, 'getTransactions']);
  Route::get('/transactions/{transaction_id}', [SavingController::class, 'getTransactionDetail']);

  // Obligation endpoints
  Route::get('/obligations', [SavingController::class, 'getSavingObligations']);
  Route::get('/obligations/{obligation_id}', [SavingController::class, 'getSavingObligationDetail']);

  // Withdrawal endpoints - with transaction rate limiter for POST
  Route::middleware('throttle:transactions')->group(function () {
    Route::post('/withdrawals', [SavingWithdrawalController::class, 'store']);
  });

  Route::get('/withdrawals', [SavingWithdrawalController::class, 'index']);
  Route::get('/withdrawals/{id}', [SavingWithdrawalController::class, 'show']);
  Route::put('/withdrawals/{id}/cancel', [SavingWithdrawalController::class, 'cancel']);
});

// Payment method endpoints (All users)
Route::prefix('payment-methods')->middleware(['auth:sanctum', 'throttle:api'])->group(function () {
  Route::get('/', [PaymentMethodController::class, 'index']);
  Route::get('/{id}', [PaymentMethodController::class, 'show']);
});

// Member bank account endpoints (Requires member data)
Route::prefix('member-bank-accounts')->middleware(['auth:sanctum', 'member.exists', 'throttle:api'])->group(function () {
  Route::get('/', [MemberBankAccountController::class, 'index']);
  Route::get('/{id}', [MemberBankAccountController::class, 'show']);
  Route::post('/', [MemberBankAccountController::class, 'store']);
  Route::put('/{id}', [MemberBankAccountController::class, 'update']);
  Route::delete('/{id}', [MemberBankAccountController::class, 'destroy']);
});

// Loan type endpoints (Requires member data)
Route::prefix('loan-types')->middleware(['auth:sanctum', 'member.exists', 'throttle:api'])->group(function () {
  Route::get('/', [LoanTypeController::class, 'index']);
  Route::get('/{id}', [LoanTypeController::class, 'show']);
});

// Loan application endpoints (Requires member data)
Route::prefix('loans')->middleware(['auth:sanctum', 'member.exists', 'throttle:api'])->group(function () {
  Route::get('/', [LoanController::class, 'index']);
  Route::get('/{id}', [LoanController::class, 'show']);

  // Loan creation/update with transaction rate limiter
  Route::middleware('throttle:transactions')->group(function () {
    Route::post('/', [LoanController::class, 'store']);
    Route::put('/{id}', [LoanController::class, 'update']);
  });

  Route::put('/{id}/cancel', [LoanController::class, 'cancel']);

  // Loan schedules endpoints
  Route::get('/{loan_id}/schedules', [LoanScheduleController::class, 'index']);
  Route::get('/{loan_id}/schedules/{schedule_id}', [LoanScheduleController::class, 'show']);

  // Loan payments endpoints - with transaction rate limiter for POST
  Route::get('/{loan_id}/payments', [LoanPaymentController::class, 'index']);
  Route::get('/{loan_id}/payments/{payment_id}', [LoanPaymentController::class, 'show']);

  Route::middleware('throttle:transactions')->group(function () {
    Route::post('/{loan_id}/payments', [LoanPaymentController::class, 'store']);
  });
});

// Store endpoints (Requires member data)
Route::prefix('stores')->middleware(['auth:sanctum', 'member.exists', 'throttle:api'])->group(function () {
  Route::get('/', [StoreController::class, 'index']);
  Route::get('/{id}', [StoreController::class, 'show']);
  Route::get('/{id}/products', [StoreController::class, 'products']);
});

// Product endpoints (Requires member data)
Route::prefix('products')->middleware(['auth:sanctum', 'member.exists', 'throttle:api'])->group(function () {
  Route::get('/', [ProductController::class, 'index']);
  Route::get('/{id}', [ProductController::class, 'show']);
});

// Product Category endpoints (Requires member data)
Route::prefix('categories')->middleware(['auth:sanctum', 'member.exists', 'throttle:api'])->group(function () {
  Route::get('/', [ProductCategoryController::class, 'index']);
  Route::get('/{id}', [ProductCategoryController::class, 'show']);
});

// Cart endpoints (Requires member data)
Route::prefix('cart')->middleware(['auth:sanctum', 'member.exists', 'throttle:api'])->group(function () {
  Route::get('/', [CartController::class, 'index']);
  Route::post('/', [CartController::class, 'store']);
  Route::put('/{id}', [CartController::class, 'update']);
  Route::delete('/{id}', [CartController::class, 'destroy']);
});

// Order endpoints (Requires member data)
Route::prefix('orders')->middleware(['auth:sanctum', 'member.exists', 'throttle:api'])->group(function () {
  // Checkout with special rate limiter
  Route::middleware('throttle:checkout')->group(function () {
    Route::post('/checkout', [OrderController::class, 'checkout']);
  });

  Route::get('/', [OrderController::class, 'index']);
  Route::get('/{id}', [OrderController::class, 'show']);
  Route::put('/{id}/cancel', [OrderController::class, 'cancel']);
  Route::put('/{id}/confirm-delivery', [OrderController::class, 'confirmDelivery']);
});

// Notification endpoints (All users)
Route::prefix('notifications')->middleware(['auth:sanctum', 'throttle:api'])->group(function () {
  Route::get('/', [NotificationController::class, 'index']);
  Route::get('/unread-count', [NotificationController::class, 'unreadCount']);
  Route::put('/{id}/read', [NotificationController::class, 'markAsRead']);
  Route::put('/mark-all-read', [NotificationController::class, 'markAllAsRead']);
});
