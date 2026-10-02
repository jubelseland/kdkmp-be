<?php

namespace App\Services\Pimpinan;

use App\Enums\SystemUsageLevel;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\Member;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Klasifikasi pemakaian SIMERAHPUTIH per KDKMP (item 2.1 rencana kerja portal pimpinan).
 *
 * "Akun pengurus/pengawas" dicocokkan lewat NIK antara cooperative_officials (sumber SIMKOPDES)
 * dan members yang sudah punya user_id — kedua tabel itu tidak punya relasi langsung.
 */
class SystemUsageService
{
    /**
     * Ambang "aktif belakangan ini". Asumsi kerja, belum dikunci dinas.
     */
    public const ACTIVE_WINDOW_DAYS = 30;

    /**
     * Tempel kolom `linked_officials_count` dan `last_journal_date` ke query Cooperative,
     * dalam satu query (bukan N+1), supaya bisa dipakai langsung di tabel/service lain.
     *
     * @param  Builder<Cooperative>  $query
     * @return Builder<Cooperative>
     */
    public function scopeQuery(Builder $query): Builder
    {
        return $query
            ->addSelect([
                'linked_officials_count' => Member::query()
                    ->selectRaw('count(*)')
                    ->join('cooperative_officials', function ($join): void {
                        $join->on('cooperative_officials.nik', '=', 'members.nik')
                            ->on('cooperative_officials.cooperative_id', '=', 'members.cooperative_id');
                    })
                    ->whereColumn('members.cooperative_id', 'cooperatives.id')
                    ->whereNotNull('members.user_id'),
                'last_journal_date' => JournalEntry::query()
                    ->selectRaw('max(journal_date)')
                    ->whereColumn('journal_entries.cooperative_id', 'cooperatives.id'),
            ]);
    }

    /**
     * Untuk 1 record yang sudah punya atribut hasil scopeQuery() (mis. dari tabel Filament).
     */
    public function levelFromRecord(Cooperative $cooperative): SystemUsageLevel
    {
        return $this->level(
            (int) ($cooperative->getAttribute('linked_officials_count') ?? 0),
            $cooperative->getAttribute('last_journal_date'),
        );
    }

    /**
     * Untuk 1 koperasi tanpa query ter-scope sebelumnya (mis. dipakai di halaman profil).
     */
    public function levelFor(Cooperative $cooperative): SystemUsageLevel
    {
        $scoped = $this->scopeQuery(Cooperative::query())
            ->whereKey($cooperative->getKey())
            ->first();

        return $scoped instanceof Cooperative
            ? $this->levelFromRecord($scoped)
            : SystemUsageLevel::BelumAkun;
    }

    /**
     * Batasi query Cooperative ke satu level pemakaian (untuk filter tabel / drill-down).
     *
     * @param  Builder<Cooperative>  $query
     * @return Builder<Cooperative>
     */
    public function constrainToLevel(Builder $query, SystemUsageLevel $level): Builder
    {
        $activeSince = now()->subDays(self::ACTIVE_WINDOW_DAYS)->toDateString();

        return match ($level) {
            SystemUsageLevel::BelumAkun => $query->whereNotExists($this->linkedOfficialExists()),
            SystemUsageLevel::AkunBelumPakai => $query
                ->whereExists($this->linkedOfficialExists())
                ->whereNotExists($this->anyJournalExists()),
            SystemUsageLevel::PakaiAktif => $query
                ->whereExists($this->linkedOfficialExists())
                ->whereExists($this->recentJournalExists($activeSince)),
            SystemUsageLevel::PakaiSebagian => $query
                ->whereExists($this->linkedOfficialExists())
                ->whereExists($this->anyJournalExists())
                ->whereNotExists($this->recentJournalExists($activeSince)),
        };
    }

    private function linkedOfficialExists(): \Closure
    {
        return function ($query): void {
            $query->selectRaw('1')
                ->from('members')
                ->join('cooperative_officials', function ($join): void {
                    $join->on('cooperative_officials.nik', '=', 'members.nik')
                        ->on('cooperative_officials.cooperative_id', '=', 'members.cooperative_id');
                })
                ->whereColumn('members.cooperative_id', 'cooperatives.id')
                ->whereNotNull('members.user_id')
                ->limit(1);
        };
    }

    private function anyJournalExists(): \Closure
    {
        return function ($query): void {
            $query->selectRaw('1')
                ->from('journal_entries')
                ->whereColumn('journal_entries.cooperative_id', 'cooperatives.id')
                ->limit(1);
        };
    }

    private function recentJournalExists(string $activeSince): \Closure
    {
        return function ($query) use ($activeSince): void {
            $query->selectRaw('1')
                ->from('journal_entries')
                ->whereColumn('journal_entries.cooperative_id', 'cooperatives.id')
                ->whereDate('journal_entries.journal_date', '>=', $activeSince)
                ->limit(1);
        };
    }

    private function level(int $linkedOfficialsCount, mixed $lastJournalDate): SystemUsageLevel
    {
        if ($linkedOfficialsCount < 1) {
            return SystemUsageLevel::BelumAkun;
        }

        if (blank($lastJournalDate)) {
            return SystemUsageLevel::AkunBelumPakai;
        }

        $lastJournalDate = $lastJournalDate instanceof Carbon
            ? $lastJournalDate
            : Carbon::parse((string) $lastJournalDate);

        return $lastJournalDate->greaterThanOrEqualTo(now()->subDays(self::ACTIVE_WINDOW_DAYS))
            ? SystemUsageLevel::PakaiAktif
            : SystemUsageLevel::PakaiSebagian;
    }
}
