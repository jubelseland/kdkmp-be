<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class MemberAddressController extends Controller
{
    use ApiResponse;

    /**
     * Get list of member addresses
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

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
                    'created_at' => $address->created_at?->toISOString(),
                    'updated_at' => $address->updated_at?->toISOString(),
                ];
            });

            return $this->successResponse(
                [
                    'addresses' => $formattedAddresses,
                ],
                'Daftar alamat berhasil diambil',
                200,
                [
                    'pagination' => $this->paginationFrom($addresses),
                ]
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar alamat', $e);
        }
    }

    /**
     * Get member address detail by ID
     */
    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $address = $member->addresses()
                ->with('village.district.regency.province')
                ->find($id);

            if (! $address) {
                return $this->notFoundResponse('Alamat tidak ditemukan');
            }

            return $this->successResponse([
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
                'created_at' => $address->created_at?->toISOString(),
                'updated_at' => $address->updated_at?->toISOString(),
            ], 'Detail alamat berhasil diambil');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail alamat', $e);
        }
    }

    /**
     * Create new member address
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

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
                return $this->validationErrorResponse($validator->errors()->toArray(), 'Validasi gagal');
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

            return $this->createdResponse([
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
                'created_at' => $address->created_at?->toISOString(),
                'updated_at' => $address->updated_at?->toISOString(),
            ], 'Alamat berhasil ditambahkan');
        } catch (\Throwable $e) {
            DB::rollBack();

            return $this->serverErrorResponse('Gagal menambahkan alamat', $e);
        }
    }

    /**
     * Update member address
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $address = $member->addresses()->find($id);

            if (! $address) {
                return $this->notFoundResponse('Alamat tidak ditemukan');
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
                return $this->validationErrorResponse($validator->errors()->toArray(), 'Validasi gagal');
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

            return $this->successResponse([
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
                'created_at' => $address->created_at?->toISOString(),
                'updated_at' => $address->updated_at?->toISOString(),
            ], 'Alamat berhasil diperbarui');
        } catch (\Throwable $e) {
            DB::rollBack();

            return $this->serverErrorResponse('Gagal memperbarui alamat', $e);
        }
    }

    /**
     * Delete member address (soft delete)
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $address = $member->addresses()->find($id);

            if (! $address) {
                return $this->notFoundResponse('Alamat tidak ditemukan');
            }

            // Check if address is being used in active orders
            $activeOrdersCount = $address->orders()
                ->whereIn('status', ['pending', 'confirmed', 'processing', 'shipped'])
                ->count();

            if ($activeOrdersCount > 0) {
                return $this->errorResponse('Alamat tidak dapat dihapus karena sedang digunakan dalam pesanan aktif', 422);
            }

            $address->delete();

            return $this->successResponse(null, 'Alamat berhasil dihapus');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menghapus alamat', $e);
        }
    }

    /**
     * Set address as primary
     */
    public function setPrimary(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');

            $address = $member->addresses()->find($id);

            if (! $address) {
                return $this->notFoundResponse('Alamat tidak ditemukan');
            }

            if (! $address->is_active) {
                return $this->errorResponse('Alamat tidak aktif tidak dapat dijadikan alamat utama', 422);
            }

            DB::beginTransaction();

            // Unset all primary addresses for this member
            $member->addresses()->update(['is_primary' => false]);

            // Set this address as primary
            $address->update(['is_primary' => true]);

            $address->load('village.district.regency.province');

            DB::commit();

            return $this->successResponse([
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
                'created_at' => $address->created_at?->toISOString(),
                'updated_at' => $address->updated_at?->toISOString(),
            ], 'Alamat berhasil dijadikan alamat utama');
        } catch (\Throwable $e) {
            DB::rollBack();

            return $this->serverErrorResponse('Gagal menjadikan alamat utama', $e);
        }
    }
}
