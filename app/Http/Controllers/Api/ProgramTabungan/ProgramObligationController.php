<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\ProgramTabungan;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProgramTabungan\IndexProgramObligationRequest;
use App\Http\Resources\ProgramTabungan\ProgramObligationDetailResource;
use App\Http\Resources\ProgramTabungan\ProgramObligationListResource;
use App\Repositories\Contracts\ProgramRepositoryInterface;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProgramObligationController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ProgramRepositoryInterface $programRepository,
    ) {}

    public function index(IndexProgramObligationRequest $request, int $accountId): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $user = $request->user();

            $account = $this->programRepository->findAccountForMember(
                $accountId,
                (int) $member->id,
                (int) $user->cooperative_id,
                'basic',
            );

            if (! $account) {
                return $this->notFoundResponse('Rekening tabungan tidak ditemukan', 'program.account_not_found');
            }

            $filters = $request->filters();
            $obligations = $this->programRepository->paginateAccountObligations(
                (int) $account->id,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'obligations' => ProgramObligationListResource::collection($obligations),
                    'summary' => $this->programRepository->obligationSummary((int) $account->id),
                ],
                $obligations,
                'Daftar jadwal tagihan berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar jadwal tagihan', $e);
        }
    }

    public function show(Request $request, int $accountId, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $user = $request->user();

            $account = $this->programRepository->findAccountForMember(
                $accountId,
                (int) $member->id,
                (int) $user->cooperative_id,
                'basic',
            );

            if (! $account) {
                return $this->notFoundResponse('Rekening tabungan tidak ditemukan', 'program.account_not_found');
            }

            $obligation = $this->programRepository->findAccountObligation((int) $account->id, $id);

            if (! $obligation) {
                return $this->notFoundResponse('Jadwal tagihan tidak ditemukan', 'program.obligation_not_found');
            }

            return $this->resourceResponse(
                new ProgramObligationDetailResource($obligation),
                'Detail jadwal tagihan berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail jadwal tagihan', $e);
        }
    }

    public function current(Request $request, int $accountId): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $user = $request->user();

            $account = $this->programRepository->findAccountForMember(
                $accountId,
                (int) $member->id,
                (int) $user->cooperative_id,
                'basic',
            );

            if (! $account) {
                return $this->notFoundResponse('Rekening tabungan tidak ditemukan', 'program.account_not_found');
            }

            $currentDate = Carbon::now();
            $obligation = $this->programRepository->findCurrentObligation(
                (int) $account->id,
                (int) $currentDate->year,
                (int) $currentDate->month,
            );

            if (! $obligation) {
                return $this->successResponse(null, 'Tidak ada tagihan untuk bulan ini');
            }

            return $this->resourceResponse(
                new ProgramObligationDetailResource($obligation),
                'Tagihan bulan ini berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil tagihan bulan ini', $e);
        }
    }
}
