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

            // Get total savings from all saving accounts
            $totalSavings = SavingAccount::where('cooperative_id', $cooperativeId)
                ->sum('balance');

            // Format total savings to float
            $totalSavings = (float) $totalSavings;

            // Get AD/ART file info
            $adArtFileUrl = null;
            $adArtFileExists = false;

            if ($cooperative->ad_art_file) {
                $adArtFileExists = Storage::disk('public')->exists($cooperative->ad_art_file);
                if ($adArtFileExists) {
                    $adArtFileUrl = asset('storage/' . $cooperative->ad_art_file);
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Laporan berhasil diambil',
                'data' => [
                    'total_members' => $totalMembers,
                    'total_savings' => $totalSavings,
                    'cooperative' => [
                        'id' => $cooperative->id,
                        'name' => $cooperative->name,
                        'legal_number' => $cooperative->legal_number,
                        'address' => $cooperative->address,
                        'phone' => $cooperative->phone,
                        'email' => $cooperative->email,
                        'established_date' => $cooperative->established_date->format('Y-m-d'),
                        'logo' => $cooperative->logo ? asset('storage/' . $cooperative->logo) : null,
                    ],
                    'ad_art' => [
                        'file_exists' => $adArtFileExists,
                        'file_url' => $adArtFileUrl,
                        'file_name' => $cooperative->ad_art_file ? basename($cooperative->ad_art_file) : null,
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
     * Download AD/ART file
     *
     * @param Request $request
     * @return JsonResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function downloadAdArt(Request $request)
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

            if (!$cooperative->ad_art_file) {
                return response()->json([
                    'success' => false,
                    'message' => 'File AD/ART tidak tersedia',
                ], 404);
            }

            // Check if file exists
            if (!Storage::disk('public')->exists($cooperative->ad_art_file)) {
                return response()->json([
                    'success' => false,
                    'message' => 'File AD/ART tidak ditemukan di server',
                ], 404);
            }

            // Get file path
            $filePath = Storage::disk('public')->path($cooperative->ad_art_file);
            $fileName = 'AD_ART_' . str_replace(' ', '_', $cooperative->name) . '.pdf';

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
}
