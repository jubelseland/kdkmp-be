<?php

namespace App\Http\Controllers\Api\ProgramTabungan;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProgramTabungan\ProgramTypeResource;
use App\Models\ProgramType;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProgramTypeController extends Controller
{
    use ApiResponse;

    /**
     * Get list of active program types
     * GET /api/program-types
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $cooperativeId = $user?->cooperative_id;

            // If no user, return empty or handle public access
            if (! $cooperativeId) {
                return $this->errorResponse('Cooperative tidak ditemukan', 400);
            }

            $perPage = $request->get('per_page', 15);

            $query = ProgramType::where('is_active', true)
                ->orderBy('name');

            $programTypes = $query->paginate($perPage);

            return $this->successResponse(
                [
                    'program_types' => ProgramTypeResource::collection($programTypes),
                ],
                'Daftar jenis program tabungan berhasil diambil',
                200,
                [
                    'pagination' => $this->paginationFrom($programTypes),
                ]
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar jenis program tabungan', $e);
        }
    }

    /**
     * Get program type detail by ID
     * GET /api/program-types/{id}
     */
    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $programType = ProgramType::where('is_active', true)
                ->find($id);

            if (! $programType) {
                return $this->notFoundResponse('Jenis program tabungan tidak ditemukan');
            }

            return $this->resourceResponse(new ProgramTypeResource($programType), 'Detail jenis program tabungan berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail jenis program tabungan', $e);
        }
    }
}
