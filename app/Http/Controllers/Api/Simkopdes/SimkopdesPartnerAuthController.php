<?php

namespace App\Http\Controllers\Api\Simkopdes;

use App\Http\Controllers\Controller;
use App\Http\Requests\Simkopdes\SimkopdesPartnerAuthRequest;
use App\Services\Simkopdes\SimkopdesInboundAuthService;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class SimkopdesPartnerAuthController extends Controller
{
    public function store(
        SimkopdesPartnerAuthRequest $request,
        SimkopdesInboundAuthService $inboundAuth,
    ): JsonResponse {
        if (! (bool) config('simkopdes.enabled')) {
            return response()->json(['message' => 'Service unavailable'], 503);
        }

        try {
            $token = $inboundAuth->authenticate(
                (string) $request->validated('source_identification_number'),
            );
        } catch (RuntimeException) {
            return response()->json(['message' => 'Service unavailable'], 503);
        }

        if ($token === null) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        return response()->json([
            'message' => 'Success',
            'token' => $token,
        ]);
    }
}
