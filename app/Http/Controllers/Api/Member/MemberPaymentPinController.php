<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Member;

use App\Exceptions\AuthOperationException;
use App\Exceptions\PaymentPinException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Member\ChangePaymentPinRequest;
use App\Http\Requests\Member\ResetPaymentPinRequest;
use App\Http\Requests\Member\SetPaymentPinRequest;
use App\Services\MemberPaymentPinService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * PIN pembayaran anggota (untuk membayar dengan saldo simpanan).
 */
class MemberPaymentPinController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly MemberPaymentPinService $pins) {}

    public function show(Request $request): JsonResponse
    {
        try {
            return $this->successResponse(
                $this->pins->status($request->attributes->get('member')),
                'Status PIN pembayaran berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil status PIN pembayaran', $e);
        }
    }

    public function store(SetPaymentPinRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $this->pins->set($member, $request->user(), (string) $request->validated('pin'), (string) $request->validated('password'));

            return $this->createdResponse($this->pins->status($member), 'PIN pembayaran berhasil diatur');
        } catch (PaymentPinException $e) {
            return $this->pinError($e);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengatur PIN pembayaran', $e);
        }
    }

    public function update(ChangePaymentPinRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $this->pins->change($member, (string) $request->validated('current_pin'), (string) $request->validated('pin'));

            return $this->successResponse($this->pins->status($member), 'PIN pembayaran berhasil diubah');
        } catch (PaymentPinException $e) {
            return $this->pinError($e);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengubah PIN pembayaran', $e);
        }
    }

    public function sendResetCode(Request $request): JsonResponse
    {
        try {
            $this->pins->sendResetCode($request->user());

            return $this->successResponse(null, 'Kode reset PIN telah dikirim ke WhatsApp Anda.');
        } catch (AuthOperationException $e) {
            return $this->authError($e);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengirim kode reset PIN', $e);
        }
    }

    public function reset(ResetPaymentPinRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $this->pins->resetWithCode($member, $request->user(), (string) $request->validated('code'), (string) $request->validated('pin'));

            return $this->successResponse($this->pins->status($member), 'PIN pembayaran berhasil direset');
        } catch (PaymentPinException $e) {
            return $this->pinError($e);
        } catch (AuthOperationException $e) {
            return $this->authError($e);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mereset PIN pembayaran', $e);
        }
    }

    private function authError(AuthOperationException $e): JsonResponse
    {
        if ($e->statusCode >= 500) {
            return $this->serverErrorResponse($e->getMessage(), $e->getPrevious());
        }

        return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
    }

    private function pinError(PaymentPinException $e): JsonResponse
    {
        $extra = array_filter([
            'locked_until' => $e->lockedUntil?->toISOString(),
            'remaining_attempts' => $e->remainingAttempts,
        ], fn (mixed $value): bool => $value !== null);

        return $this->errorResponse($e->getMessage(), $e->statusCode, $extra === [] ? null : $extra, $e->errorCode);
    }
}
