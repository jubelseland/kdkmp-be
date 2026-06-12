<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\DepreciationEntry;
use App\Models\FixedAsset;
use App\Models\JournalEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Aset Test',
        'slug' => 'koperasi-aset-test-'.uniqid(),
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);

    $this->asset = FixedAsset::create([
        'cooperative_id' => $this->cooperative->id,
        'asset_code' => 'TEST-ASET-'.uniqid(),
        'asset_name' => 'Mesin Test',
        'asset_type' => 'mesin',
        'purchase_date' => now()->subMonths(3)->toDateString(),
        'purchase_price' => 12000000,
        'payment_method_type' => 'cash',
        'depreciation_method' => 'straight_line',
        'useful_life_value' => 5,
        'useful_life_unit' => 'years',
        'residual_value' => 0,
        'current_book_value' => 12000000,
        'accumulated_depreciation' => 0,
        'chart_of_account_id' => null,
        'depreciation_account_id' => null,
        'accumulation_account_id' => null,
        'status' => 'active',
        'notes' => null,
    ]);
});

it('tidak mengunci field akuntansi jika belum ada jurnal posted atau penyusutan', function (): void {
    expect($this->asset->financialFieldsAreLocked())->toBeFalse()
        ->and($this->asset->canBeDeleted())->toBeTrue();
});

it('mengunci field akuntansi jika ada jurnal referensi yang sudah diposting', function (): void {
    JournalEntry::create([
        'cooperative_id' => $this->cooperative->id,
        'journal_date' => now()->toDateString(),
        'description' => 'Test',
        'journal_type' => 'auto',
        'reference_type' => FixedAsset::class,
        'reference_id' => $this->asset->id,
        'status' => 'posted',
        'notes' => 'Jurnal pembelian aset tetap',
    ]);

    expect($this->asset->fresh()->financialFieldsAreLocked())->toBeTrue()
        ->and($this->asset->fresh()->canBeDeleted())->toBeFalse();
});

it('mengunci field akuntansi jika ada riwayat penyusutan', function (): void {
    DepreciationEntry::create([
        'fixed_asset_id' => $this->asset->id,
        'journal_entry_id' => null,
        'depreciation_date' => now()->toDateString(),
        'depreciation_amount' => 100000,
        'accumulated_depreciation_before' => 0,
        'accumulated_depreciation_after' => 100000,
        'book_value_before' => 12000000,
        'book_value_after' => 11900000,
        'period_month' => (int) now()->month,
        'period_year' => (int) now()->year,
    ]);

    expect($this->asset->fresh()->financialFieldsAreLocked())->toBeTrue()
        ->and($this->asset->fresh()->canBeDeleted())->toBeFalse();
});

it('mengizinkan hapus jika jurnal referensi masih draft', function (): void {
    JournalEntry::create([
        'cooperative_id' => $this->cooperative->id,
        'journal_date' => now()->toDateString(),
        'description' => 'Draft pembelian',
        'journal_type' => 'auto',
        'reference_type' => FixedAsset::class,
        'reference_id' => $this->asset->id,
        'status' => 'draft',
        'notes' => 'Jurnal otomatis pembelian aset tetap',
    ]);

    expect($this->asset->fresh()->canBeDeleted())->toBeTrue();
});

it('mengizinkan pembaruan nilai buku dan akumulasi penyusutan saat field akuntansi terkunci', function (): void {
    JournalEntry::create([
        'cooperative_id' => $this->cooperative->id,
        'journal_date' => now()->toDateString(),
        'description' => 'Pembelian aset',
        'journal_type' => 'auto',
        'reference_type' => FixedAsset::class,
        'reference_id' => $this->asset->id,
        'status' => 'posted',
        'notes' => 'Posted',
    ]);

    expect($this->asset->fresh()->financialFieldsAreLocked())->toBeTrue();

    $asset = $this->asset->fresh();
    $asset->current_book_value = 11900000;
    $asset->accumulated_depreciation = 100000;
    $asset->save();

    expect((float) $asset->fresh()->current_book_value)->toBe(11900000.0)
        ->and((float) $asset->fresh()->accumulated_depreciation)->toBe(100000.0);
});

it('menolak mengubah atribut terkunci saat penyusutan ada', function (): void {
    DepreciationEntry::create([
        'fixed_asset_id' => $this->asset->id,
        'journal_entry_id' => null,
        'depreciation_date' => now()->toDateString(),
        'depreciation_amount' => 100000,
        'accumulated_depreciation_before' => 0,
        'accumulated_depreciation_after' => 100000,
        'book_value_before' => 12000000,
        'book_value_after' => 11900000,
        'period_month' => max(1, ((int) now()->month) % 12),
        'period_year' => (int) now()->year,
    ]);

    $asset = $this->asset->fresh();
    $originalPrice = $asset->purchase_price;
    $asset->purchase_price = 500000;
    $asset->save();

    expect((float) $asset->fresh()->purchase_price)->toBe((float) $originalPrice);
});

it('melempar saat hapus jika tidak boleh dihapus', function (): void {
    JournalEntry::create([
        'cooperative_id' => $this->cooperative->id,
        'journal_date' => now()->toDateString(),
        'description' => 'Posted',
        'journal_type' => 'auto',
        'reference_type' => FixedAsset::class,
        'reference_id' => $this->asset->id,
        'status' => 'posted',
        'notes' => 'Catatan',
    ]);

    expect(fn () => $this->asset->fresh()->delete())->toThrow(RuntimeException::class);
});
