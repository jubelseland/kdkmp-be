<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function makeCooperativeForJournalNumberTest(): Cooperative
{
    return Cooperative::create([
        'name' => 'Koperasi Nomor Jurnal',
        'slug' => 'koperasi-nomor-jurnal',
        'village_id' => null,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);
}

it('membuat nomor jurnal dengan format tipe per bulan', function () {
    $cooperative = makeCooperativeForJournalNumberTest();

    $generalFirst = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-05-10',
        'description' => 'General 1',
        'journal_type' => 'general',
        'status' => 'draft',
    ]);

    $generalSecond = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-05-12',
        'description' => 'General 2',
        'journal_type' => 'general',
        'status' => 'draft',
    ]);

    $adjustingFirst = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-05-15',
        'description' => 'Adjusting 1',
        'journal_type' => 'adjusting',
        'status' => 'draft',
    ]);

    expect($generalFirst->journal_number)->toBe('JU/2026/05/0001');
    expect($generalSecond->journal_number)->toBe('JU/2026/05/0002');
    expect($adjustingFirst->journal_number)->toBe('ADJ/2026/05/0001');
});

it('mereset nomor jurnal pada bulan baru', function () {
    $cooperative = makeCooperativeForJournalNumberTest();

    $mayEntry = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-05-25',
        'description' => 'General Mei',
        'journal_type' => 'general',
        'status' => 'draft',
    ]);

    $juneEntry = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-06-01',
        'description' => 'General Juni',
        'journal_type' => 'general',
        'status' => 'draft',
    ]);

    expect($mayEntry->journal_number)->toBe('JU/2026/05/0001');
    expect($juneEntry->journal_number)->toBe('JU/2026/06/0001');
});
