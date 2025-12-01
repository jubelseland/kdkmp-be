<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Models\MemberResignation;
use App\Services\MemberResignationService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class MemberResignationController extends Controller
{
    protected $resignationService;

    public function __construct(MemberResignationService $resignationService)
    {
        $this->resignationService = $resignationService;
    }

    /**
     * Get list of resignation requests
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
            $status = $request->get('status');

            $query = MemberResignation::where('member_id', $member->id)
                ->with(['approvedBy'])
                ->orderBy('created_at', 'desc');

            if ($status) {
                $query->where('status', $status);
            }

            $resignations = $query->paginate($perPage);

            $formattedResignations = $resignations->map(function ($resignation) {
                return [
                    'id' => $resignation->id,
                    'resignation_number' => $resignation->resignation_number,
                    'reason' => $resignation->reason,
                    'status' => $resignation->status,
                    'request_date' => $resignation->request_date->format('Y-m-d'),
                    'approval_date' => $resignation->approval_date?->format('Y-m-d'),
                    'approval_notes' => $resignation->approval_notes,
                    'resign_date' => $resignation->resign_date?->format('Y-m-d'),
                    'approved_by' => $resignation->approvedBy ? [
                        'id' => $resignation->approvedBy->id,
                        'name' => $resignation->approvedBy->name,
                    ] : null,
                    'created_at' => $resignation->created_at->format('Y-m-d H:i:s'),
                    'updated_at' => $resignation->updated_at->format('Y-m-d H:i:s'),
                ];
            });

            return response()->json([
                'success' => true,
                'message' => 'Daftar pengajuan pengunduran diri berhasil diambil',
                'data' => [
                    'resignations' => $formattedResignations,
                    'pagination' => [
                        'current_page' => $resignations->currentPage(),
                        'last_page' => $resignations->lastPage(),
                        'per_page' => $resignations->perPage(),
                        'total' => $resignations->total(),
                        'from' => $resignations->firstItem(),
                        'to' => $resignations->lastItem(),
                    ],
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil daftar pengajuan pengunduran diri',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get resignation detail by ID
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

            $resignation = MemberResignation::where('member_id', $member->id)
                ->with(['approvedBy', 'member'])
                ->find($id);

            if (!$resignation) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pengajuan pengunduran diri tidak ditemukan',
                ], 404);
            }

            return response()->json([
                'success' => true,
                'message' => 'Detail pengajuan pengunduran diri berhasil diambil',
                'data' => [
                    'id' => $resignation->id,
                    'resignation_number' => $resignation->resignation_number,
                    'reason' => $resignation->reason,
                    'status' => $resignation->status,
                    'request_date' => $resignation->request_date->format('Y-m-d'),
                    'approval_date' => $resignation->approval_date?->format('Y-m-d'),
                    'approval_notes' => $resignation->approval_notes,
                    'resign_date' => $resignation->resign_date?->format('Y-m-d'),
                    'approved_by' => $resignation->approvedBy ? [
                        'id' => $resignation->approvedBy->id,
                        'name' => $resignation->approvedBy->name,
                    ] : null,
                    'member' => [
                        'id' => $resignation->member->id,
                        'member_number' => $resignation->member->member_number,
                        'full_name' => $resignation->member->full_name,
                    ],
                    'created_at' => $resignation->created_at->format('Y-m-d H:i:s'),
                    'updated_at' => $resignation->updated_at->format('Y-m-d H:i:s'),
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil detail pengajuan pengunduran diri',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Create new resignation request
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

            // Validate input
            $validator = Validator::make($request->all(), [
                'reason' => ['required', 'string', 'min:10', 'max:1000'],
            ], [
                'reason.required' => 'Alasan pengunduran diri wajib diisi',
                'reason.string' => 'Alasan pengunduran diri harus berupa teks',
                'reason.min' => 'Alasan pengunduran diri minimal 10 karakter',
                'reason.max' => 'Alasan pengunduran diri maksimal 1000 karakter',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data tidak valid',
                    'errors' => $validator->errors(),
                ], 422);
            }

            // Check if member already has pending resignation
            $pendingResignation = MemberResignation::where('member_id', $member->id)
                ->where('status', 'pending')
                ->first();

            if ($pendingResignation) {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda masih memiliki pengajuan pengunduran diri yang sedang diproses',
                ], 400);
            }

            // Check if member is already resigned
            if ($member->membership_status === 'resigned') {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda sudah mengundurkan diri',
                ], 400);
            }

            // Create resignation request with retry mechanism to handle duplicate key errors
            $maxRetries = 3;
            $retryCount = 0;
            $resignation = null;

            while ($retryCount < $maxRetries) {
                try {
                    $resignation = DB::transaction(function () use ($member, $request) {
                        return MemberResignation::create([
                            'cooperative_id' => $member->cooperative_id,
                            'member_id' => $member->id,
                            'reason' => $request->reason,
                            'status' => 'pending',
                            'request_date' => now(),
                        ]);
                    });

                    // Success, break out of retry loop
                    break;
                } catch (\Illuminate\Database\QueryException $e) {
                    // Check if it's a duplicate key error
                    if ($e->getCode() == 23000 && strpos($e->getMessage(), 'Duplicate entry') !== false) {
                        $retryCount++;
                        if ($retryCount >= $maxRetries) {
                            // If max retries reached, throw the exception
                            throw new \Exception('Gagal membuat pengajuan pengunduran diri setelah beberapa percobaan. Silakan coba lagi.');
                        }
                        // Wait a bit before retrying (exponential backoff)
                        usleep(100000 * $retryCount); // 100ms, 200ms, 300ms
                        continue;
                    }
                    // If it's not a duplicate error, re-throw
                    throw $e;
                }
            }

            if (!$resignation) {
                throw new \Exception('Gagal membuat pengajuan pengunduran diri');
            }

            // Send notification to admins about new resignation request
            NotificationService::notifyAdminsMemberResignationRequested($member, $resignation);

            return response()->json([
                'success' => true,
                'message' => 'Pengajuan pengunduran diri berhasil dibuat',
                'data' => [
                    'id' => $resignation->id,
                    'resignation_number' => $resignation->resignation_number,
                    'reason' => $resignation->reason,
                    'status' => $resignation->status,
                    'request_date' => $resignation->request_date->format('Y-m-d'),
                    'created_at' => $resignation->created_at->format('Y-m-d H:i:s'),
                ],
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat pengajuan pengunduran diri',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Cancel resignation request (only for pending status)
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

            $resignation = MemberResignation::where('member_id', $member->id)
                ->where('status', 'pending')
                ->find($id);

            if (!$resignation) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pengajuan pengunduran diri tidak ditemukan atau tidak dapat dibatalkan',
                ], 404);
            }

            $resignation->delete();

            return response()->json([
                'success' => true,
                'message' => 'Pengajuan pengunduran diri berhasil dibatalkan',
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal membatalkan pengajuan pengunduran diri',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
