<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Member;

use App\Exceptions\MemberBankAccountOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Member\IndexMemberBankAccountRequest;
use App\Http\Requests\Member\StoreMemberBankAccountRequest;
use App\Http\Requests\Member\UpdateMemberBankAccountRequest;
use App\Http\Resources\Member\MemberBankAccountResource;
use App\Repositories\Contracts\MemberBankAccountRepositoryInterface;
use App\Services\MemberBankAccountService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MemberBankAccountController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly MemberBankAccountRepositoryInterface $memberBankAccountRepository,
        private readonly MemberBankAccountService $memberBankAccountService,
    ) {}

    public function index(IndexMemberBankAccountRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $filters = $request->filters();
            $bankAccounts = $this->memberBankAccountRepository->paginateByMember(
                (int) $member->id,
                $filters,
                $filters['per_page'],
            );

            return $this->paginatedSuccessResponse(
                [
                    'bank_accounts' => MemberBankAccountResource::collection($bankAccounts),
                ],
                $bankAccounts,
                'Daftar rekening bank berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil daftar rekening bank', $e);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $bankAccount = $this->memberBankAccountRepository->findByMember((int) $member->id, $id);

            if (! $bankAccount) {
                return $this->notFoundResponse('Rekening bank tidak ditemukan', 'member_bank_account.not_found');
            }

            return $this->resourceResponse(
                new MemberBankAccountResource($bankAccount),
                'Detail rekening bank berhasil diambil',
            );
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal mengambil detail rekening bank', $e);
        }
    }

    public function store(StoreMemberBankAccountRequest $request): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $bankAccount = $this->memberBankAccountService->store($member, $request->validated());

            return $this->createdResponse(
                new MemberBankAccountResource($bankAccount),
                'Rekening bank berhasil ditambahkan',
            );
        } catch (MemberBankAccountOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menambahkan rekening bank', $e);
        }
    }

    public function update(UpdateMemberBankAccountRequest $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $bankAccount = $this->memberBankAccountService->update($member, $id, $request->validated());

            return $this->resourceResponse(
                new MemberBankAccountResource($bankAccount),
                'Rekening bank berhasil diperbarui',
            );
        } catch (MemberBankAccountOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal memperbarui rekening bank', $e);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $member = $request->attributes->get('member');
            $bankAccount = $this->memberBankAccountService->destroy($member, $id);

            return $this->successResponse(
                ['id' => $bankAccount->id],
                'Rekening bank berhasil dihapus',
            );
        } catch (MemberBankAccountOperationException $e) {
            return $this->errorResponse($e->getMessage(), $e->statusCode, $e->errors, $e->errorCode);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Gagal menghapus rekening bank', $e);
        }
    }
}
