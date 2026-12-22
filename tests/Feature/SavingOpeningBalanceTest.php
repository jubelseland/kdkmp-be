<?php

use App\Enums\CooperativeType;
use App\Exports\SavingOpeningBalanceTemplateExport;
use App\Filament\Resources\SavingAccounts\Pages\ListSavingAccounts;
use App\Imports\SavingOpeningBalanceImport;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\User;
use App\Services\SavingOpeningBalanceService;
use Carbon\Carbon;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Gate::before(fn (): bool => true);

    $this->cooperative = Cooperative::create([
        'village_id' => null, 'slug' => 'koperasi-migrasi-'.uniqid(), 'name' => 'Koperasi Migrasi',
        'type' => CooperativeType::KDKMP->value, 'status' => 'active',
    ]);

    foreach (['Pokok' => 'SP', 'Wajib' => 'SW', 'Sukarela' => 'SS'] as $name => $code) {
        SavingType::create([
            'cooperative_id' => $this->cooperative->id, 'name' => "Simpanan {$name}", 'code' => $code,
            'minimum_amount' => $name === 'Pokok' ? 100000 : 0, 'is_active' => true,
        ]);
    }

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id, 'member_number' => 'AGT-001', 'nik' => '3201000000000001',
        'full_name' => 'Anggota Lama', 'gender' => 'male', 'join_date' => '2020-01-01',
    ]);

    app(SavingOpeningBalanceService::class)->setCutoffDate($this->cooperative, Carbon::parse('2025-12-31'));
});

function importOpeningRows(Cooperative $cooperative, array ...$rows): SavingOpeningBalanceImport
{
    $import = new SavingOpeningBalanceImport($cooperative);
    $import->collection(collect($rows)->map(fn (array $row): Collection => collect($row)));

    return $import;
}

function openingAccount(Member $member, string $code): ?SavingAccount
{
    return SavingAccount::query()->where('member_id', $member->id)
        ->whereRelation('savingType', 'code', $code)->first();
}

it('mengisi saldo rekening tanpa transaksi, jurnal, atau notifikasi', function (): void {
    Notification::fake();

    $import = importOpeningRows($this->cooperative, [
        'no_anggota' => 'AGT-001', 'simpanan_pokok' => 100000, 'simpanan_wajib' => 600000, 'simpanan_sukarela' => 250000,
    ]);

    expect($import->errors)->toBe([])
        ->and($import->accountCount)->toBe(3)
        ->and((float) openingAccount($this->member, 'SW')->balance)->toBe(600000.0)
        ->and((float) openingAccount($this->member, 'SW')->opening_balance)->toBe(600000.0)
        ->and(SavingTransaction::count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0)
        ->and(app(SavingOpeningBalanceService::class)->summary($this->cooperative)->sum('total'))->toBe(950000.0);

    Notification::assertNothingSent();
});

it('melunasi tagihan simpanan pokok yang dibawa dari pembukuan lama', function (): void {
    importOpeningRows($this->cooperative, ['nik' => '3201000000000001', 'simpanan_pokok' => 100000]);

    $obligation = SavingObligation::query()->where('member_id', $this->member->id)->sole();

    expect($obligation->status)->toBe('paid')
        ->and((float) $obligation->remaining_amount)->toBe(0.0);

    $obligation->updatePaidAmount();

    expect((float) $obligation->refresh()->paid_amount)->toBe(100000.0);
});

it('menolak impor ulang agar saldo tidak dobel', function (): void {
    $row = ['no_anggota' => 'AGT-001', 'simpanan_sukarela' => 250000];

    importOpeningRows($this->cooperative, $row);
    $second = importOpeningRows($this->cooperative, $row);

    expect($second->errors)->toHaveCount(1)
        ->and((float) openingAccount($this->member, 'SS')->balance)->toBe(250000.0);
});

it('menolak seluruh baris bila salah satu kolomnya tidak sah', function (): void {
    $import = importOpeningRows(
        $this->cooperative,
        ['no_anggota' => 'AGT-001', 'simpanan_wajib' => 600000, 'simpanan_sukarela' => '250.000,-'],
        ['no_anggota' => 'TIDAK-ADA', 'simpanan_wajib' => 1000],
    );

    expect($import->errors)->toHaveCount(2)
        ->and(SavingAccount::query()->sum('balance'))->toEqual(0);
});

it('mengunci tanggal cut-off setelah ada saldo yang diimpor', function (): void {
    importOpeningRows($this->cooperative, ['no_anggota' => 'AGT-001', 'simpanan_wajib' => 1000]);

    app(SavingOpeningBalanceService::class)->setCutoffDate($this->cooperative, Carbon::parse('2025-11-30'));
})->throws(Exception::class, 'sudah ada saldo yang diimpor');

it('menyediakan menu saldo awal di halaman rekening simpanan', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));

    Livewire::test(ListSavingAccounts::class)
        ->assertActionExists('importOpeningBalance')
        ->mountAction('openingSummary')
        ->assertMountedActionModalSee('Belum ada saldo awal yang diimpor.')
        ->unmountAction()
        ->mountAction('importOpeningBalance')
        ->callAction(TestAction::make('downloadTemplate')->schemaComponent('file'))
        ->assertFileDownloaded('Templat_Saldo_Awal_Simpanan.xlsx');
});

it('menulis templat berisi nomor anggota dan nama tanpa NIK', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'templat');
    file_put_contents($path, Excel::raw(new SavingOpeningBalanceTemplateExport($this->cooperative), ExcelWriter::XLSX));

    $sheet = IOFactory::load($path)->getActiveSheet();
    unlink($path);

    expect($sheet->rangeToArray('A1:C2'))->toBe([
        ['no_anggota', 'nama', 'simpanan_pokok'],
        ['AGT-001', 'Anggota Lama', ''],
    ]);
});

it('menyertakan lembar isian dan petunjuk pada templat', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'templat');
    file_put_contents($path, Excel::raw(new SavingOpeningBalanceTemplateExport($this->cooperative), ExcelWriter::XLSX));

    $book = IOFactory::load($path);
    unlink($path);

    expect($book->getSheetNames())->toBe(['Saldo Awal', 'Petunjuk'])
        ->and($book->getSheet(0)->getCell('C2')->getDataValidation()->getFormula1())->toBe('0');
});

it('memeriksa berkas di pratinjau tanpa menyimpan apa pun', function (): void {
    $row = ['no_anggota' => 'AGT-001', 'simpanan_wajib' => 600000, 'simpanan_sukarela' => 250000];

    $result = app(SavingOpeningBalanceService::class)->preview(
        $this->cooperative,
        [$row, $row, ['no_anggota' => 'TIDAK-ADA', 'simpanan_wajib' => 1000]],
        Carbon::parse('2025-12-31'),
    );

    expect($result['rows'])->toHaveCount(1)
        ->and($result['totals'])->toBe(['pokok' => 0.0, 'wajib' => 600000.0, 'sukarela' => 250000.0])
        ->and($result['errors'])->toHaveCount(2)
        ->and(SavingAccount::query()->whereNotNull('opening_imported_at')->count())->toBe(0);
});

it('menampilkan pratinjau lalu mengimpor berkas yang diunggah', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));

    $book = new Spreadsheet;
    $book->getActiveSheet()->fromArray([
        ['no_anggota', 'nik', 'nama', 'simpanan_pokok', 'simpanan_wajib', 'simpanan_sukarela'],
        ['AGT-001', null, null, 100000, 600000, null],
    ]);
    $path = tempnam(sys_get_temp_dir(), 'saldo');
    (new Xlsx($book))->save($path);
    $file = UploadedFile::fake()->createWithContent('saldo.xlsx', file_get_contents($path));
    unlink($path);

    Livewire::test(ListSavingAccounts::class)
        ->mountAction('importOpeningBalance')
        ->setActionData(['file' => $file])
        ->assertMountedActionModalSee('Rp 700.000')
        ->callMountedAction()
        ->assertNotified('Impor saldo awal berhasil');

    expect((float) openingAccount($this->member, 'SW')->balance)->toBe(600000.0);
});

it('tidak menagih simpanan pokok dua kali, sebelum atau sesudah anggota diaktifkan', function (bool $activatedFirst): void {
    if ($activatedFirst) {
        $this->member->createSimpananPokokObligation();
    }

    importOpeningRows($this->cooperative, ['no_anggota' => 'AGT-001', 'simpanan_pokok' => 100000]);

    $this->member->createSimpananPokokObligation();
    $this->member->createAllSavingAccounts();

    $obligation = SavingObligation::query()->where('member_id', $this->member->id)->sole();

    expect($obligation->status)->toBe('paid')
        ->and((float) openingAccount($this->member, 'SP')->balance)->toBe(100000.0);
})->with(['diaktifkan lalu diimpor' => true, 'diimpor lalu diaktifkan' => false]);

it('memperingatkan tagihan yang tetap belum lunas setelah impor', function (): void {
    $this->member->createSimpananPokokObligation();
    $wajib = SavingType::query()->where('code', 'SW')->sole();
    foreach ([12, 1] as $month) {
        SavingObligation::query()->create([
            'cooperative_id' => $this->cooperative->id, 'member_id' => $this->member->id, 'saving_type_id' => $wajib->id,
            'period_year' => $month === 12 ? 2025 : 2026, 'period_month' => $month, 'status' => 'pending',
        ]);
    }

    $preview = fn (array $row): array => app(SavingOpeningBalanceService::class)
        ->preview($this->cooperative, [['no_anggota' => 'AGT-001'] + $row], Carbon::parse('2025-12-31'))['warnings'];

    $short = $preview(['simpanan_pokok' => 50000]);
    $full = $preview(['simpanan_pokok' => 100000]);

    expect($short)->toHaveCount(2)
        ->and($short[0])->toContain('1 anggota masih akan ditagih', 'Anggota Lama')
        ->and($full)->toHaveCount(1)
        ->and($full[0])->toStartWith('1 tagihan simpanan bulanan');
});

it('menyertakan semua baris di pratinjau untuk dipaginasi di browser', function (): void {
    $rows = collect(range(1, 150))->map(fn (int $i): array => ['number' => "AGT-{$i}", 'name' => "Anggota {$i}", 'amounts' => ['wajib' => 1000.0]])->all();

    $html = view('filament.resources.saving-accounts.components.opening-balance-preview', [
        'failure' => null,
        'result' => ['rows' => $rows, 'totals' => ['pokok' => 0.0, 'wajib' => 150000.0, 'sukarela' => 0.0], 'errors' => [], 'warnings' => []],
    ])->render();

    expect(substr_count($html, 'data-search='))->toBe(150)
        ->and($html)->toContain('data-search="anggota 150 agt-150"', 'Cari nama atau nomor anggota', 'perPage: 25');
});
