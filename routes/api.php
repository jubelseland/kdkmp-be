<?php

use App\Http\Controllers\Api\PaymentGatewayCallbackController;
use App\Http\Controllers\Api\Simkopdes\SimkopdesCooperativeMemberController;
use App\Http\Controllers\Api\Simkopdes\SimkopdesPartnerAuthController;
use App\Http\Middleware\EnsureBtnVaEnabled;
use Illuminate\Support\Facades\Route;

require_once __DIR__.'/api_v1.php';

/*
|--------------------------------------------------------------------------
| Application API (legacy alias /api — idempotency optional)
|--------------------------------------------------------------------------
|
| Alias sementara; gunakan /api/v1 untuk integrasi baru.
| Respons menyertakan header Deprecation + Link successor-version.
|
*/
Route::middleware('legacy.api')->group(function (): void {
    registerApplicationApiRoutes('optional');
});

/*
|--------------------------------------------------------------------------
| Payment Gateway Callbacks (BTN SNAP — no auth, /api only)
|--------------------------------------------------------------------------
*/
Route::post('/snap/v1/transfer-va/payment', [PaymentGatewayCallbackController::class, 'handleBtnVaPayment'])
    ->middleware([EnsureBtnVaEnabled::class, 'throttle:btn-va-callback'])
    ->name('webhooks.btn.va.payment');

/*
|--------------------------------------------------------------------------
| SIMKOPDES inbound (§6) — SIMKOPDES calls KDMP (TPM), /api only
|--------------------------------------------------------------------------
*/
Route::middleware('throttle:simkopdes-inbound')
    ->prefix('technology-provider-member')
    ->group(function (): void {
        Route::post('auth', [SimkopdesPartnerAuthController::class, 'store']);
        Route::post('sync-cooperative-member', [SimkopdesCooperativeMemberController::class, 'store'])
            ->middleware('simkopdes.inbound');
    });
