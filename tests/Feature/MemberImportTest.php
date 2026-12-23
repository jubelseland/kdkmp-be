<?php

use App\Enums\CooperativeType;
use App\Exports\MemberExport;
use App\Exports\MemberTemplateDataSheet;
use App\Exports\MemberTemplateExport;
use App\Filament\Resources\Members\Pages\ListMembers;
use App\Imports\MemberImport;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingType;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

uses(RefreshDatabase::class);

function createCooperativeForMemberImport(): Cooperative
{
    return Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000999',
        'name' => 'Koperasi Import Test',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);
}

it('template menandai kolom wajib dengan asterisk', function (): void {
    $headings = (new MemberTemplateDataSheet)->headings();

    expect($headings[0])->toBe('Nama Lengkap *')
        ->and($headings[1])->toBe('Jenis Kelamin *')
        ->and($headings[2])->toBe('NIK *')
        ->and($headings[3])->toBe('No. Telepon *')
        ->and($headings)->toHaveCount(6);
});

it('template export memuat sheet data dan petunjuk', function (): void {
    $filename = 'test-member-template.xlsx';

    Excel::store(new MemberTemplateExport, $filename, 'local');

    $path = storage_path('app/private/'.$filename);

    $spreadsheet = IOFactory::load($path);

    expect($spreadsheet->getSheetCount())->toBe(2)
        ->and($spreadsheet->getSheet(0)->getTitle())->toBe('Data Anggota')
        ->and($spreadsheet->getSheet(1)->getTitle())->toBe('Petunjuk')
        ->and($spreadsheet->getSheet(0)->getCell('A2')->getValue())->toBeNull()
        ->and($spreadsheet->getSheet(1)->getCell('A12')->getValue())->toBe('Status')
        ->and($spreadsheet->getSheet(0)->getCell('B2')->getDataValidation()->getFormula1())->toBe('"L,P"')
        ->and($spreadsheet->getSheet(0)->getCell('C2')->getDataValidation()->getFormula1())->toBe('16')
        ->and($spreadsheet->getSheet(0)->getCell('F2')->getDataValidation()->getType())->toBe('date');

    @unlink($path);
});

it('mengisi templat dengan anggota yang sudah ada tanpa merusak NIK dan telepon', function (): void {
    $cooperative = createCooperativeForMemberImport();
    Member::create([
        'cooperative_id' => $cooperative->id, 'nik' => '3201234567890001', 'full_name' => 'Anggota Ada',
        'gender' => 'female', 'phone' => '081200000001', 'address' => 'Jl. Ada 1', 'join_date' => '2023-02-01',
    ]);

    Excel::store(new MemberTemplateExport($cooperative), 'test-member-filled.xlsx', 'local');
    $path = storage_path('app/private/test-member-filled.xlsx');
    $sheet = IOFactory::load($path)->getSheet(0);
    @unlink($path);

    expect($sheet->getCell('B2')->getValue())->toBe('P')
        ->and($sheet->getCell('C2')->getValue())->toBe('3201234567890001')
        ->and($sheet->getCell('D2')->getValue())->toBe('081200000001')
        ->and($sheet->getCell('F2')->getValue())->toBe('2023-02-01');
});

it('langsung mengaktifkan anggota lama bila dipilih saat impor', function (): void {
    $cooperative = createCooperativeForMemberImport();
    Auth::login(User::factory()->create(['cooperative_id' => $cooperative->id]));

    foreach (['Pokok' => 'SP', 'Wajib' => 'SW', 'Sukarela' => 'SS'] as $name => $code) {
        SavingType::create([
            'cooperative_id' => $cooperative->id, 'name' => "Simpanan {$name}", 'code' => $code,
            'minimum_amount' => 0, 'is_active' => true,
        ]);
    }

    $importer = new MemberImport(activate: true);
    $importer->collection(collect([collect([
        'nama_lengkap' => 'Anggota Lama', 'jenis_kelamin' => 'L', 'nik' => '3201234567890044',
        'no_telepon' => '081234567844', 'tanggal_bergabung' => '2020-05-01',
    ])]));

    $member = Member::query()->where('nik', '3201234567890044')->firstOrFail();

    expect($importer->getErrors())->toBe([])
        ->and($importer->getActivatedCount())->toBe(1)
        ->and($member->membership_status)->toBe('active')
        ->and($member->join_date->toDateString())->toBe('2020-05-01')
        ->and($member->savingAccounts()->count())->toBe(3);
});

it('menolak impor langsung aktif bila jenis simpanan belum lengkap', function (): void {
    $cooperative = createCooperativeForMemberImport();
    Auth::login(User::factory()->create(['cooperative_id' => $cooperative->id]));

    (new MemberImport(activate: true))->collection(collect());
})->throws(Exception::class, 'jenis simpanan');

it('mengimpor baris dengan header template baru', function (): void {
    $cooperative = createCooperativeForMemberImport();
    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);

    Auth::login($user);

    $rows = collect([
        collect([
            'nama_lengkap' => 'Andi Wijaya',
            'jenis_kelamin' => 'L',
            'nik' => '3201234567890099',
            'no_telepon' => '081234567899',
            'email' => 'andi.wijaya@example.com',
            'password' => 'rahasia123',
            'tempat_lahir' => 'Jakarta',
            'tanggal_lahir' => '1990-01-01',
            'tanggal_bergabung' => '2024-06-01',
            'alamat' => 'Jl. Contoh No. 1',
            'pekerjaan' => 'Karyawan Swasta',
            'pendidikan' => 'S1',
            'penghasilan_bulanan' => 5000000,
            'nama_kontak_darurat' => 'Budi Wijaya',
            'no_telepon_kontak_darurat' => '081298765499',
        ]),
    ]);

    $importer = new MemberImport;
    $importer->collection($rows);

    expect($importer->getSuccessCount())->toBe(1)
        ->and($importer->getFailureCount())->toBe(0);

    $member = Member::query()
        ->where('cooperative_id', $cooperative->id)
        ->where('nik', '3201234567890099')
        ->first();

    expect($member)->not->toBeNull()
        ->and($member->full_name)->toBe('Andi Wijaya')
        ->and($member->membership_status)->toBe('pending')
        ->and($member->user?->email)->toBe('andi.wijaya@example.com');
});

it('mengimpor baris dengan header legacy snake_case', function (): void {
    $cooperative = createCooperativeForMemberImport();
    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);

    Auth::login($user);

    $rows = collect([
        collect([
            'nama_lengkap' => 'Rina Melati',
            'jenis_kelamin' => 'P',
            'nik' => '3201234567890088',
            'no_telepon' => '082345678988',
        ]),
    ]);

    $importer = new MemberImport;
    $importer->collection($rows);

    expect($importer->getErrors())->toBe([])
        ->and($importer->getSuccessCount())->toBe(1);

    expect(Member::query()->where('nik', '3201234567890088')->exists())->toBeTrue();
});

it('membuat email otomatis dengan domain kdkmp.co.id jika kolom email kosong', function (): void {
    $cooperative = createCooperativeForMemberImport();
    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);

    Auth::login($user);

    $rows = collect([
        collect([
            'nama_lengkap' => 'Budi Santoso',
            'jenis_kelamin' => 'L',
            'nik' => '3201234567890055',
            'no_telepon' => '081234567855',
        ]),
    ]);

    $importer = new MemberImport;
    $importer->collection($rows);

    $member = Member::query()->where('nik', '3201234567890055')->first();

    expect($importer->getSuccessCount())->toBe(1)
        ->and($member?->user?->email)->toBe('budisantoso@kdkmp.co.id');
});

it('mengimpor tanggal bergabung dari serial number excel', function (): void {
    $cooperative = createCooperativeForMemberImport();
    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);

    Auth::login($user);

    $joinSerial = ExcelDate::PHPToExcel(new DateTimeImmutable('2024-01-15'));

    $rows = collect([
        collect([
            'nama_lengkap' => 'Dewi Lestari',
            'jenis_kelamin' => 'P',
            'nik' => '3201234567890077',
            'no_telepon' => '081234567877',
            'tanggal_bergabung' => $joinSerial,
        ]),
    ]);

    $importer = new MemberImport;
    $importer->collection($rows);

    expect($importer->getSuccessCount())->toBe(1)
        ->and($importer->getFailureCount())->toBe(0);

    expect(Member::query()->where('nik', '3201234567890077')->value('join_date')?->format('Y-m-d'))
        ->toBe('2024-01-15');
});

it('melewati baris kosong di bawah data', function (): void {
    $cooperative = createCooperativeForMemberImport();
    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);

    Auth::login($user);

    $rows = collect([
        collect([
            'nama_lengkap' => 'Joko Widodo',
            'jenis_kelamin' => 'L',
            'nik' => '3201234567890066',
            'no_telepon' => '081234567866',
        ]),
        collect([]),
        collect(['nama_lengkap' => null, 'nik' => null, 'no_telepon' => null]),
    ]);

    $importer = new MemberImport;
    $importer->collection($rows);

    expect($importer->getSuccessCount())->toBe(1)
        ->and($importer->getFailureCount())->toBe(0);
});

it('memperbarui anggota yang sudah ada saat impor ulang', function (): void {
    $cooperative = createCooperativeForMemberImport();
    $user = User::factory()->create(['cooperative_id' => $cooperative->id]);

    Auth::login($user);

    Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '3201234567890003',
        'full_name' => 'Ahmad Rizki Lama',
        'gender' => 'male',
        'phone' => '083456789012',
        'membership_status' => 'pending',
    ]);

    $rows = collect([
        collect([
            'nama_lengkap' => 'Ahmad Rizki',
            'jenis_kelamin' => 'L',
            'nik' => '3201234567890003',
            'no_telepon' => '083456789012',
        ]),
    ]);

    $importer = new MemberImport;
    $importer->collection($rows);

    expect($importer->getSuccessCount())->toBe(1)
        ->and($importer->getFailureCount())->toBe(0)
        ->and(Member::query()->where('nik', '3201234567890003')->value('full_name'))->toBe('Ahmad Rizki');
});

it('menyimpan kode pekerjaan dan pendidikan dari label maupun kode yang diimpor', function (): void {
    $cooperative = createCooperativeForMemberImport();
    Auth::login(User::factory()->create(['cooperative_id' => $cooperative->id]));

    $importer = new MemberImport;
    $importer->collection(collect([
        collect([
            'nama_lengkap' => 'Sari Dewi',
            'jenis_kelamin' => 'P',
            'nik' => '3201234567890077',
            'no_telepon' => '081234567877',
            'pekerjaan' => 'pegawai negeri sipil (pns)',
            'pendidikan' => 'D3',
        ]),
    ]));

    $member = Member::query()->where('nik', '3201234567890077')->firstOrFail();

    expect($importer->getSuccessCount())->toBe(1)
        ->and($member->occupation)->toBe('pns')
        ->and($member->education)->toBe('d3');
});

it('menolak baris dengan pekerjaan atau pendidikan di luar daftar', function (): void {
    $cooperative = createCooperativeForMemberImport();
    Auth::login(User::factory()->create(['cooperative_id' => $cooperative->id]));

    $importer = new MemberImport;
    $importer->collection(collect([
        collect([
            'nama_lengkap' => 'Joko Susilo',
            'jenis_kelamin' => 'L',
            'nik' => '3201234567890066',
            'no_telepon' => '081234567866',
            'pekerjaan' => 'Astronot',
            'pendidikan' => 'Kursus',
        ]),
    ]));

    expect($importer->getFailureCount())->toBe(1)
        ->and($importer->getErrors()[0]['errors'])->toHaveCount(2)
        ->and($importer->getErrors()[0]['errors'][0])->toContain('Pekerjaan "Astronot" tidak dikenal')
        ->and(Member::query()->where('nik', '3201234567890066')->exists())->toBeFalse();
});

it('export anggota menampilkan label pekerjaan dan pendidikan', function (): void {
    $member = new Member(['occupation' => 'karyawan_swasta', 'education' => 's1']);

    $row = (new MemberExport)->map($member);

    expect($row[10])->toBe('Karyawan Swasta')
        ->and($row[11])->toBe('Sarjana (S1/D4)');
});

it('meringkas hasil impor tanpa menyimpan apa pun', function (): void {
    $cooperative = createCooperativeForMemberImport();
    Auth::login(User::factory()->create(['cooperative_id' => $cooperative->id]));
    Member::create([
        'cooperative_id' => $cooperative->id, 'nik' => '3201234567890001', 'full_name' => 'Nama Lama',
        'gender' => 'male', 'phone' => '081200000001',
    ]);
    $users = User::query()->count();
    $row = fn (string $name, string $nik): Collection => collect([
        'nama_lengkap' => $name, 'jenis_kelamin' => 'L', 'nik' => $nik, 'no_telepon' => '081200000001',
    ]);

    $importer = new MemberImport(dryRun: true);
    $importer->collection(collect([
        $row('Nama Baru', '3201234567890001'),
        $row('Orang Baru', '3201234567890002'),
        $row('Ganda', '3201234567890002'),
        $row('NIK Pendek', '123'),
    ]));

    expect(array_column($importer->getPreviewRows(), 'status'))->toBe(['update', 'new'])
        ->and($importer->getPreviewRows()[0]['note'])->toContain('Berubah: nama')
        ->and($importer->getFailureCount())->toBe(2)
        ->and(Member::query()->count())->toBe(1)
        ->and(Member::query()->value('full_name'))->toBe('Nama Lama')
        ->and(User::query()->count())->toBe($users);
});

it('menampilkan pratinjau di modal setelah file dipilih', function (): void {
    $cooperative = createCooperativeForMemberImport();
    $cooperative->update(['slug' => 'koperasi-pratinjau']);
    Gate::before(fn (): bool => true);
    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));

    $csv = "nama_lengkap,jenis_kelamin,nik,no_telepon\nOrang Pratinjau,L,3201234567890002,081200000002\n";

    Livewire::test(ListMembers::class)
        ->mountAction('import_excel')
        ->setActionData(['file' => [UploadedFile::fake()->createWithContent('anggota.csv', $csv)]])
        ->assertMountedActionModalSee(['1 baru', 'Orang Pratinjau']);

    expect(Member::query()->count())->toBe(0);
});

it('memperingatkan nomor HP yang tidak bisa dipakai login di pratinjau', function (): void {
    $cooperative = createCooperativeForMemberImport();
    Auth::login(User::factory()->create(['cooperative_id' => $cooperative->id]));
    User::factory()->create(['phone' => '6281200000009']);
    $row = fn (string $nik, string $phone): Collection => collect([
        'nama_lengkap' => 'Anggota '.$nik, 'jenis_kelamin' => 'L', 'nik' => $nik, 'no_telepon' => $phone,
    ]);

    $importer = new MemberImport(dryRun: true);
    $importer->collection(collect([
        $row('3201234567890001', '081200000001'),
        $row('3201234567890002', '081200000001'),
        $row('3201234567890003', '081200000009'),
    ]));

    expect(array_column($importer->getPreviewRows(), 'warning'))->sequence(
        fn ($warning) => $warning->toBeNull(),
        fn ($warning) => $warning->toContain('sudah dipakai'),
        fn ($warning) => $warning->toContain('sudah dipakai'),
    );
});

it('memakai kata sandi bawaan hanya bila diatur di lingkungan', function (): void {
    config(['auth.member_import_default_password' => 'sandi-uji-coba']);
    $cooperative = createCooperativeForMemberImport();
    Auth::login(User::factory()->create(['cooperative_id' => $cooperative->id]));

    (new MemberImport)->collection(collect([collect([
        'nama_lengkap' => 'Anggota Uji', 'jenis_kelamin' => 'L', 'nik' => '3201234567890031', 'no_telepon' => '081200000031',
    ])]));

    $user = Member::query()->where('nik', '3201234567890031')->firstOrFail()->user;

    expect(Hash::check('sandi-uji-coba', $user->password))->toBeTrue();
});

it('tidak membuat akun untuk nomor HP yang sudah dipakai, kecuali ada email asli', function (): void {
    $cooperative = createCooperativeForMemberImport();
    Auth::login(User::factory()->create(['cooperative_id' => $cooperative->id]));
    $row = fn (string $nik, array $extra = []): Collection => collect([
        'nama_lengkap' => 'Anggota '.$nik, 'jenis_kelamin' => 'L', 'nik' => $nik, 'no_telepon' => '081200000077', ...$extra,
    ]);

    $importer = new MemberImport;
    $importer->collection(collect([
        $row('3201234567890001'),
        $row('3201234567890002'),
        $row('3201234567890003', ['email' => 'asli@example.com']),
    ]));

    $members = Member::query()->orderBy('nik')->get();

    expect($importer->getSuccessCount())->toBe(3)
        ->and($members[0]->user_id)->not->toBeNull()
        ->and($members[1]->user_id)->toBeNull()
        ->and($members[2]->user_id)->not->toBeNull();
});
