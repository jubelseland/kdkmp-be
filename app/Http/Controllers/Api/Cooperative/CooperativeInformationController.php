<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Cooperative;

use App\Http\Controllers\Controller;
use App\Http\Resources\Cooperative\CooperativeInformationResource;
use App\Services\CooperativeInformationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CooperativeInformationController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly CooperativeInformationService $informationService,
    ) {}

    /**
     * GET /api/cooperative/information
     */
    public function show(Request $request): JsonResponse
    {
        try {
            $cooperative = $request->user()->cooperative;

            if (! $cooperative) {
                return $this->notFoundResponse(
                    'Data koperasi tidak ditemukan',
                    'cooperative.not_found',
                );
            }

            return $this->resourceResponse(
                new CooperativeInformationResource($this->informationService->build($cooperative)),
                'Informasi koperasi berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil informasi koperasi', $e);
        }
    }
}
