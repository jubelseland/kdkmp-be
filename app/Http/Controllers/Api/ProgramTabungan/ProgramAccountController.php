<?php

namespace App\Http\Controllers\Api\ProgramTabungan;

use App\Exceptions\ProgramOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProgramTabungan\StoreProgramAccountRequest;
use App\Http\Resources\ProgramTabungan\ProgramAccountDetailResource;
use App\Http\Resources\ProgramTabungan\ProgramAccountResource;
use App\Models\ProgramAccount;
use App\Services\ProgramAccountCreationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProgramAccountController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ProgramAccountCreationService $creationService,
    ) {}

    /**
     * Create new program account (open tabungan).
     */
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

    /**
     * Get list of program accounts for authenticated member.
     */
    public function index(Request $request): JsonResponse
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

            $perPage = $request->get('per_page', 15);
            $status = $request->get('status');
            $programPackageId = $request->get('program_package_id');

            $query = ProgramAccount::with([
                'programPackage:id,program_type_id,name,partner_id',
                'programPackage.programType:id,code,name,icon',
                'programPackageVariant:id,program_package_id,name,price',
            ])
                ->where('cooperative_id', $user->cooperative_id)
                ->where('member_id', $member->id)
                ->whereHas('programPackage') // Pastikan programPackage ada
                ->orderByDesc('created_at');

            if ($status) {
                $query->where('status', $status);
            }

            if ($programPackageId) {
                $query->where('program_package_id', $programPackageId);
            }

            $accounts = $query->paginate($perPage);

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

    /**
     * Get program account detail.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $user = $request->user();

            if (! $member || ! $user) {
                return $this->errorResponse('Data anggota tidak ditemukan', 400, null, 'program.member_not_found');
            }

            $account = ProgramAccount::with([
                'programPackage.programType',
                'programPackage.partner',
                'programPackageVariant',
                'programObligations' => fn ($query) => $query
                    ->orderBy('period_year')
                    ->orderBy('period_month'),
                'programTransactions' => fn ($query) => $query
                    ->whereNull('deleted_at')
                    ->orderByDesc('transaction_date')
                    ->orderByDesc('id')
                    ->limit(5),
            ])
                ->where('cooperative_id', $user->cooperative_id)
                ->where('member_id', $member->id)
                ->find($id);

            if (! $account) {
                return $this->notFoundResponse('Rekening program tabungan tidak ditemukan', 'program.account_not_found');
            }

            return $this->resourceResponse(new ProgramAccountDetailResource($account), 'Detail rekening program tabungan berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail rekening program tabungan', $e);
        }
    }

    /**
     * Get dashboard data for a program account.
     */
    public function dashboard(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $user = $request->user();

            if (! $member || ! $user) {
                return $this->errorResponse('Data anggota tidak ditemukan', 400, null, 'program.member_not_found');
            }

            $account = ProgramAccount::with([
                'programPackage.programType',
                'programPackageVariant',
                'programObligations' => fn ($query) => $query
                    ->orderBy('period_year')
                    ->orderBy('period_month'),
                'programTransactions' => fn ($query) => $query
                    ->whereNull('deleted_at')
                    ->orderByDesc('transaction_date')
                    ->orderByDesc('id')
                    ->limit(7),
            ])
                ->where('cooperative_id', $user->cooperative_id)
                ->where('member_id', $member->id)
                ->find($id);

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

    /**
     * Get quick summary for a program account.
     */
    public function summary(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $user = $request->user();

            if (! $member || ! $user) {
                return $this->errorResponse('Data anggota tidak ditemukan', 400, null, 'program.member_not_found');
            }

            $account = ProgramAccount::with('programPackage:id,name,program_type_id', 'programPackage.programType:id,code,name')
                ->where('cooperative_id', $user->cooperative_id)
                ->where('member_id', $member->id)
                ->find($id);

            if (! $account) {
                return $this->notFoundResponse('Rekening program tabungan tidak ditemukan', 'program.account_not_found');
            }

            $nextObligation = $account->programObligations()
                ->whereIn('status', ['pending', 'overdue'])
                ->orderBy('period_year')
                ->orderBy('period_month')
                ->first();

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
