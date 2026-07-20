<?php

namespace App\Http\Controllers\Api\ProgramTabungan;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProgramTabungan\CalculateTenorRequest;
use App\Http\Resources\ProgramTabungan\ProgramPackageResource;
use App\Models\ProgramPackage;
use App\Support\ProgramTenorCalculator;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProgramPackageController extends Controller
{
    use ApiResponse;

    /**
     * Get list of active program packages
     * GET /api/program-packages
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $cooperativeId = $user?->cooperative_id;

            if (! $cooperativeId) {
                return $this->errorResponse('Cooperative tidak ditemukan', 400, null, 'program.cooperative_not_found');
            }

            $perPage = $request->get('per_page', 15);
            $programTypeId = $request->get('program_type_id');
            $search = $request->get('search');

            $query = ProgramPackage::where('cooperative_id', $cooperativeId)
                ->where('is_active', true)
                ->with(['programType:id,code,name', 'partner:id,name'])
                ->orderBy('name');

            // Filter by program type
            if ($programTypeId) {
                $query->where('program_type_id', $programTypeId);
            }

            // Search by name or description
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            }

            $packages = $query->paginate($perPage);

            return $this->paginatedSuccessResponse(
                [
                    'packages' => ProgramPackageResource::collection($packages),
                ],
                $packages,
                'Daftar paket program tabungan berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar paket program tabungan', $e);
        }
    }

    /**
     * Get program package detail by ID
     * GET /api/program-packages/{id}
     */
    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();
            $cooperativeId = $user?->cooperative_id;

            if (! $cooperativeId) {
                return $this->errorResponse('Cooperative tidak ditemukan', 400, null, 'program.cooperative_not_found');
            }

            $package = ProgramPackage::where('cooperative_id', $cooperativeId)
                ->where('is_active', true)
                ->with(['programType:id,code,name,icon', 'partner:id,name,phone,email', 'variants'])
                ->find($id);

            if (! $package) {
                return $this->notFoundResponse('Paket program tabungan tidak ditemukan', 'program.package_not_found');
            }

            return $this->resourceResponse(new ProgramPackageResource($package), 'Detail paket program tabungan berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail paket program tabungan', $e);
        }
    }

    /**
     * Calculate tenor preview (monthly deposit, end date, etc.)
     * POST /api/program-packages/{id}/calculate-tenor
     */
    public function calculateTenor(CalculateTenorRequest $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();
            $cooperativeId = $user?->cooperative_id;

            if (! $cooperativeId) {
                return $this->errorResponse('Cooperative tidak ditemukan', 400, null, 'program.cooperative_not_found');
            }

            $package = ProgramPackage::where('cooperative_id', $cooperativeId)
                ->where('is_active', true)
                ->with('variants')
                ->find($id);

            if (! $package) {
                return $this->notFoundResponse('Paket program tabungan tidak ditemukan', 'program.package_not_found');
            }

            // Get target amount
            $targetAmount = (float) $package->price;
            if ($request->program_package_variant_id) {
                $variant = $package->variants->find($request->program_package_variant_id);
                if (! $variant) {
                    return $this->notFoundResponse('Varian paket tidak ditemukan', 'program.variant_not_found');
                }
                $targetAmount = (float) $variant->price;
            }

            $preview = ProgramTenorCalculator::preview(
                $targetAmount,
                (int) $request->tenor_months,
                $request->start_date,
            );

            return $this->successResponse($preview, 'Kalkulasi tenor berhasil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menghitung tenor', $e);
        }
    }
}
