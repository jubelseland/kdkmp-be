<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\LoanType;
use App\Models\MemberBankAccount;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class LoanController extends Controller
{
  /**
   * Get list of loan applications
   * 
   * @param Request $request
   * @return JsonResponse
   */
  public function index(Request $request): JsonResponse
  {
    try {
      $user = Auth::user();
      $member = $user->member;

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan',
        ], 404);
      }

      $perPage = $request->get('per_page', 15);
      $status = $request->get('status'); // pending, approved, rejected, disbursed, completed, cancelled

      $query = Loan::where('member_id', $member->id)
        ->with(['loanType', 'memberBankAccount'])
        ->orderBy('created_at', 'desc');

      if ($status) {
        $query->where('status', $status);
      }

      $loans = $query->paginate($perPage);

      $formattedLoans = $loans->map(function ($loan) {
        return [
          'id' => $loan->id,
          'loan_number' => $loan->loan_number,
          'loan_type' => [
            'id' => $loan->loanType->id,
            'name' => $loan->loanType->name,
            'code' => $loan->loanType->code,
          ],
          'amount' => (float) $loan->amount,
          'term_months' => $loan->term_months,
          'interest_rate' => round((float) $loan->interest_rate / 100, 4),
          'admin_fee' => (float) $loan->admin_fee,
          'total_loan_amount' => (float) $loan->total_loan_amount,
          'purpose' => $loan->purpose,
          'member_bank_account' => $loan->memberBankAccount ? [
            'id' => $loan->memberBankAccount->id,
            'bank_name' => $loan->memberBankAccount->bank_name,
            'account_number' => $loan->memberBankAccount->account_number,
            'account_holder_name' => $loan->memberBankAccount->account_holder_name,
          ] : null,
          'status' => $loan->status,
          'application_date' => $loan->application_date,
          'approval_date' => $loan->approval_date,
          'disbursement_date' => $loan->disbursement_date,
          'notes' => $loan->notes,
          'collateral_file' => $loan->collateral_file ? array_map(function ($file) {
            return [
              'filename' => basename($file),
              'url' => Storage::url($file),
              'path' => $file,
            ];
          }, $loan->collateral_file) : null,
        ];
      });

      return response()->json([
        'success' => true,
        'message' => 'Daftar pengajuan pinjaman berhasil diambil',
        'data' => [
          'loans' => $formattedLoans,
          'pagination' => [
            'current_page' => $loans->currentPage(),
            'last_page' => $loans->lastPage(),
            'per_page' => $loans->perPage(),
            'total' => $loans->total(),
            'from' => $loans->firstItem(),
            'to' => $loans->lastItem(),
          ],
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil daftar pengajuan pinjaman',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Get loan application detail by ID
   * 
   * @param int $id
   * @return JsonResponse
   */
  public function show(int $id): JsonResponse
  {
    try {
      $user = Auth::user();
      $member = $user->member;

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan',
        ], 404);
      }

      $loan = Loan::where('member_id', $member->id)
        ->with(['loanType', 'memberBankAccount', 'loanSchedules'])
        ->find($id);

      if (!$loan) {
        return response()->json([
          'success' => false,
          'message' => 'Pengajuan pinjaman tidak ditemukan',
        ], 404);
      }

      $data = [
        'id' => $loan->id,
        'loan_number' => $loan->loan_number,
        'loan_type' => [
          'id' => $loan->loanType->id,
          'name' => $loan->loanType->name,
          'code' => $loan->loanType->code,
          'description' => $loan->loanType->description,
        ],
        'amount' => (float) $loan->amount,
        'term_months' => $loan->term_months,
        'interest_rate' => round((float) $loan->interest_rate / 100, 4),
        'admin_fee' => (float) $loan->admin_fee,
        'total_loan_amount' => (float) $loan->total_loan_amount,
        'purpose' => $loan->purpose,
        'member_bank_account' => $loan->memberBankAccount ? [
          'id' => $loan->memberBankAccount->id,
          'bank_name' => $loan->memberBankAccount->bank_name,
          'account_number' => $loan->memberBankAccount->account_number,
          'account_holder_name' => $loan->memberBankAccount->account_holder_name,
        ] : null,
        'status' => $loan->status,
        'application_date' => $loan->application_date,
        'approval_date' => $loan->approval_date,
        'disbursement_date' => $loan->disbursement_date,
        'notes' => $loan->notes,
        'collateral_file' => $loan->collateral_file ? array_map(function ($file) {
          return [
            'filename' => basename($file),
            'url' => Storage::url($file),
            'path' => $file,
          ];
        }, $loan->collateral_file) : null,
        'loan_schedules' => $loan->loanSchedules->map(function ($schedule) {
          return [
            'id' => $schedule->id,
            'installment_number' => $schedule->installment_number,
            'due_date' => $schedule->due_date->format('Y-m-d'),
            'principal_amount' => (float) $schedule->principal_amount,
            'interest_amount' => (float) $schedule->interest_amount,
            'total_amount' => (float) $schedule->total_amount,
            'status' => $schedule->status,
            'paid_at' => $schedule->paid_at ? $schedule->paid_at->format('Y-m-d H:i:s') : null,
          ];
        }),
      ];

      return response()->json([
        'success' => true,
        'message' => 'Detail pengajuan pinjaman berhasil diambil',
        'data' => $data,
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil detail pengajuan pinjaman',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Create new loan application
   * 
   * @param Request $request
   * @return JsonResponse
   */
  public function store(Request $request): JsonResponse
  {
    try {
      $user = Auth::user();
      $member = $user->member;

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan',
        ], 404);
      }

      // Validate request
      $request->validate([
        'loan_type_id' => 'required|exists:loan_types,id',
        'amount' => 'required|numeric|min:1',
        'term_months' => 'required|integer|min:1|max:60',
        'purpose' => 'required|string|max:500',
        'member_bank_account_id' => 'required|exists:member_bank_accounts,id',
        'collateral_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120', // 5MB max
      ]);

      // Check if loan type exists and is active
      $loanType = LoanType::where('cooperative_id', $member->cooperative_id)
        ->where('is_active', true)
        ->find($request->loan_type_id);

      if (!$loanType) {
        return response()->json([
          'success' => false,
          'message' => 'Jenis pinjaman tidak ditemukan atau tidak aktif',
        ], 404);
      }

      // Validate amount range
      if ($request->amount < $loanType->min_amount || $request->amount > $loanType->max_amount) {
        return response()->json([
          'success' => false,
          'message' => "Jumlah pinjaman harus antara Rp " . number_format($loanType->min_amount, 0, ',', '.') . " - Rp " . number_format($loanType->max_amount, 0, ',', '.'),
        ], 400);
      }

      // Check if member bank account belongs to the member
      $memberBankAccount = MemberBankAccount::where('member_id', $member->id)
        ->where('is_active', true)
        ->find($request->member_bank_account_id);

      if (!$memberBankAccount) {
        return response()->json([
          'success' => false,
          'message' => 'Rekening bank tidak ditemukan atau tidak aktif',
        ], 404);
      }

      // Check if member has pending loan applications
      $pendingLoan = Loan::where('member_id', $member->id)
        ->whereIn('status', ['pending', 'approved'])
        ->first();

      if ($pendingLoan) {
        return response()->json([
          'success' => false,
          'message' => 'Anda masih memiliki pengajuan pinjaman yang sedang diproses',
        ], 400);
      }

      DB::beginTransaction();

      try {
        // Generate loan number
        $loanNumber = $this->generateLoanNumber($member->cooperative_id);

        // Calculate loan details
        $interestRate = $loanType->interest_rate / 100; // Convert percentage to decimal for calculation
        $monthlyInterest = $request->amount * $interestRate;
        $monthlyPrincipal = $request->amount / $request->term_months;
        $monthlyPayment = $monthlyInterest + $monthlyPrincipal;
        $totalPayment = $monthlyPayment * $request->term_months;

        // Handle collateral file upload
        $collateralFile = null;
        if ($request->hasFile('collateral_file')) {
          $file = $request->file('collateral_file');
          $fileName = 'collateral_' . $loanNumber . '_' . time() . '.' . $file->getClientOriginalExtension();
          $collateralFile = $file->storeAs('loan_collaterals', $fileName, 'public');
        }

        // Create loan application
        $loan = Loan::create([
          'cooperative_id' => $member->cooperative_id,
          'member_id' => $member->id,
          'loan_type_id' => $request->loan_type_id,
          'member_bank_account_id' => $request->member_bank_account_id,
          'loan_number' => $loanNumber,
          'amount' => $request->amount,
          'term_months' => $request->term_months,
          'interest_rate' => $loanType->interest_rate, // Store as percentage (2.0000)
          'admin_fee' => $loanType->admin_fee,
          'total_loan_amount' => $totalPayment,
          'application_date' => now()->toDateString(),
          'purpose' => $request->purpose,
          'collateral_file' => $collateralFile ? [$collateralFile] : null,
          'status' => 'pending',
        ]);

        DB::commit();

        return response()->json([
          'success' => true,
          'message' => 'Pengajuan pinjaman berhasil dibuat',
          'data' => [
            'id' => $loan->id,
            'loan_number' => $loan->loan_number,
            'amount' => (float) $loan->amount,
            'term_months' => $loan->term_months,
            'total_loan_amount' => (float) $loan->total_loan_amount,
            'status' => $loan->status,
            'application_date' => $loan->application_date,
          ],
        ], 201);
      } catch (\Exception $e) {
        DB::rollback();
        throw $e;
      }
    } catch (\Illuminate\Validation\ValidationException $e) {
      return response()->json([
        'success' => false,
        'message' => 'Data tidak valid',
        'errors' => $e->errors(),
      ], 422);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal membuat pengajuan pinjaman',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Update loan application
   * 
   * @param Request $request
   * @param int $id
   * @return JsonResponse
   */
  public function update(Request $request, int $id): JsonResponse
  {
    try {
      $user = Auth::user();
      $member = $user->member;

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan',
        ], 404);
      }

      $loan = Loan::where('member_id', $member->id)
        ->where('status', 'pending')
        ->find($id);

      if (!$loan) {
        return response()->json([
          'success' => false,
          'message' => 'Pengajuan pinjaman tidak ditemukan atau tidak dapat diubah',
        ], 404);
      }

      // Validate request
      $request->validate([
        'amount' => 'sometimes|numeric|min:1',
        'term_months' => 'sometimes|integer|min:1|max:60',
        'purpose' => 'sometimes|string|max:500',
        'member_bank_account_id' => 'sometimes|exists:member_bank_accounts,id',
        'collateral_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
      ]);

      DB::beginTransaction();

      try {
        // Update loan details if amount or term changed
        if ($request->has('amount') || $request->has('term_months')) {
          $amount = $request->get('amount', $loan->amount);
          $termMonths = $request->get('term_months', $loan->term_months);

          // Validate amount range
          if ($amount < $loan->loanType->min_amount || $amount > $loan->loanType->max_amount) {
            return response()->json([
              'success' => false,
              'message' => "Jumlah pinjaman harus antara Rp " . number_format($loan->loanType->min_amount, 0, ',', '.') . " - Rp " . number_format($loan->loanType->max_amount, 0, ',', '.'),
            ], 400);
          }

          // Recalculate loan details
          $interestRate = $loan->interest_rate / 100; // Convert percentage to decimal
          $monthlyInterest = $amount * $interestRate;
          $monthlyPrincipal = $amount / $termMonths;
          $monthlyPayment = $monthlyInterest + $monthlyPrincipal;
          $totalPayment = $monthlyPayment * $termMonths;

          $loan->update([
            'amount' => $amount,
            'term_months' => $termMonths,
            'total_loan_amount' => $totalPayment,
          ]);
        }

        // Update other fields
        $updateData = [];
        if ($request->has('purpose')) {
          $updateData['purpose'] = $request->purpose;
        }
        if ($request->has('member_bank_account_id')) {
          // Validate member bank account
          $memberBankAccount = MemberBankAccount::where('member_id', $member->id)
            ->where('is_active', true)
            ->find($request->member_bank_account_id);

          if (!$memberBankAccount) {
            return response()->json([
              'success' => false,
              'message' => 'Rekening bank tidak ditemukan atau tidak aktif',
            ], 404);
          }

          $updateData['member_bank_account_id'] = $request->member_bank_account_id;
        }

        // Handle collateral file upload
        if ($request->hasFile('collateral_file')) {
          // Delete old file if exists
          if ($loan->collateral_file) {
            foreach ($loan->collateral_file as $file) {
              Storage::disk('public')->delete($file);
            }
          }

          $file = $request->file('collateral_file');
          $fileName = 'collateral_' . $loan->loan_number . '_' . time() . '.' . $file->getClientOriginalExtension();
          $collateralFile = $file->storeAs('loan_collaterals', $fileName, 'public');
          $updateData['collateral_file'] = [$collateralFile];
        }

        if (!empty($updateData)) {
          $loan->update($updateData);
        }

        DB::commit();

        return response()->json([
          'success' => true,
          'message' => 'Pengajuan pinjaman berhasil diperbarui',
          'data' => [
            'id' => $loan->id,
            'loan_number' => $loan->loan_number,
            'amount' => (float) $loan->amount,
            'term_months' => $loan->term_months,
            'total_loan_amount' => (float) $loan->total_loan_amount,
            'status' => $loan->status,
            'updated_at' => $loan->updated_at->format('Y-m-d H:i:s'),
          ],
        ], 200);
      } catch (\Exception $e) {
        DB::rollback();
        throw $e;
      }
    } catch (\Illuminate\Validation\ValidationException $e) {
      return response()->json([
        'success' => false,
        'message' => 'Data tidak valid',
        'errors' => $e->errors(),
      ], 422);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal memperbarui pengajuan pinjaman',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Cancel loan application
   * 
   * @param int $id
   * @return JsonResponse
   */
  public function cancel(int $id): JsonResponse
  {
    try {
      $user = Auth::user();
      $member = $user->member;

      if (!$member) {
        return response()->json([
          'success' => false,
          'message' => 'Data anggota tidak ditemukan',
        ], 404);
      }

      $loan = Loan::where('member_id', $member->id)
        ->where('status', 'pending')
        ->find($id);

      if (!$loan) {
        return response()->json([
          'success' => false,
          'message' => 'Pengajuan pinjaman tidak ditemukan atau tidak dapat dibatalkan',
        ], 404);
      }

      $loan->update([
        'status' => 'cancelled',
      ]);

      return response()->json([
        'success' => true,
        'message' => 'Pengajuan pinjaman berhasil dibatalkan',
        'data' => [
          'id' => $loan->id,
          'loan_number' => $loan->loan_number,
          'status' => $loan->status,
          'cancelled_at' => $loan->updated_at->format('Y-m-d H:i:s'),
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal membatalkan pengajuan pinjaman',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Generate unique loan number
   * 
   * @param int $cooperativeId
   * @return string
   */
  private function generateLoanNumber(int $cooperativeId): string
  {
    $prefix = 'LOAN';
    $date = now()->format('Ymd');
    $random = strtoupper(substr(str_shuffle('ABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, 4));

    return $prefix . $date . $random;
  }
}
