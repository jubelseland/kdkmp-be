<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PaymentGatewaySession;
use App\Services\PaymentGateway\PaymentGatewayProcessor;
use App\Services\PaymentGateway\PaymentGatewayService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentGatewaySessionController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected PaymentGatewayProcessor $processor,
        protected PaymentGatewayService $gatewayService,
    ) {}

    /**
     * GET /api/payments/gateway/sessions/{session}
     */
    public function show(Request $request, int $session): JsonResponse
    {
        try {
            $user = $request->user();
            $member = $request->attributes->get('member');

            $gatewaySession = PaymentGatewaySession::query()
                ->whereKey($session)
                ->where('cooperative_id', $user->cooperative_id)
                ->where('member_id', $member->id)
                ->first();

            if (! $gatewaySession) {
                return $this->notFoundResponse(
                    'Sesi pembayaran tidak ditemukan',
                    'payment_gateway.session_not_found',
                );
            }

            if ($gatewaySession->isPending()) {
                $result = $this->processor->inquireAndSettle($gatewaySession);
                $gatewaySession = $result['session'];
            }

            return $this->successResponse([
                'payment' => $this->gatewayService->toPaymentPayload($gatewaySession),
            ], 'Status pembayaran berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil status pembayaran', $e);
        }
    }
}
