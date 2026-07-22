<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Member;

use App\Exceptions\MemberResignationOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Member\IndexMemberResignationRequest;
use App\Http\Requests\Member\StoreMemberResignationRequest;
use App\Http\Resources\Member\MemberResignationDetailResource;
use App\Http\Resources\Member\MemberResignationListResource;
use App\Repositories\Contracts\MemberResignationRepositoryInterface;
use App\Services\MemberResignationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MemberResignationController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly MemberResignationRepositoryInterface $resignationRepository,
        private readonly MemberResignationService $resignationService,
    ) {}

    public function index(IndexMemberResignationRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $filters = $request->filters();
            $resignations = $this->resignationRepository->paginateByMember(
                (int) $member->id,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'resignations' => MemberResignationListResource::collection($resignations),
                ],
                $resignations,
                'Daftar pengajuan pengunduran diri berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar pengajuan pengunduran diri', $e);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $resignation = $this->resignationRepository->findByMember(
                (int) $member->id,
                $id,
                withMember: true,
            );

            if (! $resignation) {
                return $this->notFoundResponse(
                    'Pengajuan pengunduran diri tidak ditemukan',
                    'resignation.not_found',
                );
            }

            return $this->resourceResponse(
                new MemberResignationDetailResource($resignation),
                'Detail pengajuan pengunduran diri berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail pengajuan pengunduran diri', $e);
        }
    }

    public function store(StoreMemberResignationRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $resignation = $this->resignationService->store($member, $request->validated());

            return $this->createdResponse([
                'id' => $resignation->id,
                'resignation_number' => $resignation->resignation_number,
                'reason' => $resignation->reason,
                'status' => $resignation->status,
                'request_date' => $resignation->request_date?->format('Y-m-d'),
                'created_at' => $resignation->created_at?->toISOString(),
            ], 'Pengajuan pengunduran diri berhasil dibuat');
        } catch (MemberResignationOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal membuat pengajuan pengunduran diri', $e);
        }
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $this->resignationService->cancel($member, $id);

            return $this->successResponse(null, 'Pengajuan pengunduran diri berhasil dibatalkan');
        } catch (MemberResignationOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal membatalkan pengajuan pengunduran diri', $e);
        }
    }
}
