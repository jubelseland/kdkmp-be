<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\MemberAddressOperationException;
use App\Models\MemberAddress;
use App\Models\User;
use App\Repositories\Contracts\MemberAddressRepositoryInterface;
use Illuminate\Support\Facades\DB;

class MemberAddressService
{
    public function __construct(
        private readonly MemberAddressRepositoryInterface $memberAddressRepository,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(User $buyer, array $data): MemberAddress
    {
        $data['is_active'] = $data['is_active'] ?? true;
        $data['is_primary'] = $data['is_primary'] ?? false;

        $this->assertPrimaryAddressIsActive($data);

        return DB::transaction(function () use ($buyer, $data) {
            $this->memberAddressRepository->lockBuyer($buyer);

            if ($data['is_primary']) {
                $this->memberAddressRepository->unsetPrimary($buyer);
            }

            return $this->memberAddressRepository->createForBuyer($buyer, $data);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $buyer, int $addressId, array $data): MemberAddress
    {
        return DB::transaction(function () use ($buyer, $addressId, $data) {
            $this->memberAddressRepository->lockBuyer($buyer);
            $address = $this->findOwnedAddress($buyer, $addressId, lockForUpdate: true);

            $targetIsActive = (bool) ($data['is_active'] ?? $address->is_active);
            $targetIsPrimary = (bool) ($data['is_primary'] ?? $address->is_primary);

            if (! $targetIsActive && ($data['is_primary'] ?? false)) {
                throw MemberAddressOperationException::unprocessable(
                    'Alamat tidak aktif tidak dapat dijadikan alamat utama',
                    'member_address.primary_must_be_active',
                );
            }

            if (! $targetIsActive && $targetIsPrimary) {
                $data['is_primary'] = false;
                $targetIsPrimary = false;
            }

            if ($targetIsPrimary) {
                $this->memberAddressRepository->unsetPrimary($buyer, $addressId);
            }

            return $this->memberAddressRepository->update($address, $data);
        });
    }

    public function destroy(User $buyer, int $addressId): void
    {
        DB::transaction(function () use ($buyer, $addressId) {
            $this->memberAddressRepository->lockBuyer($buyer);
            $address = $this->findOwnedAddress($buyer, $addressId, lockForUpdate: true);

            if ($this->memberAddressRepository->hasActiveOrders($address)) {
                throw MemberAddressOperationException::unprocessable(
                    'Alamat tidak dapat dihapus karena sedang digunakan dalam pesanan aktif',
                    'member_address.in_use',
                );
            }

            $this->memberAddressRepository->delete($address);
        });
    }

    public function setPrimary(User $buyer, int $addressId): MemberAddress
    {
        return DB::transaction(function () use ($buyer, $addressId) {
            $this->memberAddressRepository->lockBuyer($buyer);
            $address = $this->findOwnedAddress($buyer, $addressId, lockForUpdate: true);

            if (! $address->is_active) {
                throw MemberAddressOperationException::unprocessable(
                    'Alamat tidak aktif tidak dapat dijadikan alamat utama',
                    'member_address.inactive',
                );
            }

            $this->memberAddressRepository->unsetPrimary($buyer, $addressId);

            return $this->memberAddressRepository->update($address, ['is_primary' => true]);
        });
    }

    private function findOwnedAddress(User $buyer, int $addressId, bool $lockForUpdate = false): MemberAddress
    {
        $address = $this->memberAddressRepository->findByBuyer($buyer, $addressId, $lockForUpdate);

        if (! $address) {
            throw MemberAddressOperationException::notFound();
        }

        return $address;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertPrimaryAddressIsActive(array $data): void
    {
        if (($data['is_primary'] ?? false) && ! ($data['is_active'] ?? true)) {
            throw MemberAddressOperationException::unprocessable(
                'Alamat tidak aktif tidak dapat dijadikan alamat utama',
                'member_address.primary_must_be_active',
            );
        }
    }
}
