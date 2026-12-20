<?php

use App\Enums\CooperativeType;
use App\Enums\RatMeetingStatus;
use App\Enums\RatMeetingType;
use App\Models\AccountingPeriodLock;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Models\RatMeeting;
use App\Models\RatMeetingMaterial;
use App\Models\ShuPeriod;
use App\Services\RatAgendaService;
use App\Services\RatMaterialService;
use App\Services\RatReadinessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    foreach (require database_path('seeders/chart_of_accounts_data.php') as $account) {
        ChartOfAccount::create([...$account, 'cooperative_id' => null]);
    }

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Uji RAT', 'slug' => 'koperasi-uji-rat', 'village_id' => 1,
        'status' => 'active', 'type' => CooperativeType::Umum,
    ]);

    $this->journal = function (string $date, array $lines, string $status = 'posted', string $type = 'general'): void {
        $journal = JournalEntry::create([
            'cooperative_id' => $this->cooperative->id, 'journal_date' => $date, 'journal_type' => $type,
            'status' => $status, 'description' => 'Uji', 'posted_at' => $status === 'posted' ? now() : null,
        ]);

        foreach ($lines as $code => [$debit, $credit]) {
            JournalEntryDetail::create([
                'journal_entry_id' => $journal->id, 'chart_of_account_id' => ChartOfAccount::where('code', $code)->value('id'),
                'debit_amount' => $debit, 'credit_amount' => $credit,
            ]);
        }
    };

    $meetingFactory = fn (array $attributes = []): RatMeeting => RatMeeting::create([
        'cooperative_id' => $this->cooperative->id, 'fiscal_year' => 2026, 'meeting_type' => RatMeetingType::Annual,
        'mode' => 'tatap_muka', 'title' => 'RAT Tahun Buku 2026', 'scheduled_at' => '2027-03-15 09:00:00',
        'status' => RatMeetingStatus::Draft, ...$attributes,
    ]);

    $this->makeReady = function (): ShuPeriod {
        ($this->journal)('2026-06-01', ['1101' => [10_000_000, 0], '4205' => [0, 10_000_000]]);
        ($this->journal)('2026-12-31', ['4205' => [10_000_000, 0], '3106' => [0, 10_000_000]], 'posted', 'closing');

        foreach (range(1, 12) as $month) {
            AccountingPeriodLock::create(['cooperative_id' => $this->cooperative->id, 'period_year' => 2026, 'period_month' => $month, 'locked_at' => now()]);
        }

        $period = ShuPeriod::create([
            'cooperative_id' => $this->cooperative->id, 'period_year' => 2026,
            'period_start_date' => '2026-01-01', 'period_end_date' => '2026-12-31',
            'shu_before_tax' => 10_000_000, 'shu_amount' => 10_000_000, 'status' => 'calculated',
        ]);

        $period->allocations()->create([
            'allocation_name' => 'Anggota Berjasa', 'allocation_code' => 'jasa_usaha', 'allocation_type' => 'wajib',
            'percentage' => 100, 'amount' => 10_000_000, 'is_active' => true, 'order' => 1,
        ]);

        return $period;
    };

    // RAT tahunan wajib punya mata acara yang memerlukan keputusan sebelum diumumkan.
    $this->meeting = function (array $attributes = []) use ($meetingFactory): RatMeeting {
        $meeting = $meetingFactory($attributes);
        app(RatAgendaService::class)->createDefaultAgenda($meeting);

        return $meeting;
    };

    $this->documents = ['board_report_path' => 'rat/lpj.pdf', 'supervisor_report_path' => 'rat/pengawas.pdf', 'work_plan_path' => 'rat/rapb.pdf'];
});

it('menandai syarat yang belum terpenuhi pada RAT baru', function (): void {
    ($this->journal)('2026-05-01', ['1101' => [500_000, 0], '4205' => [0, 500_000]], 'draft');

    $unmet = app(RatReadinessService::class)->unmetRequirements(($this->meeting)());

    expect($unmet)->toContain('Tidak ada jurnal draft pada tahun buku')
        ->toContain('Jurnal penutup tahun buku sudah diposting')
        ->toContain('SHU tahun buku sudah dihitung')
        ->toContain('Laporan hasil pengawasan diunggah')
        ->not->toContain('Seluruh bulan tahun buku dikunci');
});

it('menolak mengumumkan RAT yang belum siap dan tidak membuat bahan', function (): void {
    $meeting = ($this->meeting)();

    expect(fn () => app(RatMaterialService::class)->announce($meeting))
        ->toThrow(Exception::class, 'Syarat yang belum terpenuhi');

    expect($meeting->fresh()->status)->toBe(RatMeetingStatus::Draft)
        ->and(RatMeetingMaterial::count())->toBe(0);
});

it('mengumumkan RAT yang siap dan membekukan lima bahan', function (): void {
    $period = ($this->makeReady)();
    $meeting = app(RatMaterialService::class)->announce(($this->meeting)($this->documents), 7);

    expect($meeting->status)->toBe(RatMeetingStatus::Announced)
        ->and($meeting->shu_period_id)->toBe($period->id)
        ->and($meeting->announced_by)->toBe(7)
        ->and($meeting->materials()->pluck('material_type')->sort()->values()->all())->toBe([
            'balance_sheet', 'cash_flow', 'equity_statement', 'income_statement', 'shu_calculation',
        ]);

    $shu = $meeting->materials()->where('material_type', RatMeetingMaterial::SHU_CALCULATION)->first()->payload;

    expect($shu['shu_amount'])->toEqual(10_000_000)
        ->and($shu['allocations'][0]['code'])->toBe('jasa_usaha');
});

it('bahan yang dibekukan tidak berubah walau buku besar berubah sesudahnya', function (): void {
    ($this->makeReady)();
    $meeting = app(RatMaterialService::class)->announce(($this->meeting)($this->documents));
    $before = $meeting->materials()->where('material_type', RatMeetingMaterial::INCOME_STATEMENT)->first()->payload;

    AccountingPeriodLock::where('period_month', 12)->delete();
    ($this->journal)('2026-12-30', ['1101' => [3_000_000, 0], '4205' => [0, 3_000_000]]);

    $material = $meeting->materials()->where('material_type', RatMeetingMaterial::INCOME_STATEMENT)->first();

    expect($material->payload)->toBe($before)
        ->and(fn () => $material->update(['title' => 'Ubah']))->toThrow(LogicException::class);
});

it('mengunci tahun buku, periode SHU, dan dokumen setelah diumumkan', function (): void {
    ($this->makeReady)();
    $meeting = app(RatMaterialService::class)->announce(($this->meeting)($this->documents));

    expect(fn () => $meeting->update(['fiscal_year' => 2025]))->toThrow(LogicException::class);
    expect(fn () => $meeting->fresh()->update(['supervisor_report_path' => 'lain.pdf']))->toThrow(LogicException::class);

    $meeting->fresh()->update(['location' => 'Balai Desa']);

    expect($meeting->fresh()->location)->toBe('Balai Desa');
});

it('menolak RAT kedua untuk tahun buku yang sama', function (): void {
    ($this->makeReady)();
    app(RatMaterialService::class)->announce(($this->meeting)($this->documents));

    expect(fn () => app(RatMaterialService::class)->announce(($this->meeting)($this->documents)))
        ->toThrow(Exception::class, 'Sudah ada RAT tahun buku 2026');
});

it('rapat luar biasa dapat diumumkan tanpa bahan keuangan', function (): void {
    $meeting = app(RatMaterialService::class)->announce(($this->meeting)(['meeting_type' => RatMeetingType::Extraordinary]));

    expect($meeting->status)->toBe(RatMeetingStatus::Announced)
        ->and($meeting->materials()->count())->toBe(0);
});

it('membatalkan rapat dengan alasan', function (): void {
    $meeting = app(RatMaterialService::class)->cancel(($this->meeting)(), 'Ditunda karena bencana');

    expect($meeting->status)->toBe(RatMeetingStatus::Cancelled)
        ->and($meeting->cancellation_reason)->toBe('Ditunda karena bencana');
});
