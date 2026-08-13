<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Http\Requests\Member\IndexShuRequest;
use App\Http\Resources\Member\ShuDistributionDetailResource;
use App\Http\Resources\Member\ShuDistributionListResource;
use App\Repositories\Contracts\ShuRepositoryInterface;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShuController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ShuRepositoryInterface $shuRepository,
    ) {}

    public function index(IndexShuRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $filters = $request->filters();
            $distributions = $this->shuRepository->paginateByMember(
                (int) $member->id,
                (int) $member->cooperative_id,
                $filters,
                $filters['per_page'],
            );
            $summary = $this->shuRepository->summaryForMember(
                (int) $member->id,
                (int) $member->cooperative_id,
            );

            return $this->paginatedSuccessResponse(
                [
                    'distributions' => ShuDistributionListResource::collection($distributions),
                    'summary' => $summary,
                ],
                $distributions,
                'Daftar distribusi SHU berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar distribusi SHU', $e);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $distribution = $this->shuRepository->findByMember(
                (int) $member->id,
                (int) $member->cooperative_id,
                $id,
            );

            if (! $distribution) {
                return $this->notFoundResponse('Distribusi SHU tidak ditemukan', 'shu.not_found');
            }

            return $this->resourceResponse(
                new ShuDistributionDetailResource($distribution),
                'Detail distribusi SHU berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail distribusi SHU', $e);
        }
    }

    public function summary(Request $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $summary = $this->shuRepository->summaryForMember(
                (int) $member->id,
                (int) $member->cooperative_id,
            );

            return $this->successResponse($summary, 'Ringkasan SHU berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil ringkasan SHU', $e);
        }
    }
}
