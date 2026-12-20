<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Report;

use App\Http\Controllers\Controller;
use App\Http\Requests\Report\IndexReportTransactionRequest;
use App\Http\Resources\Report\ReportTransactionResource;
use App\Repositories\Contracts\ReportRepositoryInterface;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

class ReportController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ReportRepositoryInterface $reportRepository,
    ) {}

    public function getAllTransactions(IndexReportTransactionRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $filters = $request->filters();
            $transactions = $this->reportRepository->paginateMemberTransactions(
                (int) $member->id,
                (int) $member->cooperative_id,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'transactions' => ReportTransactionResource::collection($transactions),
                ],
                $transactions,
                'Daftar transaksi berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar transaksi', $e);
        }
    }
}
