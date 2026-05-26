<?php

namespace App\Support;

use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingType;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;

class SavingAccountAvailability
{
    public static function cooperativeId(): ?int
    {
        return Filament::getTenant()?->id ?? Auth::user()?->cooperative_id;
    }

    /**
     * @return array<int, string>
     */
    public static function memberSelectOptions(): array
    {
        $cooperativeId = self::cooperativeId();

        return Member::query()
            ->when($cooperativeId, fn ($query) => $query->where('cooperative_id', $cooperativeId))
            ->where('membership_status', 'active')
            ->orderBy('full_name')
            ->get()
            ->mapWithKeys(fn (Member $member) => [
                $member->id => "{$member->full_name} - {$member->member_number}",
            ])
            ->all();
    }

    /**
     * Jenis simpanan aktif di koperasi yang belum dimiliki anggota.
     *
     * @return array<int, string>
     */
    public static function savingTypeOptionsForMember(?int $memberId): array
    {
        $cooperativeId = self::cooperativeId();

        if ($memberId) {
            $cooperativeId = Member::query()
                ->whereKey($memberId)
                ->value('cooperative_id') ?? $cooperativeId;
        }

        if (! $cooperativeId) {
            return [];
        }

        $query = SavingType::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('is_active', true)
            ->orderBy('name');

        if ($memberId) {
            $existingTypeIds = SavingAccount::query()
                ->where('member_id', $memberId)
                ->pluck('saving_type_id');

            $query->whereNotIn('id', $existingTypeIds);
        }

        return $query->pluck('name', 'id')->all();
    }

    public static function memberHasAccount(int $memberId, int $savingTypeId): bool
    {
        return SavingAccount::query()
            ->where('member_id', $memberId)
            ->where('saving_type_id', $savingTypeId)
            ->exists();
    }
}
