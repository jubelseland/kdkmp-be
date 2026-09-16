<?php

namespace App\Services\Pimpinan;

use App\Enums\OfficialLinkStatus;
use App\Models\Cooperative;
use App\Models\CooperativeOfficial;
use App\Models\Member;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Resolve tautan pengurus/pengawas SIMKOPDES ↔ anggota (NIK + cooperative_id).
 *
 * Tanpa FK persist — tahan wipe sync SIMKOPDES. Tidak auto-create member.
 */
class OfficialMatchingService
{
    public function statusFor(CooperativeOfficial $official): OfficialLinkStatus
    {
        $member = $this->findMember($official);

        if ($member === null) {
            return OfficialLinkStatus::BelumAnggota;
        }

        return filled($member->user_id)
            ? OfficialLinkStatus::PunyaAkun
            : OfficialLinkStatus::TertautTanpaAkun;
    }

    public function findMember(CooperativeOfficial $official): ?Member
    {
        $nik = trim((string) $official->nik);

        if ($nik === '') {
            return null;
        }

        return Member::query()
            ->where('cooperative_id', $official->cooperative_id)
            ->where('nik', $nik)
            ->first();
    }

    /**
     * Status untuk koleksi official (satu query members, anti-N+1).
     *
     * @param  Collection<int, CooperativeOfficial>  $officials
     * @return Collection<int, OfficialLinkStatus> keyed by official id
     */
    public function statusesFor(Collection $officials): Collection
    {
        if ($officials->isEmpty()) {
            return collect();
        }

        $cooperativeIds = $officials->pluck('cooperative_id')->unique()->values();
        $niks = $officials->pluck('nik')->map(fn ($nik) => trim((string) $nik))->filter()->unique()->values();

        $members = Member::query()
            ->whereIn('cooperative_id', $cooperativeIds)
            ->whereIn('nik', $niks)
            ->get(['id', 'cooperative_id', 'nik', 'user_id']);

        $byKey = $members->keyBy(
            fn (Member $member): string => $member->cooperative_id.'|'.trim((string) $member->nik),
        );

        return $officials->mapWithKeys(function (CooperativeOfficial $official) use ($byKey): array {
            $key = $official->cooperative_id.'|'.trim((string) $official->nik);
            $member = $byKey->get($key);

            if ($member === null) {
                $status = OfficialLinkStatus::BelumAnggota;
            } elseif (filled($member->user_id)) {
                $status = OfficialLinkStatus::PunyaAkun;
            } else {
                $status = OfficialLinkStatus::TertautTanpaAkun;
            }

            return [$official->id => $status];
        });
    }

    /**
     * @return array{
     *     total: int,
     *     belum_anggota: int,
     *     tertaut_tanpa_akun: int,
     *     punya_akun: int,
     * }
     */
    public function summaryFor(Cooperative $cooperative): array
    {
        $officials = $cooperative->officials()->get(['id', 'cooperative_id', 'nik']);
        $statuses = $this->statusesFor($officials);

        $counts = [
            OfficialLinkStatus::BelumAnggota->value => 0,
            OfficialLinkStatus::TertautTanpaAkun->value => 0,
            OfficialLinkStatus::PunyaAkun->value => 0,
        ];

        foreach ($statuses as $status) {
            $counts[$status->value]++;
        }

        return [
            'total' => $officials->count(),
            'belum_anggota' => $counts[OfficialLinkStatus::BelumAnggota->value],
            'tertaut_tanpa_akun' => $counts[OfficialLinkStatus::TertautTanpaAkun->value],
            'punya_akun' => $counts[OfficialLinkStatus::PunyaAkun->value],
        ];
    }

    /**
     * Batasi query CooperativeOfficial ke satu status tautan.
     *
     * @param  Builder<CooperativeOfficial>  $query
     * @return Builder<CooperativeOfficial>
     */
    public function constrainToStatus(Builder $query, OfficialLinkStatus $status): Builder
    {
        return match ($status) {
            OfficialLinkStatus::BelumAnggota => $query->whereNotExists($this->memberExists()),
            OfficialLinkStatus::TertautTanpaAkun => $query
                ->whereExists($this->memberExists())
                ->whereNotExists($this->memberWithAccountExists()),
            OfficialLinkStatus::PunyaAkun => $query->whereExists($this->memberWithAccountExists()),
        };
    }

    private function memberExists(): \Closure
    {
        return function ($query): void {
            $query->selectRaw('1')
                ->from('members')
                ->whereColumn('members.cooperative_id', 'cooperative_officials.cooperative_id')
                ->whereColumn('members.nik', 'cooperative_officials.nik')
                ->whereNotNull('members.nik')
                ->where('members.nik', '!=', '')
                ->whereNull('members.deleted_at')
                ->limit(1);
        };
    }

    private function memberWithAccountExists(): \Closure
    {
        return function ($query): void {
            $query->selectRaw('1')
                ->from('members')
                ->whereColumn('members.cooperative_id', 'cooperative_officials.cooperative_id')
                ->whereColumn('members.nik', 'cooperative_officials.nik')
                ->whereNotNull('members.user_id')
                ->whereNull('members.deleted_at')
                ->limit(1);
        };
    }
}
