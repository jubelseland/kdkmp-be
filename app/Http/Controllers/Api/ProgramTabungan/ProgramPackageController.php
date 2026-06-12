<?php

namespace App\Http\Controllers\Api\ProgramTabungan;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProgramTabungan\CalculateTenorRequest;
use App\Http\Resources\ProgramTabungan\ProgramPackageResource;
use App\Models\ProgramPackage;
use App\Traits\ApiResponse;
use Carbon\Carbon;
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
                return $this->errorResponse('Cooperative tidak ditemukan', 400);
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

            return $this->successResponse(
                [
                    'packages' => ProgramPackageResource::collection($packages),
                ],
                'Daftar paket program tabungan berhasil diambil',
                200,
                [
                    'pagination' => $this->paginationFrom($packages),
                ]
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
                return $this->errorResponse('Cooperative tidak ditemukan', 400);
            }

            $package = ProgramPackage::where('cooperative_id', $cooperativeId)
                ->where('is_active', true)
                ->with(['programType:id,code,name,icon', 'partner:id,name,phone,email', 'variants'])
                ->find($id);

            if (! $package) {
                return $this->notFoundResponse('Paket program tabungan tidak ditemukan');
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
                return $this->errorResponse('Cooperative tidak ditemukan', 400);
            }

            $package = ProgramPackage::where('cooperative_id', $cooperativeId)
                ->where('is_active', true)
                ->with('variants')
                ->find($id);

            if (! $package) {
                return $this->notFoundResponse('Paket program tabungan tidak ditemukan');
            }

            // Get target amount
            $targetAmount = $package->price;
            if ($request->program_package_variant_id) {
                $variant = $package->variants->find($request->program_package_variant_id);
                if (! $variant) {
                    return $this->notFoundResponse('Varian paket tidak ditemukan');
                }
                $targetAmount = $variant->price;
            }

            // Validate tenor
            $tenorMonths = $request->tenor_months;
            if ($tenorMonths < 6 || $tenorMonths > 60) {
                return $this->errorResponse('Tenor harus antara 6 sampai 60 bulan', 400);
            }

            // Calculate monthly deposit
            $monthlyDeposit = ceil($targetAmount / $tenorMonths);

            // Calculate dates
            $startDate = Carbon::parse($request->start_date);
            $endDate = $startDate->copy()->addMonths($tenorMonths - 1)->endOfMonth();

            // Adjust last installment to ensure total matches target
            $totalWithoutLast = $monthlyDeposit * ($tenorMonths - 1);
            $lastInstallment = $targetAmount - $totalWithoutLast;

            return $this->successResponse([
                'target_amount' => (float) $targetAmount,
                'tenor_months' => $tenorMonths,
                'monthly_deposit' => (float) $monthlyDeposit,
                'last_installment' => (float) $lastInstallment,
                'start_date' => $startDate->format('Y-m-d'),
                'end_date' => $endDate->format('Y-m-d'),
                'total_obligations' => $tenorMonths,
                'first_due_date' => $startDate->format('Y-m-d'),
                'last_due_date' => $endDate->format('Y-m-d'),
            ], 'Kalkulasi tenor berhasil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menghitung tenor', $e);
        }
    }
}
