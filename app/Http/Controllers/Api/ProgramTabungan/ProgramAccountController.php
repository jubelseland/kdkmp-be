<?php

namespace App\Http\Controllers\Api\ProgramTabungan;

use App\Helpers\NumberGenerator;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProgramTabungan\StoreProgramAccountRequest;
use App\Http\Resources\ProgramTabungan\ProgramAccountDetailResource;
use App\Http\Resources\ProgramTabungan\ProgramAccountResource;
use App\Models\ProgramAccount;
use App\Models\ProgramObligation;
use App\Models\ProgramPackage;
use App\Models\ProgramPackageVariant;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProgramAccountController extends Controller
{
    use ApiResponse;

    /**
     * Create new program account (open tabungan).
     */
    public function store(StoreProgramAccountRequest $request): JsonResponse
    {
        $member = $request->attributes->get('member');
        $user = $request->user();

        if (! $member || ! $user) {
            return $this->errorResponse('Data anggota tidak ditemukan', 400);
        }

        $data = $request->validated();

        $package = ProgramPackage::with('programType')
            ->where('cooperative_id', $user->cooperative_id)
            ->where('is_active', true)
            ->find($data['program_package_id']);

        if (! $package) {
            return $this->notFoundResponse('Paket tabungan tidak ditemukan atau tidak aktif');
        }

        if (! $package->programType) {
            return $this->errorResponse('Paket tabungan tidak memiliki jenis program yang valid', 400);
        }

        $variant = null;
        if (! empty($data['program_package_variant_id'])) {
            $variant = ProgramPackageVariant::where('program_package_id', $package->id)
                ->find($data['program_package_variant_id']);

            if (! $variant) {
                return $this->notFoundResponse('Varian paket tidak valid');
            }
        }

        $targetAmount = $variant ? (float) $variant->price : (float) $package->price;
        $tenorMonths = (int) $data['tenor_months'];
        $startDate = Carbon::parse($data['start_date'])->startOfDay();
        $endDate = $startDate->copy()->addMonths($tenorMonths);

        $monthlyDeposit = ceil($targetAmount / $tenorMonths);
        $remainingAmount = $targetAmount - ($monthlyDeposit * $tenorMonths);

        try {
            $account = DB::transaction(function () use (
                $user,
                $member,
                $package,
                $variant,
                $targetAmount,
                $tenorMonths,
                $startDate,
                $endDate,
                $monthlyDeposit,
                $remainingAmount
            ) {
                $account = ProgramAccount::create([
                    'cooperative_id' => $user->cooperative_id,
                    'member_id' => $member->id,
                    'program_package_id' => $package->id,
                    'program_package_variant_id' => $variant?->id,
                    'account_number' => NumberGenerator::generateProgramAccountNumber($package->id),
                    'target_amount' => $targetAmount,
                    'tenor_months' => $tenorMonths,
                    'monthly_deposit' => $monthlyDeposit,
                    'start_date' => $startDate->format('Y-m-d'),
                    'end_date' => $endDate->format('Y-m-d'),
                    'status' => 'saving',
                    'balance' => 0,
                ]);

                for ($i = 0; $i < $tenorMonths; $i++) {
                    $periodDate = $startDate->copy()->addMonths($i);
                    $dueDate = $periodDate->copy()->startOfMonth()->addMonth();
                    $obligatedAmount = $monthlyDeposit;

                    if ($i === $tenorMonths - 1) {
                        $obligatedAmount += $remainingAmount;
                    }

                    ProgramObligation::create([
                        'cooperative_id' => $account->cooperative_id,
                        'program_account_id' => $account->id,
                        'installment_number' => $i + 1,
                        'period_year' => $periodDate->year,
                        'period_month' => $periodDate->month,
                        'obligated_amount' => $obligatedAmount,
                        'paid_amount' => 0,
                        'remaining_amount' => $obligatedAmount,
                        'due_date' => $dueDate,
                        'status' => 'pending',
                    ]);
                }

                return $account;
            });

            $account->load([
                'programPackage.programType',
                'programPackage.partner',
                'programPackageVariant',
                'programObligations',
                'programTransactions',
            ]);

            return $this->createdResponse(new ProgramAccountDetailResource($account), 'Pendaftaran program tabungan berhasil');
        } catch (\Exception $e) {
            Log::error('Error creating program account', [
                'trace' => $e->getTraceAsString(),
                'request_data' => $request->all(),
            ]);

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
                return $this->errorResponse('Data anggota tidak ditemukan', 400);
            }

            if (! $user->cooperative_id) {
                return $this->errorResponse('User tidak memiliki cooperative_id', 400);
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

            return $this->successResponse(
                [
                    'accounts' => ProgramAccountResource::collection($accounts),
                ],
                'Daftar rekening program tabungan berhasil diambil',
                200,
                [
                    'pagination' => $this->paginationFrom($accounts),
                ]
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
                return $this->errorResponse('Data anggota tidak ditemukan', 400);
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
                return $this->notFoundResponse('Rekening program tabungan tidak ditemukan');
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
                return $this->errorResponse('Data anggota tidak ditemukan', 400);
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
                return $this->notFoundResponse('Rekening program tabungan tidak ditemukan');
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
                return $this->errorResponse('Data anggota tidak ditemukan', 400);
            }

            $account = ProgramAccount::with('programPackage:id,name,program_type_id', 'programPackage.programType:id,code,name')
                ->where('cooperative_id', $user->cooperative_id)
                ->where('member_id', $member->id)
                ->find($id);

            if (! $account) {
                return $this->notFoundResponse('Rekening program tabungan tidak ditemukan');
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
