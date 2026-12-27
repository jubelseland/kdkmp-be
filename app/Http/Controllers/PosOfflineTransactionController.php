<?php

namespace App\Http\Controllers;

use App\Filament\Pages\Pos as PosPage;
use App\Http\Requests\StorePosOfflineTransactionRequest;
use App\Models\User;
use App\Services\PosOfflineSyncService;
use App\Support\PermissionTeam;
use Illuminate\Http\JsonResponse;
use PDOException;
use RuntimeException;

/**
 * Menerima transaksi yang dibuat di kasir offline. Kode 422 berarti transaksi ditolak permanen
 * (perangkat berhenti mengirimnya); galat lain dianggap sementara dan dicoba lagi nanti.
 */
class PosOfflineTransactionController extends Controller
{
    public function __invoke(StorePosOfflineTransactionRequest $request, PosOfflineSyncService $service): JsonResponse
    {
        $user = $request->user();

        // Rute ini di luar panel Filament, jadi konteks koperasi untuk izin harus diaktifkan sendiri.
        if ($user instanceof User) {
            PermissionTeam::activate(PermissionTeam::forUser($user));
        }

        abort_unless($user instanceof User && $user->cooperative_id && PosPage::canAccess(), 403);

        try {
            $result = $service->store($user, $request->validated());
        } catch (PDOException $e) {
            // Turunan RuntimeException, tetapi bukan penolakan: perangkat harus mengirimnya lagi.
            throw $e;
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $transaction = $result['transaction'];

        return response()->json([
            'status' => $result['duplicate'] ? 'duplicate' : 'created',
            'id' => $transaction->id,
            'transaction_number' => $transaction->transaction_number,
            'needs_review' => filled($transaction->review_note),
        ], $result['duplicate'] ? 200 : 201);
    }
}
