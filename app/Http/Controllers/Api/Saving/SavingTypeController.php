<?php

namespace App\Http\Controllers\Api\Saving;

use App\Http\Controllers\Controller;
use App\Http\Resources\Saving\SavingTypeResource;
use App\Models\SavingType;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SavingTypeController extends Controller
{
    use ApiResponse;

    /**
     * Get list of saving types for the authenticated user's cooperative
     * GET /api/savings/types
     *
     * This endpoint is available to all authenticated users (including those who haven't verified as member yet)
     * It's used in the verify-member page to display dynamic saving amounts in terms and conditions
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            // Get cooperative_id from user
            // This works for both verified members and users in verification process
            $cooperativeId = $user->cooperative_id;

            if (! $cooperativeId) {
                return $this->notFoundResponse('Data koperasi tidak ditemukan');
            }

            $perPage = $request->get('per_page', 15);

            // Query saving types for the cooperative
            $query = SavingType::where('cooperative_id', $cooperativeId)
                ->where('is_active', true);

            // Optional filter by is_mandatory
            if ($request->has('is_mandatory')) {
                $query->where('is_mandatory', $request->boolean('is_mandatory'));
            }

            // Optional filter by is_withdrawable
            if ($request->has('is_withdrawable')) {
                $query->where('is_withdrawable', $request->boolean('is_withdrawable'));
            }

            // Get the results with pagination
            $savingTypes = $query->orderBy('is_mandatory', 'desc')
                ->orderBy('name', 'asc')
                ->paginate($perPage);

            return $this->successResponse(
                [
                    'saving_types' => SavingTypeResource::collection($savingTypes),
                ],
                'Daftar jenis simpanan berhasil diambil',
                200,
                [
                    'pagination' => $this->paginationFrom($savingTypes),
                ]
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar jenis simpanan', $e);
        }
    }
}
