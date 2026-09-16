<?php

use App\Enums\CooperativeType;
use App\Enums\FollowUpStatus;
use App\Enums\MonitoringAspect;
use App\Enums\MonitoringStatus;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\Pages\CreateMonitoring;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\ReportingPeriod;
use App\Models\User;
use Database\Seeders\PembinaRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('menghitung batas tindak lanjut 90 hari sejak tanggal LHP', function (): void {
    expect(CooperativeMonitoring::computeFollowUpDueAt('2026-01-10')?->toDateString())->toBe('2026-04-10')
        ->and(CooperativeMonitoring::computeFollowUpDueAt(null))->toBeNull();
});

it('menyimpan field BA LHP termasuk temuan per aspek KKPKK', function (): void {
    $cooperative = Cooperative::create([
        'name' => 'Koperasi BA LHP',
        'slug' => 'koperasi-ba-lhp-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 1,
        'start_date' => '2026-01-01',
        'end_date' => '2026-03-31',
        'status' => 'open',
    ]);

    $monitoring = CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'status' => MonitoringStatus::Sudah->value,
        'visit_date' => '2026-02-05',
        'assignment_letter_number' => 'SP/01/II/2026',
        'lhp_date' => '2026-02-10',
        'follow_up_due_at' => CooperativeMonitoring::computeFollowUpDueAt('2026-02-10')?->toDateString(),
        'attendees' => [
            ['name' => 'Budi', 'role' => 'Ketua'],
            ['name' => 'Siti', 'role' => 'Sekretaris'],
        ],
        'monev_team' => [
            ['name' => 'Petugas A'],
            ['name' => 'Petugas B'],
        ],
        'pad_number' => 'PAD-001',
        'npwp' => '10.20.30.40-50.000',
        'members_male' => 40,
        'members_female' => 35,
        'shu_override' => 1500000,
    ]);

    $monitoring->findings()->createMany([
        [
            'aspect' => MonitoringAspect::TataKelola->value,
            'finding' => 'Rapat anggota belum terdokumentasi lengkap',
            'recommendation' => 'Lengkapi notulen RAT dalam 30 hari',
            'status' => FollowUpStatus::Open->value,
            'sort' => 0,
        ],
        [
            'aspect' => MonitoringAspect::Permodalan->value,
            'finding' => 'Modal sendiri masih tipis',
            'recommendation' => 'Tingkatkan simpanan pokok/wajib',
            'status' => FollowUpStatus::Open->value,
            'sort' => 1,
        ],
    ]);

    expect($monitoring->fresh())
        ->assignment_letter_number->toBe('SP/01/II/2026')
        ->follow_up_due_at->toDateString()->toBe('2026-05-11')
        ->attendees->toHaveCount(2)
        ->monev_team->toHaveCount(2)
        ->and($monitoring->findings()->count())->toBe(2)
        ->and($monitoring->findings()->first()?->aspect)->toBe(MonitoringAspect::TataKelola)
        ->and((float) $monitoring->fresh()->shu_override)->toBe(1500000.0);
});

it('form monitoring menyimpan BA LHP lewat halaman create pembina', function (): void {
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Form BA',
        'slug' => 'koperasi-form-ba-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 2,
        'start_date' => '2026-04-01',
        'end_date' => '2026-06-30',
        'status' => 'open',
    ]);

    $pembina = User::factory()->dinas()->create();
    $pembina->assignRole('pembina');

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($pembina);

    Livewire::test(CreateMonitoring::class, [
        'parentRecord' => $cooperative,
    ])
        ->fillForm([
            'reporting_period_id' => $period->id,
            'status' => MonitoringStatus::Sudah->value,
            'visit_date' => '2026-05-12',
            'assignment_letter_number' => 'SP/12/V/2026',
            'lhp_date' => '2026-05-15',
            'officer_name' => 'Tim Monev Kecamatan',
            'attendees' => [
                ['name' => 'Andi', 'role' => 'Ketua'],
            ],
            'monev_team' => [
                ['name' => 'Pembina 1'],
            ],
            'pad_number' => 'PAD-88',
            'business_volume_override' => 2500000,
            'findings' => [
                [
                    'aspect' => MonitoringAspect::KinerjaKeuangan->value,
                    'finding' => 'Omset belum tercatat rutin',
                    'recommendation' => 'Input transaksi harian di SIMERAHPUTIH',
                    'status' => FollowUpStatus::Open->value,
                ],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $monitoring = CooperativeMonitoring::query()
        ->where('cooperative_id', $cooperative->id)
        ->where('reporting_period_id', $period->id)
        ->first();

    expect($monitoring)->not->toBeNull()
        ->and($monitoring->assignment_letter_number)->toBe('SP/12/V/2026')
        ->and($monitoring->follow_up_due_at?->toDateString())->toBe('2026-08-13')
        ->and($monitoring->attendees)->toHaveCount(1)
        ->and($monitoring->findings)->toHaveCount(1)
        ->and($monitoring->findings->first()?->status)->toBe(FollowUpStatus::Open)
        ->and($monitoring->created_by)->toBe($pembina->id);
});
