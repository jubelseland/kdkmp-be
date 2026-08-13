<?php

use App\Enums\CooperativeType;
use App\Helpers\NumberGenerator;
use App\Helpers\NumberGeneratorMultiTenant;
use App\Models\Cooperative;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('menghasilkan nomor transaksi simpanan dengan format TRX tunggal', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-num-'.uniqid(),
        'name' => 'Koperasi Number',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $fromFacade = NumberGenerator::generateSavingTransactionReferenceNumber((int) $cooperative->id);
    $fromAlias = NumberGeneratorMultiTenant::generateSavingTransactionReference((int) $cooperative->id);

    expect($fromFacade)->toMatch('/^TRX\d{8}[A-Z0-9]{4}$/')
        ->and($fromAlias)->toMatch('/^TRX\d{8}[A-Z0-9]{4}$/')
        ->and($fromFacade)->not->toStartWith('STRX');
});

it('menghasilkan nomor pinjaman dan pembayaran dari sumber yang sama', function (): void {
    $suffix = uniqid();

    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-loan-num-'.$suffix,
        'name' => 'Koperasi Loan Number',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $loanNumber = NumberGenerator::generateLoanNumber((int) $cooperative->id);
    $paymentRef = NumberGenerator::generateLoanPaymentReference((int) $cooperative->id);
    $aliasLoan = NumberGeneratorMultiTenant::generateLoanNumber((int) $cooperative->id);

    expect($loanNumber)->toMatch('/^LOAN\d{8}[A-Z0-9]{4}$/')
        ->and($paymentRef)->toMatch('/^LPAY\d{8}[A-Z0-9]{4}$/')
        ->and($aliasLoan)->toMatch('/^LOAN\d{8}[A-Z0-9]{4}$/');
});

it('menghasilkan nomor jurnal dengan format tipe per bulan', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-jurnal-num-'.uniqid(),
        'name' => 'Koperasi Jurnal Number',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $number = NumberGenerator::generateJournalNumber((int) $cooperative->id, 'general', '2026-05-10');

    expect($number)->toBe('JU/2026/05/0001')
        ->and(NumberGenerator::journalTypeCode('adjusting'))->toBe('ADJ');
});

it('menghasilkan nomor SHU unik per koperasi', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-shu-num-'.uniqid(),
        'name' => 'Koperasi SHU Number',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $ref = NumberGenerator::generateShuPayoutReference((int) $cooperative->id);

    expect($ref)->toMatch('/^SHU\d{8}[A-Z0-9]{4}$/');
});
