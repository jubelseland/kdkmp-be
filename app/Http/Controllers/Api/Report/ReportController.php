<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Report;

use App\Http\Controllers\Controller;
use App\Http\Requests\Report\IndexReportTransactionRequest;
use App\Http\Resources\Report\ReportSummaryResource;
use App\Http\Resources\Report\ReportTransactionResource;
use App\Repositories\Contracts\ReportRepositoryInterface;
use App\Services\ReportService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ReportRepositoryInterface $reportRepository,
        private readonly ReportService $reportService,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            if (! $user->cooperative_id) {
                return $this->notFoundResponse(
                    'User tidak terhubung dengan koperasi',
                    'report.cooperative_not_assigned',
                );
            }

            $cooperative = $user->cooperative;
            if (! $cooperative) {
                return $this->notFoundResponse(
                    'Data koperasi tidak ditemukan',
                    'report.cooperative_not_found',
                );
            }

            return $this->resourceResponse(
                new ReportSummaryResource($this->reportService->summary($cooperative)),
                'Laporan berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil laporan', $e);
        }
    }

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

    public function downloadAd(Request $request): JsonResponse|StreamedResponse
    {
        return $this->downloadCooperativeDocument(
            $request,
            'ad_file',
            'AD',
            'File AD tidak tersedia',
            'report.ad_unavailable',
            'File AD tidak ditemukan di server',
            'report.ad_not_found',
        );
    }

    public function downloadArt(Request $request): JsonResponse|StreamedResponse
    {
        return $this->downloadCooperativeDocument(
            $request,
            'art_file',
            'ART',
            'File ART tidak tersedia',
            'report.art_unavailable',
            'File ART tidak ditemukan di server',
            'report.art_not_found',
        );
    }

    /**
     * Endpoint lama untuk kompatibilitas client.
     */
    public function downloadAdArt(Request $request): JsonResponse|StreamedResponse
    {
        return $this->downloadAd($request);
    }

    private function downloadCooperativeDocument(
        Request $request,
        string $attribute,
        string $prefix,
        string $unavailableMessage,
        string $unavailableCode,
        string $notFoundMessage,
        string $notFoundCode,
    ): JsonResponse|StreamedResponse {
        try {
            $user = $request->user();

            if (! $user->cooperative_id) {
                return $this->notFoundResponse(
                    'User tidak terhubung dengan koperasi',
                    'report.cooperative_not_assigned',
                );
            }

            $cooperative = $user->cooperative;
            if (! $cooperative) {
                return $this->notFoundResponse(
                    'Data koperasi tidak ditemukan',
                    'report.cooperative_not_found',
                );
            }

            $key = $cooperative->{$attribute};
            if (! $key) {
                return $this->notFoundResponse($unavailableMessage, $unavailableCode);
            }

            if (! Storage::disk('s3')->exists($key)) {
                return $this->notFoundResponse($notFoundMessage, $notFoundCode);
            }

            $fileName = $prefix.'_'.str_replace(' ', '_', $cooperative->name).'.pdf';

            return Storage::disk('s3')->download($key, $fileName, [
                'Content-Type' => 'application/pdf',
            ]);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse("Gagal mengunduh file {$prefix}", $e);
        }
    }
}
