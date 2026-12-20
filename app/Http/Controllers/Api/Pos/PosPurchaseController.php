<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\IndexPosPurchaseRequest;
use App\Http\Resources\Pos\PosPurchaseListResource;
use App\Http\Resources\Pos\PosPurchaseShowResource;
use App\Models\Member;
use App\Models\PosTransaction;
use App\Traits\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Riwayat belanja anggota di kasir toko (POS), pelengkap riwayat pesanan marketplace.
 */
class PosPurchaseController extends Controller
{
    use ApiResponse;

    public function index(IndexPosPurchaseRequest $request): JsonResponse
    {
        try {
            $filters = $request->filters();

            $purchases = $this->memberPurchases($request->attributes->get('member'))
                ->with(['store:id,name', 'paymentMethod:id,name', 'receivable'])
                ->withCount('details')
                ->when($filters['status'], fn (Builder $query, string $status) => $query->where('status', $status))
                ->when($filters['start_date'], fn (Builder $query, string $date) => $query->whereDate('transaction_date', '>=', $date))
                ->when($filters['end_date'], fn (Builder $query, string $date) => $query->whereDate('transaction_date', '<=', $date))
                ->orderByDesc('transaction_date')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate($filters['per_page']);

            return $this->paginatedSuccessResponse(
                ['purchases' => PosPurchaseListResource::collection($purchases)],
                $purchases,
                'Riwayat belanja toko berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil riwayat belanja toko', $e);
        }
    }

    public function show(Request $request, string $id): JsonResponse
    {
        try {
            $purchase = $this->memberPurchases($request->attributes->get('member'))
                ->with(['store:id,name', 'paymentMethod:id,name', 'receivable', 'details.productWithTrashed'])
                ->find((int) $id);

            if (! $purchase) {
                return $this->notFoundResponse('Belanja toko tidak ditemukan', 'pos_purchase.not_found');
            }

            return $this->resourceResponse(new PosPurchaseShowResource($purchase), 'Detail belanja toko berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail belanja toko', $e);
        }
    }

    /**
     * Hanya belanja milik anggota ini; transaksi yang dibatalkan tidak ditampilkan.
     *
     * @return Builder<PosTransaction>
     */
    private function memberPurchases(Member $member): Builder
    {
        return PosTransaction::query()
            ->where('member_id', $member->id)
            ->where('cooperative_id', $member->cooperative_id)
            ->whereIn('status', ['completed', 'refunded']);
    }
}
