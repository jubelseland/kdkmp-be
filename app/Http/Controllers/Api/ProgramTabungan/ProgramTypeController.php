<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\ProgramTabungan;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProgramTabungan\IndexProgramTypeRequest;
use App\Http\Resources\ProgramTabungan\ProgramTypeResource;
use App\Repositories\Contracts\ProgramRepositoryInterface;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProgramTypeController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ProgramRepositoryInterface $programRepository,
    ) {}

    public function index(IndexProgramTypeRequest $request): JsonResponse
    {
        try {
            $user = $request->user();
            $cooperativeId = $user?->cooperative_id;

            if (! $cooperativeId) {
                return $this->errorResponse('Cooperative tidak ditemukan', 400, null, 'program.cooperative_not_found');
            }

            $filters = $request->filters();
            $programTypes = $this->programRepository->paginateTypes($filters['per_page']);

            return $this->paginatedSuccessResponse(
                [
                    'program_types' => ProgramTypeResource::collection($programTypes),
                ],
                $programTypes,
                'Daftar jenis program tabungan berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar jenis program tabungan', $e);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $programType = $this->programRepository->findActiveType($id);

            if (! $programType) {
                return $this->notFoundResponse('Jenis program tabungan tidak ditemukan', 'program.type_not_found');
            }

            return $this->resourceResponse(new ProgramTypeResource($programType), 'Detail jenis program tabungan berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail jenis program tabungan', $e);
        }
    }
}
