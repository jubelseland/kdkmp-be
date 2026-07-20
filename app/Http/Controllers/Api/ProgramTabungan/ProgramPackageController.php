<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\ProgramTabungan;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProgramTabungan\CalculateTenorRequest;
use App\Http\Requests\ProgramTabungan\IndexProgramPackageRequest;
use App\Http\Resources\ProgramTabungan\ProgramPackageResource;
use App\Repositories\Contracts\ProgramRepositoryInterface;
use App\Support\ProgramTenorCalculator;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProgramPackageController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ProgramRepositoryInterface $programRepository,
    ) {}

    public function index(IndexProgramPackageRequest $request): JsonResponse
    {
        try {
            $user = $request->user();
            $cooperativeId = $user?->cooperative_id;

            if (! $cooperativeId) {
                return $this->errorResponse('Cooperative tidak ditemukan', 400, null, 'program.cooperative_not_found');
            }

            $filters = $request->filters();
            $packages = $this->programRepository->paginatePackages(
                (int) $cooperativeId,
                $filters,
                $filters['per_page'],
            );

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

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();
            $cooperativeId = $user?->cooperative_id;

            if (! $cooperativeId) {
                return $this->errorResponse('Cooperative tidak ditemukan', 400, null, 'program.cooperative_not_found');
            }

            $package = $this->programRepository->findActivePackage((int) $cooperativeId, $id, true);

            if (! $package) {
                return $this->notFoundResponse('Paket program tabungan tidak ditemukan', 'program.package_not_found');
            }

            return $this->resourceResponse(new ProgramPackageResource($package), 'Detail paket program tabungan berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail paket program tabungan', $e);
        }
    }

    public function calculateTenor(CalculateTenorRequest $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();
            $cooperativeId = $user?->cooperative_id;

            if (! $cooperativeId) {
                return $this->errorResponse('Cooperative tidak ditemukan', 400, null, 'program.cooperative_not_found');
            }

            $package = $this->programRepository->findActivePackage((int) $cooperativeId, $id, true);

            if (! $package) {
                return $this->notFoundResponse('Paket program tabungan tidak ditemukan', 'program.package_not_found');
            }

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
