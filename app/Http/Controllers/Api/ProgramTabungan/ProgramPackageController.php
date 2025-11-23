<?php

namespace App\Http\Controllers\Api\ProgramTabungan;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProgramTabungan\CalculateTenorRequest;
use App\Http\Resources\ProgramTabungan\ProgramPackageResource;
use App\Models\ProgramPackage;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProgramPackageController extends Controller
{
  /**
   * Get list of active program packages
   * GET /api/program-packages
   *
   * @param Request $request
   * @return JsonResponse
   */
  public function index(Request $request): JsonResponse
  {
    try {
      $user = Auth::user();
      $cooperativeId = $user?->cooperative_id;

      if (!$cooperativeId) {
        return response()->json([
          'success' => false,
          'message' => 'Cooperative tidak ditemukan',
        ], 400);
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

      return response()->json([
        'success' => true,
        'message' => 'Daftar paket program tabungan berhasil diambil',
        'data' => [
          'packages' => ProgramPackageResource::collection($packages),
          'pagination' => [
            'current_page' => $packages->currentPage(),
            'last_page' => $packages->lastPage(),
            'per_page' => $packages->perPage(),
            'total' => $packages->total(),
            'from' => $packages->firstItem(),
            'to' => $packages->lastItem(),
          ],
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil daftar paket program tabungan',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Get program package detail by ID
   * GET /api/program-packages/{id}
   *
   * @param Request $request
   * @param int $id
   * @return JsonResponse
   */
  public function show(Request $request, int $id): JsonResponse
  {
    try {
      $user = Auth::user();
      $cooperativeId = $user?->cooperative_id;

      if (!$cooperativeId) {
        return response()->json([
          'success' => false,
          'message' => 'Cooperative tidak ditemukan',
        ], 400);
      }

      $package = ProgramPackage::where('cooperative_id', $cooperativeId)
        ->where('is_active', true)
        ->with(['programType:id,code,name,icon', 'partner:id,name,phone,email', 'variants'])
        ->find($id);

      if (!$package) {
        return response()->json([
          'success' => false,
          'message' => 'Paket program tabungan tidak ditemukan',
        ], 404);
      }

      return response()->json([
        'success' => true,
        'message' => 'Detail paket program tabungan berhasil diambil',
        'data' => new ProgramPackageResource($package),
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil detail paket program tabungan',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Calculate tenor preview (monthly deposit, end date, etc.)
   * POST /api/program-packages/{id}/calculate-tenor
   *
   * @param CalculateTenorRequest $request
   * @param int $id
   * @return JsonResponse
   */
  public function calculateTenor(CalculateTenorRequest $request, int $id): JsonResponse
  {
    try {
      $user = Auth::user();
      $cooperativeId = $user?->cooperative_id;

      if (!$cooperativeId) {
        return response()->json([
          'success' => false,
          'message' => 'Cooperative tidak ditemukan',
        ], 400);
      }

      $package = ProgramPackage::where('cooperative_id', $cooperativeId)
        ->where('is_active', true)
        ->with('variants')
        ->find($id);

      if (!$package) {
        return response()->json([
          'success' => false,
          'message' => 'Paket program tabungan tidak ditemukan',
        ], 404);
      }

      // Get target amount
      $targetAmount = $package->price;
      if ($request->program_package_variant_id) {
        $variant = $package->variants->find($request->program_package_variant_id);
        if (!$variant) {
          return response()->json([
            'success' => false,
            'message' => 'Varian paket tidak ditemukan',
          ], 404);
        }
        $targetAmount = $variant->price;
      }

      // Validate tenor
      $tenorMonths = $request->tenor_months;
      if ($tenorMonths < 6 || $tenorMonths > 60) {
        return response()->json([
          'success' => false,
          'message' => 'Tenor harus antara 6 sampai 60 bulan',
        ], 400);
      }

      // Calculate monthly deposit
      $monthlyDeposit = ceil($targetAmount / $tenorMonths);

      // Calculate dates
      $startDate = Carbon::parse($request->start_date);
      $endDate = $startDate->copy()->addMonths($tenorMonths - 1)->endOfMonth();

      // Adjust last installment to ensure total matches target
      $totalWithoutLast = $monthlyDeposit * ($tenorMonths - 1);
      $lastInstallment = $targetAmount - $totalWithoutLast;

      return response()->json([
        'success' => true,
        'message' => 'Kalkulasi tenor berhasil',
        'data' => [
          'target_amount' => (float) $targetAmount,
          'tenor_months' => $tenorMonths,
          'monthly_deposit' => (float) $monthlyDeposit,
          'last_installment' => (float) $lastInstallment,
          'start_date' => $startDate->format('Y-m-d'),
          'end_date' => $endDate->format('Y-m-d'),
          'total_obligations' => $tenorMonths,
          'first_due_date' => $startDate->format('Y-m-d'),
          'last_due_date' => $endDate->format('Y-m-d'),
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal menghitung tenor',
        'error' => $e->getMessage(),
      ], 500);
    }
  }
}
