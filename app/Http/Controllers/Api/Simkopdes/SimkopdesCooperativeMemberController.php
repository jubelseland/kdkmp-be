<?php

namespace App\Http\Controllers\Api\Simkopdes;

use App\Http\Controllers\Controller;
use App\Http\Requests\Simkopdes\SimkopdesCooperativeMemberSyncRequest;
use App\Services\Simkopdes\SimkopdesCrypto;
use App\Services\Simkopdes\SimkopdesMemberInboundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class SimkopdesCooperativeMemberController extends Controller
{
    public function store(
        SimkopdesCooperativeMemberSyncRequest $request,
        SimkopdesMemberInboundService $memberInbound,
    ): JsonResponse {
        if (! (bool) config('simkopdes.enabled')) {
            return response()->json(['message' => 'Service unavailable'], 503);
        }

        try {
            $crypto = SimkopdesCrypto::fromConfig();
            $payload = $crypto->decryptJson((string) $request->validated('data'));
            $memberInbound->apply($payload);

            return response()->json([
                'message' => 'Success',
                'data' => [],
            ]);
        } catch (InvalidArgumentException $e) {
            Log::warning('Simkopdes inbound member sync rejected', [
                'reason' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => $e->getMessage(),
                'data' => [],
            ], 422);
        } catch (RuntimeException $e) {
            Log::warning('Simkopdes inbound member sync decrypt failed', [
                'reason' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Invalid encrypted payload',
                'data' => [],
            ], 400);
        } catch (Throwable $e) {
            Log::error('Simkopdes inbound member sync failed', [
                'reason' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Server error',
                'data' => [],
            ], 500);
        }
    }
}
