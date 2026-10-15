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
use App\Support\MonitoringBankOptions;
use Database\Seeders\PembinaRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('menghitung batas tindak lanjut 90 hari sejak tanggal LHP', function (): void {
    expect(CooperativeMonitoring::computeFollowUpDueAt('2026-01-10')?->toDateString())->toBe('2026-04-10')
        ->and(CooperativeMonitoring::computeFollowUpDueAt(null))->toBeNull();
});

it('menentukan status otomatis dari tanggal kunjungan', function (): void {
    expect(CooperativeMonitoring::statusFromVisitDate('2026-05-12'))->toBe(MonitoringStatus::Sudah)
        ->and(CooperativeMonitoring::statusFromVisitDate(null))->toBe(MonitoringStatus::Belum)
        ->and(CooperativeMonitoring::statusFromVisitDate(''))->toBe(MonitoringStatus::Belum);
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
        'pad_number' => 'AHU-001234',
        'business_license_number' => 'NIB-998877',
        'npwp' => '10.20.30.40-50.000',
        'members_male' => 40,
        'members_female' => 35,
        'bank_name' => 'BTN',
        'bank_account_number' => '1234567890',
        'bank_account_holder_name' => 'Koperasi BA LHP',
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
        ->pad_number->toBe('AHU-001234')
        ->business_license_number->toBe('NIB-998877')
        ->bank_name->toBe('BTN')
        ->bank_account_holder_name->toBe('Koperasi BA LHP')
        ->and($monitoring->findings()->count())->toBe(2)
        ->and($monitoring->findings()->first()?->aspect)->toBe(MonitoringAspect::TataKelola)
        ->and((float) $monitoring->fresh()->shu_override)->toBe(1500000.0)
        ->and((int) $monitoring->members_male + (int) $monitoring->members_female)->toBe(75);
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
            'visit_date' => '2026-05-12',
            'assignment_letter_number' => 'SP/12/V/2026',
            'lhp_date' => '2026-05-15',
            'attendees' => [
                ['name' => 'Andi', 'role' => 'Ketua'],
            ],
            'monev_team' => [
                ['name' => 'Pembina 1'],
            ],
            'pad_number' => 'AHU-88',
            'business_license_number' => 'NIB-123',
            'members_male' => 10,
            'members_female' => 15,
            'bank_name' => MonitoringBankOptions::OTHER,
            'bank_name_other' => 'Bank Syariah Sejahtera',
            'bank_account_number' => '9876543210',
            'bank_account_holder_name' => 'Koperasi Form BA',
            'business_volume_override' => 2500000,
            'findings' => [
                [
                    'aspect' => MonitoringAspect::KinerjaKeuangan->value,
                    'finding' => 'Omset belum tercatat rutin',
                    'recommendation' => 'Input transaksi harian di SIMERAHPUTIH',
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
        ->and($monitoring->status)->toBe(MonitoringStatus::Sudah)
        ->and($monitoring->assignment_letter_number)->toBe('SP/12/V/2026')
        ->and($monitoring->follow_up_due_at?->toDateString())->toBe('2026-08-13')
        ->and($monitoring->attendees)->toHaveCount(1)
        ->and($monitoring->monev_team)->toHaveCount(1)
        ->and($monitoring->monevTeamLabel())->toBe('Pembina 1')
        ->and($monitoring->findings)->toHaveCount(1)
        ->and($monitoring->findings->first()?->status)->toBe(FollowUpStatus::Open)
        ->and($monitoring->created_by)->toBe($pembina->id)
        ->and($monitoring->pad_number)->toBe('AHU-88')
        ->and($monitoring->business_license_number)->toBe('NIB-123')
        ->and($monitoring->bank_name)->toBe('Bank Syariah Sejahtera')
        ->and($monitoring->bank_account_number)->toBe('9876543210')
        ->and($monitoring->bank_account_holder_name)->toBe('Koperasi Form BA')
        ->and((int) $monitoring->members_male + (int) $monitoring->members_female)->toBe(25);
});

it('menyimpan nama bank dari daftar tanpa field lainnya', function (): void {
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Bank List',
        'slug' => 'koperasi-bank-list-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $period = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 3,
        'start_date' => '2026-07-01',
        'end_date' => '2026-09-30',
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
            'bank_name' => 'BRI',
            'bank_account_number' => '111122223333',
            'bank_account_holder_name' => 'Koperasi BRI',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $monitoring = CooperativeMonitoring::query()
        ->where('cooperative_id', $cooperative->id)
        ->first();

    expect($monitoring)->not->toBeNull()
        ->and($monitoring->status)->toBe(MonitoringStatus::Belum)
        ->and($monitoring->bank_name)->toBe('BRI')
        ->and($monitoring->bank_account_holder_name)->toBe('Koperasi BRI');
});

it('lampiran BA/LHP bisa lebih dari satu file PDF dan JPG', function (): void {
    Storage::fake('s3-proxy');
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Lampiran',
        'slug' => 'koperasi-lampiran-'.uniqid(),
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
            'attachment_paths' => [
                UploadedFile::fake()->createWithContent('lhp.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"),
                UploadedFile::fake()->image('foto-kunjungan.jpg', 200, 200),
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $monitoring = CooperativeMonitoring::query()->where('cooperative_id', $cooperative->id)->firstOrFail();

    expect($monitoring->attachment_paths)->toHaveCount(2)
        ->and($monitoring->attachment_urls)->toHaveCount(2);

    foreach ($monitoring->attachment_paths as $path) {
        Storage::disk('s3-proxy')->assertExists($path);
    }
});

it('menolak lampiran BA/LHP selain PDF, JPG, atau PNG', function (): void {
    Storage::fake('s3-proxy');
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Lampiran Salah',
        'slug' => 'koperasi-lampiran-salah-'.uniqid(),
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
            'attachment_paths' => [
                UploadedFile::fake()->createWithContent('catatan.docx', 'PK bukan pdf'),
            ],
        ])
        ->call('create')
        ->assertHasFormErrors(['attachment_paths']);

    expect(CooperativeMonitoring::query()->where('cooperative_id', $cooperative->id)->exists())->toBeFalse();
});

it('dokumentasi foto kegiatan bisa lebih dari satu foto', function (): void {
    Storage::fake('s3-proxy');
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Foto',
        'slug' => 'koperasi-foto-'.uniqid(),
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
            'photo_paths' => [
                UploadedFile::fake()->image('kegiatan-1.jpg', 200, 200),
                UploadedFile::fake()->image('kegiatan-2.png', 200, 200),
                UploadedFile::fake()->image('kegiatan-3.jpg', 200, 200),
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $monitoring = CooperativeMonitoring::query()->where('cooperative_id', $cooperative->id)->firstOrFail();

    expect($monitoring->photo_paths)->toHaveCount(3)
        ->and($monitoring->photo_urls)->toHaveCount(3);

    foreach ($monitoring->photo_paths as $path) {
        Storage::disk('s3-proxy')->assertExists($path);
    }
});

it('menolak file non-gambar di dokumentasi foto kegiatan', function (): void {
    Storage::fake('s3-proxy');
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Foto Salah',
        'slug' => 'koperasi-foto-salah-'.uniqid(),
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
            'photo_paths' => [
                UploadedFile::fake()->createWithContent('lhp.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"),
            ],
        ])
        ->call('create')
        ->assertHasFormErrors(['photo_paths']);

    expect(CooperativeMonitoring::query()->where('cooperative_id', $cooperative->id)->exists())->toBeFalse();
});

it('menampilkan alasan penolakan asli untuk lampiran PDF berbahaya', function (): void {
    Storage::fake('s3-proxy');
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    $cooperative = Cooperative::create([
        'name' => 'Koperasi PDF Berbahaya',
        'slug' => 'koperasi-pdf-berbahaya-'.uniqid(),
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

    $component = Livewire::test(CreateMonitoring::class, [
        'parentRecord' => $cooperative,
    ])
        ->fillForm([
            'reporting_period_id' => $period->id,
            'attachment_paths' => [
                UploadedFile::fake()->createWithContent('lhp.pdf', "%PDF-1.4\n<< /S /JavaScript /JS (app.alert(1)) >>\n%%EOF"),
            ],
        ])
        ->call('create')
        ->assertHasFormErrors(['attachment_paths']);

    expect($component->errors()->first('data.attachment_paths'))->toContain('konten berbahaya');
});
