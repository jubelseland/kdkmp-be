<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Member;

use App\Exceptions\MemberAddressOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Member\IndexMemberAddressRequest;
use App\Http\Requests\Member\StoreMemberAddressRequest;
use App\Http\Requests\Member\UpdateMemberAddressRequest;
use App\Http\Resources\Member\MemberAddressResource;
use App\Repositories\Contracts\MemberAddressRepositoryInterface;
use App\Services\MemberAddressService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MemberAddressController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly MemberAddressRepositoryInterface $memberAddressRepository,
        private readonly MemberAddressService $memberAddressService,
    ) {}

    public function index(IndexMemberAddressRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $filters = $request->filters();
            $addresses = $this->memberAddressRepository->paginateByMember(
                (int) $member->id,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'addresses' => MemberAddressResource::collection($addresses),
                ],
                $addresses,
                'Daftar alamat berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar alamat', $e);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $address = $this->memberAddressRepository->findByMember((int) $member->id, $id);

            if (! $address) {
                return $this->notFoundResponse('Alamat tidak ditemukan', 'member_address.not_found');
            }

            return $this->resourceResponse(
                new MemberAddressResource($address),
                'Detail alamat berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail alamat', $e);
        }
    }

    public function store(StoreMemberAddressRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $address = $this->memberAddressService->store($member, $request->validated());

            return $this->createdResponse(
                new MemberAddressResource($address),
                'Alamat berhasil ditambahkan',
            );
        } catch (MemberAddressOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menambahkan alamat', $e);
        }
    }

    public function update(UpdateMemberAddressRequest $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $address = $this->memberAddressService->update($member, $id, $request->validated());

            return $this->resourceResponse(
                new MemberAddressResource($address),
                'Alamat berhasil diperbarui',
            );
        } catch (MemberAddressOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal memperbarui alamat', $e);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $this->memberAddressService->destroy($member, $id);

            return $this->successResponse(null, 'Alamat berhasil dihapus');
        } catch (MemberAddressOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menghapus alamat', $e);
        }
    }

    public function setPrimary(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $address = $this->memberAddressService->setPrimary($member, $id);

            return $this->resourceResponse(
                new MemberAddressResource($address),
                'Alamat berhasil dijadikan alamat utama',
            );
        } catch (MemberAddressOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menjadikan alamat utama', $e);
        }
    }
}
