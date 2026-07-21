<?php

use App\Http\Controllers\Api\Article\ArticleController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Courier\CourierController;
use App\Http\Controllers\Api\GeocodingController;
use App\Http\Controllers\Api\Loan\LoanController;
use App\Http\Controllers\Api\Loan\LoanPaymentController;
use App\Http\Controllers\Api\Loan\LoanScheduleController;
use App\Http\Controllers\Api\Loan\LoanTypeController;
use App\Http\Controllers\Api\Member\MemberAddressController;
use App\Http\Controllers\Api\Member\MemberBankAccountController;
use App\Http\Controllers\Api\Member\MemberResignationController;
use App\Http\Controllers\Api\Member\NotificationController;
use App\Http\Controllers\Api\Member\PaymentMethodController;
use App\Http\Controllers\Api\Member\ShuController;
use App\Http\Controllers\Api\Order\CartController;
use App\Http\Controllers\Api\Order\OrderController;
use App\Http\Controllers\Api\PaymentGatewayCallbackController;
use App\Http\Controllers\Api\PaymentGatewaySessionController;
use App\Http\Controllers\Api\ProgramTabungan\ProgramAccountController;
use App\Http\Controllers\Api\ProgramTabungan\ProgramObligationController;
use App\Http\Controllers\Api\ProgramTabungan\ProgramPackageController;
use App\Http\Controllers\Api\ProgramTabungan\ProgramTransactionController;
use App\Http\Controllers\Api\ProgramTabungan\ProgramTypeController;
use App\Http\Controllers\Api\Report\ReportController;
use App\Http\Controllers\Api\Saving\SavingController;
use App\Http\Controllers\Api\Saving\SavingTypeController;
use App\Http\Controllers\Api\Saving\SavingWithdrawalController;
use App\Http\Controllers\Api\Simkopdes\SimkopdesCooperativeMemberController;
use App\Http\Controllers\Api\Simkopdes\SimkopdesPartnerAuthController;
use App\Http\Controllers\Api\Store\ProductCategoryController;
use App\Http\Controllers\Api\Store\ProductController;
use App\Http\Controllers\Api\Store\StoreController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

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

Route::middleware('auth:sanctum')->get('/user', fn (Request $request) => $request->user());

/*
|--------------------------------------------------------------------------
| Payment Gateway Callbacks (BTN SNAP — no auth)
|--------------------------------------------------------------------------
*/
Route::post('/snap/v1/transfer-va/payment', [PaymentGatewayCallbackController::class, 'handleBtnVaPayment'])
    ->name('webhooks.btn.va.payment');

/*
|--------------------------------------------------------------------------
| Authentication Routes
|--------------------------------------------------------------------------
*/
Route::controller(AuthController::class)->prefix('auth')->group(function () {
    // Public routes (no authentication required)
    Route::middleware('throttle:auth')->group(function () {
        Route::post('/login', 'login');
        Route::post('/register', 'register');
        Route::post('/forgot-password', 'forgotPassword');
        Route::post('/verify-otp', 'verifyOtp');
        Route::post('/reset-password', 'resetPassword');
    });

    // Location data for registration form
    Route::get('/provinces', 'getProvinces');
    Route::get('/regencies', 'getRegencies');
    Route::get('/districts', 'getDistricts');
    Route::get('/villages', 'getVillages');
    Route::get('/cooperatives', 'getCooperatives');
    Route::get('/cooperative-location', 'getCooperativeLocation');

    // Protected routes (authentication required)
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', 'logout');
        Route::get('/profile', 'profile');
        Route::put('/profile', 'updateProfile');
        Route::put('/email', 'updateEmail');
        Route::put('/password', 'updatePassword');
        Route::post('/verify-member', 'verifyMember');
        Route::get('/member-verification-status', 'getMemberVerificationStatus');
    });
});

/*
|--------------------------------------------------------------------------
| Authenticated Routes
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {

    // Routes available to all authenticated users
    Route::apiResource('payment-methods', PaymentMethodController::class)->only(['index', 'show']);

    Route::middleware('member.exists')->group(function () {
        Route::get('/payments/gateway/sessions/{session}', [PaymentGatewaySessionController::class, 'show'])
            ->whereNumber('session');
    });

    Route::controller(NotificationController::class)->prefix('notifications')->group(function () {
        Route::get('/', 'index');
        Route::get('/unread-count', 'unreadCount');
        Route::middleware('throttle:transactions')->group(function () {
            Route::put('/mark-all-read', 'markAllAsRead');
            Route::put('/{id}/read', 'markAsRead');
        });
    });

    // Geocoding - Available to all authenticated users (no member.exists middleware)
    Route::controller(GeocodingController::class)->prefix('geocoding')->group(function () {
        Route::post('/geocode', 'geocode');
        Route::post('/reverse-geocode', 'reverseGeocode');
        Route::post('/validate-coordinates', 'validateCoordinates');
    });

    Route::apiResource('program-types', ProgramTypeController::class)->only(['index', 'show']);
    Route::get('/savings/types', [SavingTypeController::class, 'index']);

    Route::middleware('member.exists')->group(function () {

        // Savings
        Route::prefix('savings')->group(function () {
            Route::controller(SavingController::class)->group(function () {
                Route::get('/accounts', 'getSavingAccounts');
                Route::get('/accounts/{account_id}', 'getSavingAccountDetail');
                Route::get('/total-balance', 'getTotalBalance');
                Route::get('/transactions', 'getTransactions');
                Route::get('/transactions/{transaction_id}', 'getTransactionDetail');
                Route::get('/obligations', 'getSavingObligations');
                Route::get('/obligations/{obligation_id}', 'getSavingObligationDetail');

                Route::middleware('throttle:transactions')->group(function () {
                    Route::post('/deposit', 'deposit');
                    Route::post('/obligations/pay', 'paySavingObligation');
                });
            });

            Route::controller(SavingWithdrawalController::class)->prefix('withdrawals')->group(function () {
                Route::get('/', 'index');
                Route::get('/{id}', 'show');
                Route::put('/{id}/cancel', 'cancel');
                Route::middleware('throttle:transactions')->post('/', 'store');
            });
        });

        // Member Addresses
        Route::prefix('member-addresses')->group(function () {
            Route::controller(MemberAddressController::class)->group(function () {
                Route::get('/', 'index');
                Route::get('/{id}', 'show');
                Route::middleware('throttle:transactions')->group(function () {
                    Route::post('/', 'store');
                    Route::put('/{id}', 'update');
                    Route::delete('/{id}', 'destroy');
                    Route::post('/{id}/set-primary', 'setPrimary');
                });
            });
        });

        // Member Bank Accounts
        Route::prefix('member-bank-accounts')->controller(MemberBankAccountController::class)->group(function () {
            Route::get('/', 'index');
            Route::get('/{id}', 'show');
            Route::middleware('throttle:transactions')->group(function () {
                Route::post('/', 'store');
                Route::put('/{id}', 'update');
                Route::patch('/{id}', 'update');
                Route::delete('/{id}', 'destroy');
            });
        });

        // Member Resignations
        Route::prefix('resignations')->controller(MemberResignationController::class)->group(function () {
            Route::get('/', 'index');
            Route::get('/{id}', 'show');
            Route::middleware('throttle:transactions')->group(function () {
                Route::post('/', 'store');
                Route::put('/{id}/cancel', 'cancel');
            });
        });

        // SHU (Sisa Hasil Usaha)
        Route::prefix('member/shu')->controller(ShuController::class)->group(function () {
            Route::get('/', 'index');
            Route::get('/summary', 'summary');
            Route::get('/{id}', 'show');
        });

        // Loans
        Route::apiResource('loan-types', LoanTypeController::class)->only(['index', 'show']);

        Route::prefix('loans')->group(function () {
            Route::controller(LoanController::class)->group(function () {
                Route::get('/', 'index');
                Route::get('/estimate', 'estimate');
                Route::get('/{id}', 'show');
                Route::put('/{id}/cancel', 'cancel');

                Route::middleware('throttle:transactions')->group(function () {
                    Route::post('/', 'store');
                    Route::put('/{id}', 'update');
                });
            });

            Route::controller(LoanScheduleController::class)->prefix('{loan_id}/schedules')->group(function () {
                Route::get('/', 'index');
                Route::get('/{schedule_id}', 'show');
            });

            Route::controller(LoanPaymentController::class)->prefix('{loan_id}/payments')->group(function () {
                Route::get('/', 'index');
                Route::get('/{payment_id}', 'show');
                Route::middleware('throttle:transactions')->post('/', 'store');
            });
        });

        // Store, Products, and Categories
        Route::apiResource('stores', StoreController::class)->only(['index', 'show']);
        Route::get('stores/{id}/products', [StoreController::class, 'products']);

        Route::apiResource('products', ProductController::class)->only(['index', 'show']);
        Route::apiResource('categories', ProductCategoryController::class)->only(['index', 'show']);

        // Cart & Orders
        Route::apiResource('cart', CartController::class)->except(['create', 'edit', 'show']);

        Route::controller(OrderController::class)->prefix('orders')->group(function () {
            Route::get('/', 'index');
            Route::get('/{id}', 'show');
            Route::put('/{id}/cancel', 'cancel');
            Route::put('/{id}/confirm-delivery', 'confirmDelivery');
            Route::post('/calculate-shipping', 'calculateShipping');
            Route::middleware('throttle:checkout')->post('/checkout', 'checkout');
        });

        // Reports
        Route::controller(ReportController::class)->prefix('reports')->group(function () {
            Route::get('/summary', 'summary');
            Route::get('/transactions', 'getAllTransactions');
            Route::get('/download-ad', 'downloadAd');
            Route::get('/download-art', 'downloadArt');
            Route::get('/download-ad-art', 'downloadAdArt'); // Deprecated - kept for backward compatibility
        });

        // Program Tabungan - Packages Management (requires member)
        Route::controller(ProgramPackageController::class)->prefix('program-packages')->group(function () {
            Route::get('/', 'index');
            Route::get('/{id}', 'show');
            Route::post('/{id}/calculate-tenor', 'calculateTenor');
        });

        // Program Tabungan - Account Management (requires member)
        Route::controller(ProgramAccountController::class)->prefix('program-accounts')->group(function () {
            Route::get('/', 'index');
            Route::middleware('throttle:transactions')->post('/', 'store');
            Route::get('/{id}', 'show');
            Route::get('/{id}/dashboard', 'dashboard');
            Route::get('/{id}/summary', 'summary');
        });

        // Program Tabungan - Obligations (requires member)
        Route::controller(ProgramObligationController::class)->prefix('program-accounts/{account_id}/obligations')->group(function () {
            Route::get('/', 'index'); // List dengan filter (status, period_year, period_month)
            Route::get('/current', 'current'); // Tagihan bulan ini
            Route::get('/{id}', 'show'); // Detail tagihan
        });

        // Program Tabungan - Transactions (requires member)
        Route::controller(ProgramTransactionController::class)->prefix('program-accounts/{account_id}/transactions')->group(function () {
            Route::get('/', 'index'); // List dengan filter (transaction_type, confirmation_status, start_date, end_date)
            Route::middleware('throttle:transactions')->post('/deposit', 'deposit'); // Bayar tagihan
            Route::get('/{id}', 'show'); // Detail transaksi
        });
    });

    /*
    |--------------------------------------------------------------------------
    | Courier Routes
    |--------------------------------------------------------------------------
    */
    Route::controller(CourierController::class)->prefix('courier')->group(function () {
        Route::get('/profile', 'profile');
        Route::get('/profile_test', 'profileTest');
        Route::get('/statistics', 'getStatistics');

        // Availability Management
        Route::put('/toggle-availability', 'toggleAvailability');

        Route::get('/orders', 'getOrders');
        Route::get('/orders/{id}', 'getOrderDetail');
        Route::post('/orders/{id}/update-status', 'updateDeliveryStatus');

        Route::get('/wallet', 'getWallet');
        Route::get('/wallet/transactions', 'getWalletTransactions');
        Route::post('/wallet/withdraw', 'requestWithdrawal');
        Route::get('/wallet/withdrawals', 'getWithdrawals');

        // Bank Account Management
        Route::get('/bank-accounts', 'getBankAccounts');
        Route::post('/bank-accounts', 'addBankAccount');
        Route::put('/bank-accounts/{id}', 'updateBankAccount');
        Route::put('/bank-accounts/{id}/set-primary', 'setPrimaryBankAccount');
        Route::delete('/bank-accounts/{id}', 'deleteBankAccount');

        // Education Contents
        Route::get('/education-contents', 'getEducationContents');
        Route::get('/education-contents/{id}', 'getEducationContentDetail');

        // FCM Token Update
        Route::post('/update-fcm-token', 'updateFcmToken');
        Route::get('/orders/{orderId}/assign-courier/{courierUserId}', 'assignCourier');
    });
});

/*
| Public Article Routes (no auth)
|--------------------------------------------------------------------------
|
| API untuk daftar & detail artikel/berita yang dapat diakses tanpa autentikasi.
| Tetap dibatasi rate limit bawaan 'throttle:api'.
|
*/
Route::middleware('throttle:api')
    ->controller(ArticleController::class)
    ->prefix('articles')
    ->group(function () {
        Route::get('/', 'index');
        Route::get('/{slug}', 'show');
    });

/*
| SIMKOPDES inbound (§6) — SIMKOPDES calls KDMP (TPM)
|--------------------------------------------------------------------------
*/
Route::middleware('throttle:simkopdes-inbound')
    ->prefix('technology-provider-member')
    ->group(function (): void {
        Route::post('auth', [SimkopdesPartnerAuthController::class, 'store']);
        Route::post('sync-cooperative-member', [SimkopdesCooperativeMemberController::class, 'store'])
            ->middleware('simkopdes.inbound');
    });
