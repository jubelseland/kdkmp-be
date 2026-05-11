<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Services\DepreciationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    $this->cooperative = Cooperative::create([
        'name' => 'Koperasi Catch-up Test',
        'slug' => 'koperasi-catchup-test-'.uniqid(),
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::Umum,
    ]);
});

it('catch-up mengembalikan nol saat tidak ada aset aktif untuk koperasi', function (): void {
    $result = DepreciationService::syncDepreciationCatchUpToCurrentMonth($this->cooperative->id);

    expect($result['processed'])->toBe(0)
        ->and($result['skipped'])->toBe(0)
        ->and($result['errors'])->toBe(0);
});
