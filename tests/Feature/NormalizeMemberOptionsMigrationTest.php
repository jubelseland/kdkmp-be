<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

it('mengubah label lama menjadi kode dan membiarkan nilai yang tidak dikenal', function (): void {
    Log::spy();

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Migrasi',
        'slug' => 'koperasi-migrasi',
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);
    $member = fn (?string $occupation, ?string $education): Member => Member::create([
        'cooperative_id' => $cooperative->id,
        'full_name' => 'Anggota',
        'occupation' => $occupation,
        'education' => $education,
    ]);

    $labels = $member('Karyawan Swasta', 'S1');
    $codes = $member('pns', 'sma');
    $unknown = $member('Astronot', null);
    $deleted = $member('TNI', 'SMA/MA/SMK/Sederajat');
    $deleted->delete();

    $migration = require database_path('migrations/2026_12_18_012639_normalize_member_occupation_and_education.php');

    ob_start();
    $migration->up();
    $output = ob_get_clean();

    $stored = fn (Member $record): array => Member::withTrashed()->findOrFail($record->id)->only(['occupation', 'education']);

    expect($stored($labels))->toBe(['occupation' => 'karyawan_swasta', 'education' => 's1'])
        ->and($stored($codes))->toBe(['occupation' => 'pns', 'education' => 'sma'])
        ->and($stored($unknown))->toBe(['occupation' => 'Astronot', 'education' => null])
        ->and($stored($deleted))->toBe(['occupation' => 'tni', 'education' => 'sma'])
        ->and($output)->toContain('Astronot');

    Log::shouldHaveReceived('warning')->once();
});
