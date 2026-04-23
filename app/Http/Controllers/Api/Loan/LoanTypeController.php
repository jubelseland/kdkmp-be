<?php

namespace App\Http\Controllers\Api\Loan;

use App\Http\Controllers\Controller;
use App\Http\Resources\Loan\LoanTypeResource;
use App\Models\LoanType;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LoanTypeController extends Controller
{
    use ApiResponse;

    /**
     * Get list of loan types (using Resource)
     */
    public function index(Request $request): JsonResponse
    {
        try {
            // Member is injected by EnsureMemberExists middleware
            $member = $request->attributes->get('member');

            $perPage = $request->get('per_page', 15);
            $status = $request->get('status'); // active, inactive, all

            $query = LoanType::where('cooperative_id', $member->cooperative_id)
                ->orderBy('name');

            if ($status === 'active') {
                $query->where('is_active', true);
            } elseif ($status === 'inactive') {
                $query->where('is_active', false);
            }

            $loanTypes = $query->paginate($perPage);

            return $this->successResponse(
                [
                    'loan_types' => LoanTypeResource::collection($loanTypes),
                ],
                'Daftar jenis pinjaman berhasil diambil',
                200,
                [
                    'pagination' => $this->paginationFrom($loanTypes),
                ]
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar jenis pinjaman', $e);
        }
    }

    /**
     * Get loan type detail by ID (using Resource)
     */
    public function show(Request $request, int $id): JsonResponse
    {
        try {
            // Member is injected by EnsureMemberExists middleware
            $member = $request->attributes->get('member');

            $loanType = LoanType::where('cooperative_id', $member->cooperative_id)
                ->find($id);

            if (! $loanType) {
                return $this->notFoundResponse('Jenis pinjaman tidak ditemukan');
            }

            return $this->resourceResponse(new LoanTypeResource($loanType), 'Detail jenis pinjaman berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail jenis pinjaman', $e);
        }
    }
}
