<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Models\MemberAddress;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class MemberAddressController extends Controller
{
  /**
   * Get list of member addresses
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
      $status = $request->get('status'); // active, inactive, all

      $query = $member->addresses()
        ->with('village.district.regency.province')
        ->orderBy('is_primary', 'desc')
        ->orderBy('is_active', 'desc')
        ->orderBy('created_at', 'desc');

      if ($status === 'active') {
        $query->where('is_active', true);
      } elseif ($status === 'inactive') {
        $query->where('is_active', false);
      }

      $addresses = $query->paginate($perPage);

      $formattedAddresses = $addresses->map(function ($address) {
        return [
          'id' => $address->id,
          'label' => $address->label,
          'recipient_name' => $address->recipient_name,
          'recipient_phone' => $address->recipient_phone,
          'address' => $address->address,
          'province' => $address->village && $address->village->district && $address->village->district->regency && $address->village->district->regency->province ? [
            'id' => $address->village->district->regency->province->id,
            'name' => $address->village->district->regency->province->name,
          ] : null,
          'regency' => $address->village && $address->village->district && $address->village->district->regency ? [
            'id' => $address->village->district->regency->id,
            'name' => $address->village->district->regency->name,
          ] : null,
          'district' => $address->village && $address->village->district ? [
            'id' => $address->village->district->id,
            'name' => $address->village->district->name,
          ] : null,
          'village' => $address->village ? [
            'id' => $address->village->id,
            'name' => $address->village->name,
          ] : null,
          'postal_code' => $address->postal_code,
          'latitude' => $address->latitude,
          'longitude' => $address->longitude,
          'notes' => $address->notes,
          'is_primary' => $address->is_primary,
          'is_active' => $address->is_active,
          'full_address' => $address->full_address,
          'created_at' => $address->created_at->format('Y-m-d H:i:s'),
          'updated_at' => $address->updated_at->format('Y-m-d H:i:s'),
        ];
      });

      return response()->json([
        'success' => true,
        'message' => 'Daftar alamat berhasil diambil',
        'data' => [
          'addresses' => $formattedAddresses,
          'pagination' => [
            'current_page' => $addresses->currentPage(),
            'last_page' => $addresses->lastPage(),
            'per_page' => $addresses->perPage(),
            'total' => $addresses->total(),
            'from' => $addresses->firstItem(),
            'to' => $addresses->lastItem(),
          ],
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil daftar alamat',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Get member address detail by ID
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

      $address = $member->addresses()
        ->with('village.district.regency.province')
        ->find($id);

      if (!$address) {
        return response()->json([
          'success' => false,
          'message' => 'Alamat tidak ditemukan',
        ], 404);
      }

      return response()->json([
        'success' => true,
        'message' => 'Detail alamat berhasil diambil',
        'data' => [
          'id' => $address->id,
          'label' => $address->label,
          'recipient_name' => $address->recipient_name,
          'recipient_phone' => $address->recipient_phone,
          'address' => $address->address,
          'province' => $address->village && $address->village->district && $address->village->district->regency && $address->village->district->regency->province ? [
            'id' => $address->village->district->regency->province->id,
            'name' => $address->village->district->regency->province->name,
          ] : null,
          'regency' => $address->village && $address->village->district && $address->village->district->regency ? [
            'id' => $address->village->district->regency->id,
            'name' => $address->village->district->regency->name,
          ] : null,
          'district' => $address->village && $address->village->district ? [
            'id' => $address->village->district->id,
            'name' => $address->village->district->name,
          ] : null,
          'village' => $address->village ? [
            'id' => $address->village->id,
            'name' => $address->village->name,
          ] : null,
          'postal_code' => $address->postal_code,
          'latitude' => $address->latitude,
          'longitude' => $address->longitude,
          'notes' => $address->notes,
          'is_primary' => $address->is_primary,
          'is_active' => $address->is_active,
          'full_address' => $address->full_address,
          'created_at' => $address->created_at->format('Y-m-d H:i:s'),
          'updated_at' => $address->updated_at->format('Y-m-d H:i:s'),
        ],
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal mengambil detail alamat',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Create new member address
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

      $validator = Validator::make($request->all(), [
        'label' => 'required|string|max:100',
        'recipient_name' => 'required|string|max:255',
        'recipient_phone' => 'required|string|max:20',
        'address' => 'required|string',
        'village_id' => 'required|exists:villages,id',
        'postal_code' => 'nullable|string|max:10',
        'latitude' => 'nullable|numeric|between:-90,90',
        'longitude' => 'nullable|numeric|between:-180,180',
        'notes' => 'nullable|string',
        'is_active' => 'boolean',
        'is_primary' => 'boolean',
      ]);

      if ($validator->fails()) {
        return response()->json([
          'success' => false,
          'message' => 'Validasi gagal',
          'errors' => $validator->errors(),
        ], 422);
      }

      DB::beginTransaction();

      // If this is set as primary, unset other primary addresses
      if ($request->is_primary) {
        $member->addresses()->update(['is_primary' => false]);
      }

      $address = $member->addresses()->create([
        'label' => $request->label,
        'recipient_name' => $request->recipient_name,
        'recipient_phone' => $request->recipient_phone,
        'address' => $request->address,
        'village_id' => $request->village_id,
        'postal_code' => $request->postal_code,
        'latitude' => $request->latitude,
        'longitude' => $request->longitude,
        'notes' => $request->notes,
        'is_active' => $request->is_active ?? true,
        'is_primary' => $request->is_primary ?? false,
      ]);

      $address->load('village.district.regency.province');

      DB::commit();

      return response()->json([
        'success' => true,
        'message' => 'Alamat berhasil ditambahkan',
        'data' => [
          'id' => $address->id,
          'label' => $address->label,
          'recipient_name' => $address->recipient_name,
          'recipient_phone' => $address->recipient_phone,
          'address' => $address->address,
          'province' => $address->village && $address->village->district && $address->village->district->regency && $address->village->district->regency->province ? [
            'id' => $address->village->district->regency->province->id,
            'name' => $address->village->district->regency->province->name,
          ] : null,
          'regency' => $address->village && $address->village->district && $address->village->district->regency ? [
            'id' => $address->village->district->regency->id,
            'name' => $address->village->district->regency->name,
          ] : null,
          'district' => $address->village && $address->village->district ? [
            'id' => $address->village->district->id,
            'name' => $address->village->district->name,
          ] : null,
          'village' => $address->village ? [
            'id' => $address->village->id,
            'name' => $address->village->name,
          ] : null,
          'postal_code' => $address->postal_code,
          'latitude' => $address->latitude,
          'longitude' => $address->longitude,
          'notes' => $address->notes,
          'is_primary' => $address->is_primary,
          'is_active' => $address->is_active,
          'full_address' => $address->full_address,
          'created_at' => $address->created_at->format('Y-m-d H:i:s'),
          'updated_at' => $address->updated_at->format('Y-m-d H:i:s'),
        ],
      ], 201);
    } catch (\Exception $e) {
      DB::rollBack();
      return response()->json([
        'success' => false,
        'message' => 'Gagal menambahkan alamat',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Update member address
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

      $address = $member->addresses()->find($id);

      if (!$address) {
        return response()->json([
          'success' => false,
          'message' => 'Alamat tidak ditemukan',
        ], 404);
      }

      $validator = Validator::make($request->all(), [
        'label' => 'sometimes|required|string|max:100',
        'recipient_name' => 'sometimes|required|string|max:255',
        'recipient_phone' => 'sometimes|required|string|max:20',
        'address' => 'sometimes|required|string',
        'village_id' => 'sometimes|required|exists:villages,id',
        'postal_code' => 'nullable|string|max:10',
        'latitude' => 'nullable|numeric|between:-90,90',
        'longitude' => 'nullable|numeric|between:-180,180',
        'notes' => 'nullable|string',
        'is_active' => 'boolean',
        'is_primary' => 'boolean',
      ]);

      if ($validator->fails()) {
        return response()->json([
          'success' => false,
          'message' => 'Validasi gagal',
          'errors' => $validator->errors(),
        ], 422);
      }

      DB::beginTransaction();

      // If this is set as primary, unset other primary addresses
      if ($request->has('is_primary') && $request->is_primary) {
        $member->addresses()->where('id', '!=', $id)->update(['is_primary' => false]);
      }

      $address->update($request->only([
        'label',
        'recipient_name',
        'recipient_phone',
        'address',
        'village_id',
        'postal_code',
        'latitude',
        'longitude',
        'notes',
        'is_active',
        'is_primary',
      ]));

      $address->load('village.district.regency.province');

      DB::commit();

      return response()->json([
        'success' => true,
        'message' => 'Alamat berhasil diperbarui',
        'data' => [
          'id' => $address->id,
          'label' => $address->label,
          'recipient_name' => $address->recipient_name,
          'recipient_phone' => $address->recipient_phone,
          'address' => $address->address,
          'province' => $address->village && $address->village->district && $address->village->district->regency && $address->village->district->regency->province ? [
            'id' => $address->village->district->regency->province->id,
            'name' => $address->village->district->regency->province->name,
          ] : null,
          'regency' => $address->village && $address->village->district && $address->village->district->regency ? [
            'id' => $address->village->district->regency->id,
            'name' => $address->village->district->regency->name,
          ] : null,
          'district' => $address->village && $address->village->district ? [
            'id' => $address->village->district->id,
            'name' => $address->village->district->name,
          ] : null,
          'village' => $address->village ? [
            'id' => $address->village->id,
            'name' => $address->village->name,
          ] : null,
          'postal_code' => $address->postal_code,
          'latitude' => $address->latitude,
          'longitude' => $address->longitude,
          'notes' => $address->notes,
          'is_primary' => $address->is_primary,
          'is_active' => $address->is_active,
          'full_address' => $address->full_address,
          'created_at' => $address->created_at->format('Y-m-d H:i:s'),
          'updated_at' => $address->updated_at->format('Y-m-d H:i:s'),
        ],
      ], 200);
    } catch (\Exception $e) {
      DB::rollBack();
      return response()->json([
        'success' => false,
        'message' => 'Gagal memperbarui alamat',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Delete member address (soft delete)
   *
   * @param int $id
   * @return JsonResponse
   */
  public function destroy(int $id): JsonResponse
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

      $address = $member->addresses()->find($id);

      if (!$address) {
        return response()->json([
          'success' => false,
          'message' => 'Alamat tidak ditemukan',
        ], 404);
      }

      // Check if address is being used in active orders
      $activeOrdersCount = $address->orders()
        ->whereIn('status', ['pending', 'confirmed', 'processing', 'shipped'])
        ->count();

      if ($activeOrdersCount > 0) {
        return response()->json([
          'success' => false,
          'message' => 'Alamat tidak dapat dihapus karena sedang digunakan dalam pesanan aktif',
        ], 422);
      }

      $address->delete();

      return response()->json([
        'success' => true,
        'message' => 'Alamat berhasil dihapus',
      ], 200);
    } catch (\Exception $e) {
      return response()->json([
        'success' => false,
        'message' => 'Gagal menghapus alamat',
        'error' => $e->getMessage(),
      ], 500);
    }
  }

  /**
   * Set address as primary
   *
   * @param int $id
   * @return JsonResponse
   */
  public function setPrimary(int $id): JsonResponse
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

      $address = $member->addresses()->find($id);

      if (!$address) {
        return response()->json([
          'success' => false,
          'message' => 'Alamat tidak ditemukan',
        ], 404);
      }

      if (!$address->is_active) {
        return response()->json([
          'success' => false,
          'message' => 'Alamat tidak aktif tidak dapat dijadikan alamat utama',
        ], 422);
      }

      DB::beginTransaction();

      // Unset all primary addresses for this member
      $member->addresses()->update(['is_primary' => false]);

      // Set this address as primary
      $address->update(['is_primary' => true]);

      $address->load('village.district.regency.province');

      DB::commit();

      return response()->json([
        'success' => true,
        'message' => 'Alamat berhasil dijadikan alamat utama',
        'data' => [
          'id' => $address->id,
          'label' => $address->label,
          'recipient_name' => $address->recipient_name,
          'recipient_phone' => $address->recipient_phone,
          'address' => $address->address,
          'province' => $address->village && $address->village->district && $address->village->district->regency && $address->village->district->regency->province ? [
            'id' => $address->village->district->regency->province->id,
            'name' => $address->village->district->regency->province->name,
          ] : null,
          'regency' => $address->village && $address->village->district && $address->village->district->regency ? [
            'id' => $address->village->district->regency->id,
            'name' => $address->village->district->regency->name,
          ] : null,
          'district' => $address->village && $address->village->district ? [
            'id' => $address->village->district->id,
            'name' => $address->village->district->name,
          ] : null,
          'village' => $address->village ? [
            'id' => $address->village->id,
            'name' => $address->village->name,
          ] : null,
          'postal_code' => $address->postal_code,
          'latitude' => $address->latitude,
          'longitude' => $address->longitude,
          'notes' => $address->notes,
          'is_primary' => $address->is_primary,
          'is_active' => $address->is_active,
          'full_address' => $address->full_address,
          'created_at' => $address->created_at->format('Y-m-d H:i:s'),
          'updated_at' => $address->updated_at->format('Y-m-d H:i:s'),
        ],
      ], 200);
    } catch (\Exception $e) {
      DB::rollBack();
      return response()->json([
        'success' => false,
        'message' => 'Gagal menjadikan alamat utama',
        'error' => $e->getMessage(),
      ], 500);
    }
  }
}
