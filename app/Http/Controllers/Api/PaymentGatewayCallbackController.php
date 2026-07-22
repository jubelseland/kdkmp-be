<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PaymentGateway\BtnVaPaymentCallbackService;
use App\Support\BtnSignatureVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
    public function handleBtnVaPayment(Request $request): JsonResponse
    {
        Log::info('BTN VA Payment Callback Received', [
            'headers' => $request->headers->all(),
            'body' => $request->all(),
        ]);

        if (config('services.btn.is_production', false) && ! BtnSignatureVerifier::verifyVaPaymentCallback($request)) {
            Log::warning('BTN VA Callback - Invalid Signature');

            return response()->json([
                'responseCode' => '4012501',
                'responseMessage' => 'Invalid Signature',
            ], 401);
        }

        $result = $this->callbackService->handle($request->all());

        return response()->json($result->body, $result->httpStatus);
    }
}
