<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Saving;

use App\Http\Controllers\Controller;
use App\Http\Requests\Saving\IndexSavingTypeRequest;
use App\Http\Resources\Saving\SavingTypeResource;
use App\Repositories\Contracts\SavingRepositoryInterface;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

class SavingTypeController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly SavingRepositoryInterface $savingRepository,
    ) {}

    /**
     * Get list of saving types for the authenticated user's cooperative
     * GET /api/savings/types
     */
    public function index(IndexSavingTypeRequest $request): JsonResponse
    {
        try {
            $user = $request->user();
            $cooperativeId = $user->cooperative_id;

            if (! $cooperativeId) {
                return $this->notFoundResponse('Data koperasi tidak ditemukan', 'saving.cooperative_not_found');
            }

            $filters = $request->filters();

            $savingTypes = $this->savingRepository->getPaginatedTypes(
                (int) $cooperativeId,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'saving_types' => SavingTypeResource::collection($savingTypes),
                ],
                $savingTypes,
                'Daftar jenis simpanan berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar jenis simpanan', $e);
        }
    }
}
