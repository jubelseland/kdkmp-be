<?php

namespace App\Http\Controllers\Api\Report;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\SavingAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class ReportController extends Controller
{
    /**
     * Get summary report (total members, total savings, AD/ART info)
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function summary(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();
            $cooperativeId = $user->cooperative_id;

            if (!$cooperativeId) {
                return response()->json([
                    'success' => false,
                    'message' => 'User tidak terhubung dengan koperasi',
                ], 404);
            }

            $cooperative = $user->cooperative;

            if (!$cooperative) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data koperasi tidak ditemukan',
                ], 404);
            }

            // Get total members (active only)
            $totalMembers = Member::where('cooperative_id', $cooperativeId)
                ->where('membership_status', 'active')
                ->count();

            // Get total members by gender
            $totalMaleMember = Member::where('cooperative_id', $cooperativeId)
                ->where('membership_status', 'active')
                ->where('gender', 'male')
                ->count();

            $totalFemaleMember = Member::where('cooperative_id', $cooperativeId)
                ->where('membership_status', 'active')
                ->where('gender', 'female')
                ->count();

            // Get total savings from all saving accounts
            $totalSavings = SavingAccount::where('cooperative_id', $cooperativeId)
                ->sum('balance');

            // Format total savings to float
            $totalSavings = (float) $totalSavings;

            // Get savings by type (Dynamic - works with any saving types)
            $savingsByType = SavingAccount::join('saving_types', 'saving_accounts.saving_type_id', '=', 'saving_types.id')
                ->where('saving_accounts.cooperative_id', $cooperativeId)
                ->selectRaw('saving_types.id, saving_types.code, saving_types.name, SUM(saving_accounts.balance) as total_balance')
                ->groupBy('saving_types.id', 'saving_types.code', 'saving_types.name')
                ->get();

            // Format savings by type - Dynamic array
            $savingsByTypeFormatted = $savingsByType->map(function ($item) {
                return [
                    'id' => $item->id,
                    'code' => $item->code,
                    'name' => $item->name,
                    'total_balance' => (float) $item->total_balance,
                ];
            })->toArray();

            // Get AD file info
            $adFileUrl = null;
            $adFileExists = false;

            if ($cooperative->ad_file) {
                $adFileExists = Storage::disk('public')->exists($cooperative->ad_file);
                if ($adFileExists) {
                    $adFileUrl = asset('storage/' . $cooperative->ad_file);
                }
            }

            // Get ART file info
            $artFileUrl = null;
            $artFileExists = false;

            if ($cooperative->art_file) {
                $artFileExists = Storage::disk('public')->exists($cooperative->art_file);
                if ($artFileExists) {
                    $artFileUrl = asset('storage/' . $cooperative->art_file);
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Laporan berhasil diambil',
                'data' => [
                    'members' => [
                        'total' => $totalMembers,
                        'male' => $totalMaleMember,
                        'female' => $totalFemaleMember,
                    ],
                    'savings' => [
                        'total' => $totalSavings,
                        'by_type' => $savingsByTypeFormatted,
                    ],
                    'cooperative' => [
                        'id' => $cooperative->id,
                        'name' => $cooperative->name,
                        'legal_number' => $cooperative->legal_number,
                        'address' => $cooperative->address,
                        'phone' => $cooperative->phone,
                        'email' => $cooperative->email,
                        'established_date' => $cooperative->established_date ? $cooperative->established_date->format('Y-m-d') : null,
                        'logo' => $cooperative->logo ? asset('storage/' . $cooperative->logo) : null,
                    ],
                    'ad' => [
                        'file_exists' => $adFileExists,
                        'file_url' => $adFileUrl,
                        'file_name' => $cooperative->ad_file ? basename($cooperative->ad_file) : null,
                    ],
                    'art' => [
                        'file_exists' => $artFileExists,
                        'file_url' => $artFileUrl,
                        'file_name' => $cooperative->art_file ? basename($cooperative->art_file) : null,
                    ],
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan server: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get all transactions for authenticated member
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function getAllTransactions(Request $request): JsonResponse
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

            // Get query parameters
            $perPage = $request->get('per_page', 15);
            $type = $request->get('type'); // savings, loans, orders, withdrawals
            $status = $request->get('status');
            $dateFrom = $request->get('date_from');
            $dateTo = $request->get('date_to');

            $transactions = collect();

            // Get Saving Transactions
            if (!$type || $type === 'savings') {
                $savingTransactions = \App\Models\SavingTransaction::with(['savingAccount.savingType', 'paymentMethod'])
                    ->whereHas('savingAccount', function ($q) use ($member) {
                        $q->where('member_id', $member->id);
                    })
                    ->where('cooperative_id', $user->cooperative_id)
                    ->when($status, function ($q) use ($status) {
                        $q->where('confirmation_status', $status);
                    })
                    ->when($dateFrom, function ($q) use ($dateFrom) {
                        $q->where('transaction_date', '>=', $dateFrom);
                    })
                    ->when($dateTo, function ($q) use ($dateTo) {
                        $q->where('transaction_date', '<=', $dateTo);
                    })
                    ->get()
                    ->map(function ($transaction) {
                        return [
                            'id' => $transaction->id,
                            'type' => 'savings',
                            'type_label' => 'Simpanan',
                            'reference_number' => $transaction->reference_number,
                            'amount' => (float) $transaction->amount,
                            'description' => $transaction->description ?? $transaction->savingAccount->savingType->name,
                            'status' => $transaction->confirmation_status,
                            'status_label' => $this->getStatusLabel($transaction->confirmation_status),
                            'transaction_date' => $transaction->transaction_date->format('Y-m-d'),
                            'created_at' => $transaction->created_at->toISOString(),
                        ];
                    });

                $transactions = $transactions->merge($savingTransactions);
            }

            // Get Loan Payments
            if (!$type || $type === 'loans') {
                $loanPayments = \App\Models\LoanPayment::with(['loan.loanType', 'paymentMethod'])
                    ->whereHas('loan', function ($q) use ($member) {
                        $q->where('member_id', $member->id);
                    })
                    ->where('cooperative_id', $user->cooperative_id)
                    ->when($status, function ($q) use ($status) {
                        $q->where('status', $status);
                    })
                    ->when($dateFrom, function ($q) use ($dateFrom) {
                        $q->where('payment_date', '>=', $dateFrom);
                    })
                    ->when($dateTo, function ($q) use ($dateTo) {
                        $q->where('payment_date', '<=', $dateTo);
                    })
                    ->get()
                    ->map(function ($payment) {
                        return [
                            'id' => $payment->id,
                            'type' => 'loan_payment',
                            'type_label' => 'Pembayaran Pinjaman',
                            'reference_number' => $payment->reference_number,
                            'amount' => (float) $payment->amount,
                            'description' => 'Pembayaran Angsuran - ' . $payment->loan->loanType->name,
                            'status' => $payment->status,
                            'status_label' => $this->getStatusLabel($payment->status),
                            'transaction_date' => $payment->payment_date->format('Y-m-d'),
                            'created_at' => $payment->created_at->toISOString(),
                        ];
                    });

                $transactions = $transactions->merge($loanPayments);
            }

            // Get Orders
            if (!$type || $type === 'orders') {
                $orders = \App\Models\Order::with(['paymentMethod'])
                    ->where('member_id', $member->id)
                    ->where('cooperative_id', $user->cooperative_id)
                    ->when($status, function ($q) use ($status) {
                        $q->where('status', $status);
                    })
                    ->when($dateFrom, function ($q) use ($dateFrom) {
                        $q->where('order_date', '>=', $dateFrom);
                    })
                    ->when($dateTo, function ($q) use ($dateTo) {
                        $q->where('order_date', '<=', $dateTo);
                    })
                    ->get()
                    ->map(function ($order) {
                        return [
                            'id' => $order->id,
                            'type' => 'order',
                            'type_label' => 'Belanja',
                            'reference_number' => $order->order_number,
                            'amount' => (float) $order->total_amount,
                            'description' => 'Pesanan Marketplace',
                            'status' => $order->status,
                            'status_label' => $this->getOrderStatusLabel($order->status),
                            'transaction_date' => $order->order_date->format('Y-m-d'),
                            'created_at' => $order->created_at->toISOString(),
                        ];
                    });

                $transactions = $transactions->merge($orders);
            }

            // Get Withdrawals
            if (!$type || $type === 'withdrawals') {
                $withdrawals = \App\Models\SavingWithdrawal::with(['savingAccount.savingType', 'memberBankAccount'])
                    ->where('member_id', $member->id)
                    ->where('cooperative_id', $user->cooperative_id)
                    ->when($status, function ($q) use ($status) {
                        $q->where('status', $status);
                    })
                    ->when($dateFrom, function ($q) use ($dateFrom) {
                        $q->where('request_date', '>=', $dateFrom);
                    })
                    ->when($dateTo, function ($q) use ($dateTo) {
                        $q->where('request_date', '<=', $dateTo);
                    })
                    ->get()
                    ->map(function ($withdrawal) {
                        return [
                            'id' => $withdrawal->id,
                            'type' => 'withdrawal',
                            'type_label' => 'Penarikan Simpanan',
                            'reference_number' => $withdrawal->bank_reference_number,
                            'amount' => (float) $withdrawal->amount,
                            'description' => 'Penarikan - ' . $withdrawal->savingAccount->savingType->name,
                            'status' => $withdrawal->status,
                            'status_label' => $this->getWithdrawalStatusLabel($withdrawal->status),
                            'transaction_date' => $withdrawal->request_date->format('Y-m-d'),
                            'created_at' => $withdrawal->created_at->toISOString(),
                        ];
                    });

                $transactions = $transactions->merge($withdrawals);
            }

            // Sort by transaction_date descending
            $transactions = $transactions->sortByDesc('transaction_date')->values();

            // Manual pagination
            $total = $transactions->count();
            $page = $request->get('page', 1);
            $offset = ($page - 1) * $perPage;
            $paginatedTransactions = $transactions->slice($offset, $perPage)->values();

            return response()->json([
                'success' => true,
                'message' => 'Daftar transaksi berhasil diambil',
                'data' => $paginatedTransactions,
                'meta' => [
                    'current_page' => (int) $page,
                    'last_page' => (int) ceil($total / $perPage),
                    'per_page' => (int) $perPage,
                    'total' => $total,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil daftar transaksi',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Download AD file
     *
     * @param Request $request
     * @return JsonResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function downloadAd(Request $request)
    {
        try {
            $user = Auth::user();
            $cooperativeId = $user->cooperative_id;

            if (!$cooperativeId) {
                return response()->json([
                    'success' => false,
                    'message' => 'User tidak terhubung dengan koperasi',
                ], 404);
            }

            $cooperative = $user->cooperative;

            if (!$cooperative) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data koperasi tidak ditemukan',
                ], 404);
            }

            if (!$cooperative->ad_file) {
                return response()->json([
                    'success' => false,
                    'message' => 'File AD tidak tersedia',
                ], 404);
            }

            // Check if file exists
            if (!Storage::disk('public')->exists($cooperative->ad_file)) {
                return response()->json([
                    'success' => false,
                    'message' => 'File AD tidak ditemukan di server',
                ], 404);
            }

            // Get file path
            $filePath = Storage::disk('public')->path($cooperative->ad_file);
            $fileName = 'AD_' . str_replace(' ', '_', $cooperative->name) . '.pdf';

            // Return file download response
            return response()->download($filePath, $fileName, [
                'Content-Type' => 'application/pdf',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan server: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Download ART file
     *
     * @param Request $request
     * @return JsonResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function downloadArt(Request $request)
    {
        try {
            $user = Auth::user();
            $cooperativeId = $user->cooperative_id;

            if (!$cooperativeId) {
                return response()->json([
                    'success' => false,
                    'message' => 'User tidak terhubung dengan koperasi',
                ], 404);
            }

            $cooperative = $user->cooperative;

            if (!$cooperative) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data koperasi tidak ditemukan',
                ], 404);
            }

            if (!$cooperative->art_file) {
                return response()->json([
                    'success' => false,
                    'message' => 'File ART tidak tersedia',
                ], 404);
            }

            // Check if file exists
            if (!Storage::disk('public')->exists($cooperative->art_file)) {
                return response()->json([
                    'success' => false,
                    'message' => 'File ART tidak ditemukan di server',
                ], 404);
            }

            // Get file path
            $filePath = Storage::disk('public')->path($cooperative->art_file);
            $fileName = 'ART_' . str_replace(' ', '_', $cooperative->name) . '.pdf';

            // Return file download response
            return response()->download($filePath, $fileName, [
                'Content-Type' => 'application/pdf',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan server: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Download AD/ART file (deprecated - kept for backward compatibility)
     * Use downloadAd() or downloadArt() instead
     *
     * @param Request $request
     * @return JsonResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function downloadAdArt(Request $request)
    {
        // For backward compatibility, try to download AD file first
        return $this->downloadAd($request);
    }

    /**
     * Helper method to get status label
     */
    private function getStatusLabel(string $status): string
    {
        $labels = [
            'pending' => 'Menunggu Konfirmasi',
            'confirmed' => 'Dikonfirmasi',
            'rejected' => 'Ditolak',
        ];

        return $labels[$status] ?? ucfirst($status);
    }

    /**
     * Helper method to get order status label
     */
    private function getOrderStatusLabel(string $status): string
    {
        $labels = [
            'pending' => 'Menunggu Konfirmasi',
            'confirmed' => 'Dikonfirmasi',
            'processing' => 'Diproses',
            'shipped' => 'Dikirim',
            'delivered' => 'Terkirim',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
        ];

        return $labels[$status] ?? ucfirst($status);
    }

    /**
     * Helper method to get withdrawal status label
     */
    private function getWithdrawalStatusLabel(string $status): string
    {
        $labels = [
            'requested' => 'Diajukan',
            'approved' => 'Disetujui',
            'rejected' => 'Ditolak',
            'disbursed' => 'Dicairkan',
            'cancelled' => 'Dibatalkan',
        ];

        return $labels[$status] ?? ucfirst($status);
    }
}
