<?php

namespace App\Services;

use App\Models\AccountingPeriodLock;
use App\Models\JournalEntry;
use App\Models\RatMeeting;
use App\Models\ShuPeriod;

/**
 * Daftar periksa kesiapan sebelum rapat anggota diumumkan dan bahannya dibekukan.
 */
class RatReadinessService
{
    /**
     * @return list<array{key: string, label: string, passed: bool, required: bool, detail: string}>
     */
    public function checks(RatMeeting $meeting): array
    {
        if (! $meeting->isAnnual()) {
            return [];
        }

        $cooperativeId = (int) $meeting->cooperative_id;
        $start = $meeting->fiscalYearStart()->toDateString();
        $end = $meeting->fiscalYearEnd()->toDateString();
        $shuPeriod = $this->resolveShuPeriod($meeting);

        $draftCount = JournalEntry::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('status', 'draft')
            ->whereBetween('journal_date', [$start, $end])
            ->count();

        $hasClosingJournal = JournalEntry::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('journal_type', 'closing')
            ->where('status', 'posted')
            ->whereBetween('journal_date', [$start, $end])
            ->exists();

        $lockedMonths = AccountingPeriodLock::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('period_year', $meeting->fiscal_year)
            ->count();

        $shuReady = $shuPeriod && in_array($shuPeriod->status, ['calculated', 'distributed'], true);
        $decisionItems = $meeting->agendaItems()->where('requires_decision', true)->count();

        return [
            [
                'key' => 'agenda',
                'label' => 'Mata acara rapat sudah disusun',
                'passed' => $decisionItems > 0,
                'required' => true,
                'detail' => $decisionItems > 0 ? "{$decisionItems} mata acara memerlukan keputusan." : 'Susun mata acara, minimal satu yang memerlukan keputusan.',
            ],
            [
                'key' => 'no_draft_journals',
                'label' => 'Tidak ada jurnal draft pada tahun buku',
                'passed' => $draftCount === 0,
                'required' => true,
                'detail' => $draftCount === 0 ? 'Semua jurnal sudah diposting.' : "Masih ada {$draftCount} jurnal draft. Posting atau hapus terlebih dahulu.",
            ],
            [
                'key' => 'closing_journal',
                'label' => 'Jurnal penutup tahun buku sudah diposting',
                'passed' => $hasClosingJournal,
                'required' => true,
                'detail' => $hasClosingJournal ? 'Jurnal penutup ditemukan.' : "Buat dan posting jurnal penutup tahun {$meeting->fiscal_year}.",
            ],
            [
                'key' => 'shu_calculated',
                'label' => 'SHU tahun buku sudah dihitung',
                'passed' => $shuReady,
                'required' => true,
                'detail' => match (true) {
                    $shuPeriod === null => "Periode SHU tahun {$meeting->fiscal_year} belum dibuat.",
                    ! $shuReady => "Periode SHU berstatus {$shuPeriod->status}; hitung SHU terlebih dahulu.",
                    default => 'SHU setelah pajak: Rp '.number_format((float) $shuPeriod->shu_amount, 0, ',', '.'),
                },
            ],
            [
                'key' => 'board_report',
                'label' => 'Laporan pertanggungjawaban pengurus diunggah',
                'passed' => filled($meeting->board_report_path),
                'required' => true,
                'detail' => filled($meeting->board_report_path) ? 'Sudah diunggah.' : 'Unggah laporan pertanggungjawaban pengurus.',
            ],
            [
                'key' => 'supervisor_report',
                'label' => 'Laporan hasil pengawasan diunggah',
                'passed' => filled($meeting->supervisor_report_path),
                'required' => true,
                'detail' => filled($meeting->supervisor_report_path) ? 'Sudah diunggah.' : 'Unggah laporan hasil pengawasan dari pengawas.',
            ],
            [
                'key' => 'work_plan',
                'label' => 'Rencana kerja dan anggaran tahun berikutnya diunggah',
                'passed' => filled($meeting->work_plan_path),
                'required' => true,
                'detail' => filled($meeting->work_plan_path) ? 'Sudah diunggah.' : 'Unggah rencana kerja dan rencana anggaran pendapatan dan belanja.',
            ],
            [
                'key' => 'period_locked',
                'label' => 'Seluruh bulan tahun buku dikunci',
                'passed' => $lockedMonths >= 12,
                'required' => false,
                'detail' => $lockedMonths >= 12 ? 'Tahun buku sudah dikunci.' : "Baru {$lockedMonths} dari 12 bulan yang dikunci. Disarankan dikunci agar buku besar tidak berubah setelah bahan dibekukan.",
            ],
        ];
    }

    /**
     * @return list<string> label syarat wajib yang belum terpenuhi
     */
    public function unmetRequirements(RatMeeting $meeting): array
    {
        return collect($this->checks($meeting))
            ->filter(fn (array $check): bool => $check['required'] && ! $check['passed'])
            ->pluck('label')
            ->values()
            ->all();
    }

    public function resolveShuPeriod(RatMeeting $meeting): ?ShuPeriod
    {
        if ($meeting->shu_period_id) {
            return ShuPeriod::find($meeting->shu_period_id);
        }

        return ShuPeriod::query()
            ->where('cooperative_id', $meeting->cooperative_id)
            ->where('period_year', $meeting->fiscal_year)
            ->first();
    }
}
