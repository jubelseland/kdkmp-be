<?php

use App\Http\Controllers\Api\Article\ArticleController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Cooperative\CooperativeInformationController;
use App\Http\Controllers\Api\Courier\CourierBankAccountController;
use App\Http\Controllers\Api\Courier\CourierOrderController;
use App\Http\Controllers\Api\Courier\CourierProfileController;
use App\Http\Controllers\Api\Courier\CourierWalletController;
use App\Http\Controllers\Api\GeocodingController;
use App\Http\Controllers\Api\Loan\LoanController;
use App\Http\Controllers\Api\Loan\LoanPaymentController;
use App\Http\Controllers\Api\Loan\LoanScheduleController;
use App\Http\Controllers\Api\Loan\LoanTypeController;
use App\Http\Controllers\Api\Member\MemberAddressController;
use App\Http\Controllers\Api\Member\MemberBankAccountController;
use App\Http\Controllers\Api\Member\MemberPaymentPinController;
use App\Http\Controllers\Api\Member\MemberResignationController;
use App\Http\Controllers\Api\Member\NotificationController;
use App\Http\Controllers\Api\Member\PaymentMethodController;
use App\Http\Controllers\Api\Member\RatMeetingController;
use App\Http\Controllers\Api\Member\ShuController;
use App\Http\Controllers\Api\Order\CartController;
use App\Http\Controllers\Api\Order\OrderController;
use App\Http\Controllers\Api\PaymentGatewaySessionController;
use App\Http\Controllers\Api\Pos\PosPurchaseController;
use App\Http\Controllers\Api\ProgramTabungan\ProgramAccountController;
use App\Http\Controllers\Api\ProgramTabungan\ProgramObligationController;
use App\Http\Controllers\Api\ProgramTabungan\ProgramPackageController;
use App\Http\Controllers\Api\ProgramTabungan\ProgramTransactionController;
use App\Http\Controllers\Api\ProgramTabungan\ProgramTypeController;
use App\Http\Controllers\Api\Report\ReportController;
use App\Http\Controllers\Api\Saving\SavingController;
use App\Http\Controllers\Api\Saving\SavingTypeController;
use App\Http\Controllers\Api\Saving\SavingWithdrawalController;
use App\Http\Controllers\Api\Store\ProductCategoryController;
use App\Http\Controllers\Api\Store\ProductController;
use App\Http\Controllers\Api\Store\ProductFavoriteController;
use App\Http\Controllers\Api\Store\StoreController;
use Illuminate\Support\Facades\Route;

/**
 * Konteks pendaftaran route (hindari propagasi `use` di setiap closure grup).
 */
final class ApiRouteRegistrationContext
{
    public static string $idempotencyMode = 'optional';

    public static function idempotency(string $operation): string
    {
        return 'idempotency:'.self::$idempotencyMode.','.$operation;
    }
}

/**
 * Daftar route aplikasi API (auth, member, marketplace, courier, artikel publik).
 *
 * @param  'optional'|'required'  $idempotencyMode  Mode idempotency untuk mutasi finansial.
 */
function registerApplicationApiRoutes(string $idempotencyMode = 'optional'): void
{
    ApiRouteRegistrationContext::$idempotencyMode = $idempotencyMode;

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

        // Verifikasi nomor HP sebelum akun dibuat
        Route::middleware('throttle:registration-otp')->group(function () {
            Route::post('/register/send-otp', 'sendRegistrationOtp');
            Route::post('/register/verify-otp', 'verifyRegistrationOtp');
        });

        // Pilihan pekerjaan dan pendidikan untuk form anggota
        Route::get('/member-options', 'getMemberOptions');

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
            Route::get('/member-verification-status', 'getMemberVerificationStatus');
            Route::get('/membership-terms', 'getMembershipTerms');
            Route::get('/employment-options', 'getEmploymentOptions');

            Route::middleware('throttle:transactions')->group(function () {
                Route::put('/profile', 'updateProfile')->middleware('phone.verified');
                Route::put('/email', 'updateEmail');
                Route::put('/phone', 'updatePhone');
                Route::post('/phone/send-otp', 'sendPhoneOtp');
                Route::post('/phone/verify', 'verifyPhone');
                Route::put('/password', 'updatePassword');
                Route::post('/verify-member', 'verifyMember')->middleware('phone.verified');
            });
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

        Route::middleware('shopper')->group(function () {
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
        Route::middleware('throttle:geocoding')
            ->controller(GeocodingController::class)
            ->prefix('geocoding')
            ->group(function () {
                Route::post('/geocode', 'geocode');
                Route::post('/reverse-geocode', 'reverseGeocode');
                Route::post('/validate-coordinates', 'validateCoordinates');
            });

        Route::apiResource('program-types', ProgramTypeController::class)->only(['index', 'show']);
        Route::get('/savings/types', [SavingTypeController::class, 'index']);

        // Keanggotaan dan keuangan mewajibkan nomor HP terverifikasi.
        Route::middleware(['phone.verified', 'member.exists'])->group(function () {

            // Savings
            Route::prefix('savings')->middleware('member.access')->group(function () {
                Route::controller(SavingController::class)->group(function () {
                    Route::get('/accounts', 'getSavingAccounts');
                    Route::get('/accounts/{account_id}', 'getSavingAccountDetail');
                    Route::get('/total-balance', 'getTotalBalance');
                    Route::get('/usable-balance', 'getUsableBalance');
                    Route::get('/transactions', 'getTransactions');
                    Route::get('/transactions/{transaction_id}', 'getTransactionDetail');
                    Route::get('/obligations', 'getSavingObligations');
                    Route::get('/obligations/{obligation_id}', 'getSavingObligationDetail');

                    Route::middleware('throttle:transactions')->group(function () {
                        Route::post('/deposit', 'deposit')
                            ->middleware(ApiRouteRegistrationContext::idempotency('savings.deposit'));
                        Route::post('/obligations/pay', 'paySavingObligation')
                            ->middleware(ApiRouteRegistrationContext::idempotency('savings.obligations.pay'));
                    });
                });

                Route::controller(SavingWithdrawalController::class)->prefix('withdrawals')->group(function () {
                    Route::get('/', 'index');
                    Route::get('/{id}', 'show');
                    Route::middleware('throttle:transactions')->group(function () {
                        Route::post('/', 'store')
                            ->middleware(ApiRouteRegistrationContext::idempotency('savings.withdrawals.store'));
                        Route::put('/{id}/cancel', 'cancel');
                    });
                });
            });

            // Belanja: terbuka juga bagi yang belum menjadi anggota.
            Route::withoutMiddleware(['phone.verified', 'member.exists'])->middleware('shopper')->group(function () {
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
            Route::prefix('resignations')->middleware('member.access')->controller(MemberResignationController::class)->group(function () {
                Route::get('/', 'index');
                Route::get('/{id}', 'show');
                Route::middleware('throttle:transactions')->group(function () {
                    Route::post('/', 'store');
                    Route::put('/{id}/cancel', 'cancel');
                });
            });

            // SHU (Sisa Hasil Usaha)
            // PIN pembayaran (untuk membayar dengan saldo simpanan)
            Route::prefix('member/payment-pin')->middleware('member.access')->controller(MemberPaymentPinController::class)->group(function () {
                Route::get('/', 'show');
                Route::middleware('throttle:transactions')->group(function () {
                    Route::post('/', 'store');
                    Route::put('/', 'update');
                    Route::post('/reset/send-otp', 'sendResetCode');
                    Route::post('/reset', 'reset');
                });
            });

            Route::prefix('member/shu')->middleware('member.access')->controller(ShuController::class)->group(function () {
                Route::get('/', 'index');
                Route::get('/summary', 'summary');
                Route::get('/{id}', 'show');
            });

            // e-RAT: undangan, bahan, konfirmasi hadir, check-in mandiri
            Route::prefix('member/rat')->middleware('member.access')->controller(RatMeetingController::class)->group(function () {
                Route::get('/meetings', 'index');
                Route::get('/meetings/{id}', 'show')->whereNumber('id');
                Route::get('/meetings/{id}/documents/{type}', 'document')->whereNumber('id')->whereIn('type', ['board_report', 'supervisor_report', 'work_plan']);
                Route::get('/meetings/{id}/materials/{materialId}', 'material')->whereNumber(['id', 'materialId']);

                Route::middleware('throttle:transactions')->group(function () {
                    Route::post('/meetings/{id}/rsvp', 'rsvp')->whereNumber('id');
                    Route::post('/meetings/{id}/check-in', 'checkIn')->whereNumber('id');
                    Route::post('/meetings/{id}/agenda/{agendaId}/vote', 'vote')->whereNumber(['id', 'agendaId']);
                });
            });

            // Loans
            Route::apiResource('loan-types', LoanTypeController::class)->only(['index', 'show']);

            Route::prefix('loans')->middleware('member.access')->group(function () {
                Route::controller(LoanController::class)->group(function () {
                    Route::get('/', 'index');
                    Route::get('/estimate', 'estimate');
                    Route::get('/{id}', 'show');

                    Route::middleware('throttle:transactions')->group(function () {
                        Route::post('/', 'store');
                        Route::put('/{id}', 'update');
                        Route::put('/{id}/cancel', 'cancel');
                    });
                });

                Route::controller(LoanScheduleController::class)->prefix('{loan_id}/schedules')->group(function () {
                    Route::get('/', 'index');
                    Route::get('/{schedule_id}', 'show');
                });

                Route::controller(LoanPaymentController::class)->prefix('{loan_id}/payments')->group(function () {
                    Route::get('/', 'index');
                    Route::get('/{payment_id}', 'show');
                    Route::middleware('throttle:transactions')->post('/', 'store')
                        ->middleware(ApiRouteRegistrationContext::idempotency('loans.payments.store'));
                });
            });

            // Belanja: terbuka juga bagi yang belum menjadi anggota.
            Route::withoutMiddleware(['phone.verified', 'member.exists'])->middleware('shopper')->group(function () {
                // Store, Products, and Categories
                Route::apiResource('stores', StoreController::class)->only(['index', 'show']);
                Route::get('stores/{id}/products', [StoreController::class, 'products']);

                Route::apiResource('products', ProductController::class)->only(['index', 'show']);
                Route::apiResource('categories', ProductCategoryController::class)->only(['index', 'show']);

                // Produk favorit
                Route::controller(ProductFavoriteController::class)->prefix('favorites')->group(function () {
                    Route::get('/', 'index')->name('favorites.index');
                    Route::middleware('throttle:transactions')->group(function () {
                        Route::post('/', 'store')->name('favorites.store');
                        Route::delete('/{productId}', 'destroy')->whereNumber('productId')->name('favorites.destroy');
                    });
                });

                // Cart & Orders
                Route::controller(CartController::class)->prefix('cart')->group(function () {
                    Route::get('/', 'index')->name('cart.index');
                    Route::middleware('throttle:transactions')->group(function () {
                        Route::post('/', 'store')->name('cart.store');
                        Route::put('/{cart}', 'update')->name('cart.update');
                        Route::patch('/{cart}', 'update');
                        Route::delete('/{cart}', 'destroy')->name('cart.destroy');
                    });
                });

                Route::controller(OrderController::class)->prefix('orders')->group(function () {
                    Route::get('/', 'index');
                    Route::get('/{id}', 'show');
                    Route::post('/calculate-shipping', 'calculateShipping');
                    Route::middleware('throttle:checkout')->post('/checkout', 'checkout')
                        ->middleware(ApiRouteRegistrationContext::idempotency('orders.checkout'));
                    Route::middleware('throttle:transactions')->group(function () {
                        Route::put('/{id}/cancel', 'cancel');
                        Route::put('/{id}/confirm-delivery', 'confirmDelivery');
                    });
                });
            });

            // Informasi koperasi (profil, dokumen, pengurus, simpanan, anggota)
            Route::get('/cooperative/information', [CooperativeInformationController::class, 'show']);

            // Reports
            Route::controller(ReportController::class)->prefix('reports')->group(function () {
                Route::get('/transactions', 'getAllTransactions');
            });

            // Riwayat belanja di kasir toko (POS) milik anggota
            Route::controller(PosPurchaseController::class)->prefix('pos-purchases')->group(function () {
                Route::get('/', 'index');
                Route::get('/{id}', 'show');
            });

            // Program Tabungan - Packages Management (requires member)
            Route::controller(ProgramPackageController::class)->prefix('program-packages')->group(function () {
                Route::get('/', 'index');
                Route::get('/{id}', 'show');
                Route::post('/{id}/calculate-tenor', 'calculateTenor');
            });

            // Program Tabungan - Account Management (requires member)
            Route::controller(ProgramAccountController::class)->prefix('program-accounts')->middleware('member.access')->group(function () {
                Route::get('/', 'index');
                Route::middleware('throttle:transactions')->post('/', 'store');
                Route::get('/{id}', 'show');
                Route::get('/{id}/dashboard', 'dashboard');
                Route::get('/{id}/summary', 'summary');
            });

            // Program Tabungan - Obligations (requires member)
            Route::controller(ProgramObligationController::class)->prefix('program-accounts/{account_id}/obligations')->middleware('member.access')->group(function () {
                Route::get('/', 'index'); // List dengan filter (status, period_year, period_month)
                Route::get('/current', 'current'); // Tagihan bulan ini
                Route::get('/{id}', 'show'); // Detail tagihan
            });

            // Program Tabungan - Transactions (requires member)
            Route::controller(ProgramTransactionController::class)->prefix('program-accounts/{account_id}/transactions')->middleware('member.access')->group(function () {
                Route::get('/', 'index'); // List dengan filter (transaction_type, confirmation_status, start_date, end_date)
                Route::middleware('throttle:transactions')->post('/deposit', 'deposit')
                    ->middleware(ApiRouteRegistrationContext::idempotency('program.transactions.deposit')); // Bayar tagihan
                Route::get('/{id}', 'show'); // Detail transaksi
            });
        });

        /*
        |--------------------------------------------------------------------------
        | Courier Routes
        |--------------------------------------------------------------------------
        */
        Route::prefix('courier')->middleware('phone.verified')->group(function () {
            Route::controller(CourierProfileController::class)->group(function () {
                Route::get('/profile', 'profile');
                Route::get('/statistics', 'getStatistics');
                Route::get('/education-contents', 'getEducationContents');
                Route::get('/education-contents/{id}', 'getEducationContentDetail');

                Route::middleware('throttle:transactions')->group(function () {
                    Route::put('/toggle-availability', 'toggleAvailability');
                    Route::post('/update-fcm-token', 'updateFcmToken');
                });
            });

            Route::controller(CourierOrderController::class)->group(function () {
                Route::get('/orders', 'getOrders');
                Route::get('/orders/{id}', 'getOrderDetail');

                Route::middleware('throttle:transactions')->group(function () {
                    Route::post('/orders/{id}/update-status', 'updateDeliveryStatus');
                    Route::post('/orders/{orderId}/assign-courier/{courierUserId}', 'assignCourier');
                });
            });

            Route::controller(CourierWalletController::class)->group(function () {
                Route::get('/wallet', 'getWallet');
                Route::get('/wallet/transactions', 'getWalletTransactions');
                Route::get('/wallet/withdrawals', 'getWithdrawals');

                Route::middleware('throttle:transactions')->group(function () {
                    Route::post('/wallet/withdraw', 'requestWithdrawal')
                        ->middleware(ApiRouteRegistrationContext::idempotency('courier.wallet.withdraw'));
                });
            });

            Route::controller(CourierBankAccountController::class)->group(function () {
                Route::get('/bank-accounts', 'getBankAccounts');

                Route::middleware('throttle:transactions')->group(function () {
                    Route::post('/bank-accounts', 'addBankAccount');
                    Route::put('/bank-accounts/{id}', 'updateBankAccount');
                    Route::put('/bank-accounts/{id}/set-primary', 'setPrimaryBankAccount');
                    Route::delete('/bank-accounts/{id}', 'deleteBankAccount');
                });
            });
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
}
