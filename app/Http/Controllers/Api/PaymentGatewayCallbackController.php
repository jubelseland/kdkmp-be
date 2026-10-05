<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BtnVaPaymentCallbackRequest;
use App\Services\PaymentGateway\BtnVaPaymentCallbackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class PaymentGatewayCallbackController extends Controller
{
    public function __construct(
        private readonly BtnVaPaymentCallbackService $callbackService,
    ) {}

    /**
     * Handle BTN SNAP VA payment notification.
     * POST /api/snap/v1/transfer-va/payment
     */
    public function handleBtnVaPayment(BtnVaPaymentCallbackRequest $request): JsonResponse
    {
        Log::info('BTN VA Payment Callback Received', [
            'payment_request_id' => $request->string('paymentRequestId')->toString(),
            'trx_id' => $request->string('trxId')->toString(),
        ]);

        $result = $this->callbackService->handle($request->validated());

        return response()->json($result->body, $result->httpStatus);
    }
}
