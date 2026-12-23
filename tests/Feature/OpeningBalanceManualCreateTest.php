<?php

declare(strict_types=1);

use App\Enums\CooperativeType;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Services\JournalEntryService;
use App\Services\OpeningBalanceService;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Manual OB',
        'slug' => 'koperasi-manual-ob-'.uniqid(),
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $this->cash = ChartOfAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'code' => '1-1001',
        'name' => 'Kas',
        'account_type' => 'asset',
        'normal_balance' => 'debit',
        'level' => 1,
        'order' => 1,
        'is_active' => true,
        'is_locked' => false,
    ]);

    $this->equity = ChartOfAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'code' => '3-1001',
        'name' => 'Modal',
        'account_type' => 'equity',
        'normal_balance' => 'credit',
        'level' => 1,
        'order' => 1,
        'is_active' => true,
        'is_locked' => false,
    ]);
});

it('membuat jurnal draft saldo awal manual yang seimbang', function (): void {
    $journal = app(OpeningBalanceService::class)->createManual(
        (int) $this->cooperative->id,
        '2026-01-01',
        'Saldo awal onboarding',
        [
            [
                'account_id' => $this->cash->id,
                'debit_amount' => 1_000_000,
                'credit_amount' => 0,
                'description' => 'Kas awal',
            ],
            [
                'account_id' => $this->equity->id,
                'debit_amount' => 0,
                'credit_amount' => 1_000_000,
                'description' => 'Modal awal',
            ],
        ],
    );

    expect($journal->journal_type)->toBe('opening_balance')
        ->and($journal->status)->toBe('draft')
        ->and($journal->description)->toBe('Saldo awal onboarding')
        ->and(JournalEntryDetail::query()->where('journal_entry_id', $journal->id)->count())->toBe(2);
});

it('menolak input saldo awal yang tidak seimbang', function (): void {
    app(OpeningBalanceService::class)->createManual(
        (int) $this->cooperative->id,
        '2026-01-01',
        'Tidak seimbang',
        [
            [
                'account_id' => $this->cash->id,
                'debit_amount' => 1_000_000,
                'credit_amount' => 0,
            ],
            [
                'account_id' => $this->equity->id,
                'debit_amount' => 0,
                'credit_amount' => 500_000,
            ],
        ],
    );
})->throws(RuntimeException::class);

it('menolak jika sudah ada jurnal saldo awal posted pada tanggal yang sama', function (): void {
    JournalEntry::create([
        'cooperative_id' => $this->cooperative->id,
        'journal_date' => '2026-01-01',
        'description' => 'Existing',
        'journal_type' => 'opening_balance',
        'status' => 'posted',
        'notes' => 'Existing posted',
    ]);

    app(OpeningBalanceService::class)->createManual(
        (int) $this->cooperative->id,
        '2026-01-01',
        'Duplikat',
        [
            [
                'account_id' => $this->cash->id,
                'debit_amount' => 1000,
                'credit_amount' => 0,
            ],
            [
                'account_id' => $this->equity->id,
                'debit_amount' => 0,
                'credit_amount' => 1000,
            ],
        ],
    );
})->throws(RuntimeException::class, 'Sudah ada jurnal saldo awal');

it('menolak akun yang diisi lebih dari satu kali', function (): void {
    expect(fn () => app(OpeningBalanceService::class)->createManual(
        (int) $this->cooperative->id,
        '2026-01-01',
        'Saldo awal ganda',
        [
            ['account_id' => $this->cash->id, 'debit_amount' => 1_000_000, 'credit_amount' => 0],
            ['account_id' => $this->equity->id, 'debit_amount' => 0, 'credit_amount' => 600_000],
            ['account_id' => (string) $this->equity->id, 'debit_amount' => 0, 'credit_amount' => 400_000],
        ],
    ))->toThrow(RuntimeException::class, 'Satu akun hanya boleh diisi satu kali');

    expect(JournalEntry::query()->count())->toBe(0);
});

it('menolak posting saldo awal kedua pada tanggal yang sama, kecuali yang pertama sudah dibalik', function (): void {
    $create = fn (): JournalEntry => app(OpeningBalanceService::class)->createManual(
        (int) $this->cooperative->id,
        '2026-01-01',
        'Saldo awal',
        [
            ['account_id' => $this->cash->id, 'debit_amount' => 1_000_000, 'credit_amount' => 0],
            ['account_id' => $this->equity->id, 'debit_amount' => 0, 'credit_amount' => 1_000_000],
        ],
    );
    $first = $create();
    $second = $create();
    $service = app(JournalEntryService::class);

    $first = $service->post($first);

    expect(fn () => $service->post($second))->toThrow(Exception::class, 'Sudah ada jurnal saldo awal yang diposting')
        ->and($second->fresh()->status)->toBe('draft');

    $service->reverse($first);

    expect($service->post($second->fresh())->status)->toBe('posted');
});
