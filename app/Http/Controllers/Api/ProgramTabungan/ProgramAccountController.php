<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\ProgramTabungan;

use App\Exceptions\ProgramOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProgramTabungan\IndexProgramAccountRequest;
use App\Http\Requests\ProgramTabungan\StoreProgramAccountRequest;
use App\Http\Resources\ProgramTabungan\ProgramAccountDetailResource;
use App\Http\Resources\ProgramTabungan\ProgramAccountResource;
use App\Repositories\Contracts\ProgramRepositoryInterface;
use App\Services\ProgramAccountCreationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProgramAccountController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ProgramAccountCreationService $creationService,
        private readonly ProgramRepositoryInterface $programRepository,
    ) {}

    public function store(StoreProgramAccountRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $user = $request->user();

            $account = $this->creationService->create($member, $user, $request->validated());

            $account->load([
                'programPackage.programType',
                'programPackage.partner',
                'programPackageVariant',
                'programObligations',
                'programTransactions',
            ]);

            return $this->createdResponse(
                new ProgramAccountDetailResource($account),
                'Pendaftaran program tabungan berhasil',
            );
        } catch (ProgramOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, null, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal membuat rekening program tabungan', $e);
        }
    }

    public function index(IndexProgramAccountRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $user = $request->user();

            if (! $member || ! $user) {
                return $this->errorResponse('Data anggota tidak ditemukan', 400, null, 'program.member_not_found');
            }

            if (! $user->cooperative_id) {
                return $this->errorResponse('User tidak memiliki cooperative_id', 400, null, 'program.cooperative_not_found');
            }

            $filters = $request->filters();
            $accounts = $this->programRepository->paginateAccounts(
                (int) $member->id,
                (int) $user->cooperative_id,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'accounts' => ProgramAccountResource::collection($accounts),
                ],
                $accounts,
                'Daftar rekening program tabungan berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar rekening program tabungan', $e);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $user = $request->user();

            if (! $member || ! $user) {
                return $this->errorResponse('Data anggota tidak ditemukan', 400, null, 'program.member_not_found');
            }

            $account = $this->programRepository->findAccountForMember(
                $id,
                (int) $member->id,
                (int) $user->cooperative_id,
                'show',
            );

            if (! $account) {
                return $this->notFoundResponse('Rekening program tabungan tidak ditemukan', 'program.account_not_found');
            }

            return $this->resourceResponse(new ProgramAccountDetailResource($account), 'Detail rekening program tabungan berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail rekening program tabungan', $e);
        }
    }

    public function dashboard(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $user = $request->user();

            if (! $member || ! $user) {
                return $this->errorResponse('Data anggota tidak ditemukan', 400, null, 'program.member_not_found');
            }

            $account = $this->programRepository->findAccountForMember(
                $id,
                (int) $member->id,
                (int) $user->cooperative_id,
                'dashboard',
            );

            if (! $account) {
                return $this->notFoundResponse('Rekening program tabungan tidak ditemukan', 'program.account_not_found');
            }

            $obligations = $account->programObligations;
            $currentObligation = $obligations
                ->whereIn('status', ['pending', 'overdue'])
                ->sortBy(
                    fn ($obligation) => sprintf('%04d-%02d', $obligation->period_year, $obligation->period_month)
                )
                ->first();

            $upcomingObligations = $obligations
                ->where('status', 'pending')
                ->sortBy(
                    fn ($obligation) => sprintf('%04d-%02d', $obligation->period_year, $obligation->period_month)
                )
                ->when($currentObligation, fn ($collection) => $collection->filter(
                    fn ($obligation) => $obligation->id !== $currentObligation->id
                ))
                ->take(2)
                ->values()
                ->map(function ($obligation) {
                    return [
                        'id' => $obligation->id,
                        'installment_number' => $obligation->installment_number,
                        'period_label' => $obligation->period_label,
                        'due_date' => $obligation->due_date?->format('Y-m-d'),
                        'obligated_amount' => (float) $obligation->obligated_amount,
                        'status' => $obligation->status,
                    ];
                });

            $overdueCount = $obligations->where('status', 'overdue')->count();

            return $this->successResponse([
                'account' => new ProgramAccountResource($account),
                'statistics' => [
                    'paid_obligations' => $account->paid_obligations_count,
                    'total_obligations' => $account->total_obligations_count,
                    'overdue_obligations' => $overdueCount,
                    'remaining_amount' => (float) $account->remaining_amount,
                ],
                'current_obligation' => $currentObligation ? [
                    'id' => $currentObligation->id,
                    'installment_number' => $currentObligation->installment_number,
                    'period_label' => $currentObligation->period_label,
                    'due_date' => $currentObligation->due_date?->format('Y-m-d'),
                    'obligated_amount' => (float) $currentObligation->obligated_amount,
                    'remaining_amount' => (float) $currentObligation->remaining_amount,
                    'status' => $currentObligation->status,
                ] : null,
                'upcoming_obligations' => $upcomingObligations,
                'recent_transactions' => $account->programTransactions->map(function ($transaction) {
                    return [
                        'id' => $transaction->id,
                        'reference_number' => $transaction->reference_number,
                        'transaction_type' => $transaction->transaction_type,
                        'amount' => (float) $transaction->amount,
                        'confirmation_status' => $transaction->confirmation_status,
                        'transaction_date' => $transaction->transaction_date?->format('Y-m-d'),
                    ];
                }),
            ], 'Dashboard rekening program tabungan berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil dashboard rekening program tabungan', $e);
        }
    }

    public function summary(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $user = $request->user();

            if (! $member || ! $user) {
                return $this->errorResponse('Data anggota tidak ditemukan', 400, null, 'program.member_not_found');
            }

            $account = $this->programRepository->findAccountForMember(
                $id,
                (int) $member->id,
                (int) $user->cooperative_id,
                'summary',
            );

            if (! $account) {
                return $this->notFoundResponse('Rekening program tabungan tidak ditemukan', 'program.account_not_found');
            }

            $nextObligation = $this->programRepository->findNextOpenObligation((int) $account->id);

            return $this->successResponse([
                'account_number' => $account->account_number,
                'program_package' => $account->programPackage?->name,
                'program_type' => $account->programPackage?->programType?->name,
                'status' => $account->status,
                'target_amount' => (float) $account->target_amount,
                'balance' => (float) $account->balance,
                'remaining_amount' => (float) $account->remaining_amount,
                'progress_percentage' => round((float) $account->progress_percentage, 2),
                'monthly_deposit' => (float) $account->monthly_deposit,
                'next_obligation' => $nextObligation ? [
                    'id' => $nextObligation->id,
                    'installment_number' => $nextObligation->installment_number,
                    'period_label' => $nextObligation->period_label,
                    'due_date' => $nextObligation->due_date?->format('Y-m-d'),
                    'remaining_amount' => (float) $nextObligation->remaining_amount,
                    'status' => $nextObligation->status,
                ] : null,
            ], 'Ringkasan rekening program tabungan berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil ringkasan rekening program tabungan', $e);
        }
    }
}
