<?php

use App\Enums\CooperativeType;
use App\Exports\ShuMigrationContributionTemplateExport;
use App\Filament\Resources\ShuPeriods\Pages\ListShuPeriods;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\ShuAllocationItem;
use App\Models\ShuAllocationSetting;
use App\Models\ShuAllocationType;
use App\Models\ShuMigrationContribution;
use App\Models\ShuPeriod;
use App\Models\User;
use App\Services\ShuDistributionService;
use App\Services\ShuMigrationContributionService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->cooperative = Cooperative::create([
        'village_id' => null, 'slug' => 'koperasi-jasa-'.uniqid(), 'name' => 'Koperasi Jasa',
        'type' => CooperativeType::Umum, 'status' => 'active',
    ]);

    $this->period = ShuPeriod::create([
        'cooperative_id' => $this->cooperative->id, 'period_year' => 2026,
        'period_start_date' => '2026-01-01', 'period_end_date' => '2026-12-31',
        'shu_amount' => 1_000_000, 'status' => 'calculated',
    ]);

    $this->member = fn (string $number): Member => Member::create([
        'cooperative_id' => $this->cooperative->id, 'member_number' => $number, 'full_name' => 'Anggota '.$number,
        'nik' => '320100000000'.str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT),
        'membership_status' => 'active',
    ]);
});

function contributionRows(array ...$rows): array
{
    return array_map(fn (array $row): array => ['no_anggota' => $row[0], 'total_belanja' => $row[1], 'jasa_pinjaman' => $row[2]], $rows);
}

it('menambah dasar jasa usaha saat SHU dibagikan', function (): void {
    $first = ($this->member)('A-1');
    $second = ($this->member)('A-2');

    app(ShuMigrationContributionService::class)->import($this->period, contributionRows(['A-1', 3_000_000, null], ['A-2', 1_000_000, null]));

    $setting = ShuAllocationSetting::create(['cooperative_id' => $this->cooperative->id, 'is_active' => true]);
    foreach (['jasa_modal', 'jasa_usaha'] as $order => $code) {
        ShuAllocationItem::create([
            'shu_allocation_setting_id' => $setting->id,
            'shu_allocation_type_id' => ShuAllocationType::create(['cooperative_id' => null, 'name' => $code, 'code' => $code, 'allocation_type' => 'wajib', 'order' => $order + 1])->id,
            'is_active' => true, 'percentage' => 50, 'order' => $order + 1,
        ]);
    }

    $members = app(ShuDistributionService::class)->preview($this->period)['members'];

    expect($members[$first->id]['jasa_usaha'])->toBe(375_000.0)
        ->and($members[$second->id]['jasa_usaha'])->toBe(125_000.0);
});

it('menggantikan angka lama saat diimpor ulang, menghapus dengan nol, dan mengabaikan baris kosong', function (): void {
    ($this->member)('A-1');
    ($this->member)('A-2');
    ($this->member)('A-3');
    $service = app(ShuMigrationContributionService::class);
    $service->import($this->period, contributionRows(['A-1', 100, 10], ['A-2', 200, 0], ['A-3', 300, 0]));

    $service->import($this->period, contributionRows(['A-1', 500, null], ['A-2', 0, 0], ['A-3', null, null]));

    expect(ShuMigrationContribution::query()->orderBy('trade_amount')->pluck('trade_amount')->map(fn ($v) => (float) $v)->all())
        ->toBe([300.0, 500.0]);
});

it('menolak baris salah tanpa menghentikan baris lain, dan tidak menyimpan saat pratinjau', function (): void {
    ($this->member)('A-1');
    $service = app(ShuMigrationContributionService::class);
    $rows = contributionRows(['A-1', 100, 0], ['A-9', 100, 0], ['A-1', 50, 0], ['A-1', '1.000.000', 0]);

    $preview = $service->import($this->period, $rows, dryRun: true);

    expect($preview['members'])->toBe(1)
        ->and($preview['trade'])->toBe(100.0)
        ->and($preview['errors'])->toHaveCount(3)
        ->and(ShuMigrationContribution::query()->count())->toBe(0);
});

it('menyertakan lembar petunjuk dan pembatas angka di templat', function (): void {
    ($this->member)('A-1');
    Storage::fake('local');
    Excel::store(new ShuMigrationContributionTemplateExport($this->period), 'jasa.xlsx', 'local');

    $book = IOFactory::load(Storage::disk('local')->path('jasa.xlsx'));

    expect($book->getSheetNames())->toBe(['Jasa Usaha', 'Petunjuk'])
        ->and($book->getSheet(0)->getCell('D2')->getDataValidation()->getType())->toBe(DataValidation::TYPE_DECIMAL)
        ->and($book->getSheet(1)->getCell('A1')->getValue())->toContain('01/01/2026');
});

it('menandai baris baru, diganti, dihapus, dan tidak berubah di pratinjau', function (): void {
    foreach (['A-1', 'A-2', 'A-3', 'A-4', 'A-5'] as $number) {
        ($this->member)($number);
    }
    $service = app(ShuMigrationContributionService::class);
    $service->import($this->period, contributionRows(['A-1', 100, 0], ['A-2', 200, 0], ['A-3', 300, 0]));

    $rows = $service->import($this->period, contributionRows(['A-1', 100, 0], ['A-2', 250, 0], ['A-3', 0, 0], ['A-4', 400, 0], ['A-5', 0, 0]), dryRun: true)['rows'];

    expect(array_column($rows, 'status', 'number'))->toBe(['A-1' => 'same', 'A-2' => 'replace', 'A-3' => 'delete', 'A-4' => 'new'])
        ->and($rows[1]['old_trade'])->toBe(200.0)
        ->and(ShuMigrationContribution::query()->count())->toBe(3);
});

it('mengunci impor setelah SHU dibagikan', function (): void {
    $this->period->update(['status' => 'distributed']);

    expect(fn () => app(ShuMigrationContributionService::class)->import($this->period, []))
        ->toThrow(Exception::class, 'sudah dibagikan');
});

it('menampilkan hanya langkah berikutnya sesuai status periode', function (): void {
    Gate::before(fn () => true);
    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));

    Livewire::test(ListShuPeriods::class)
        ->assertActionHidden(TestAction::make('calculate-shu')->table($this->period))
        ->assertActionVisible(TestAction::make('recalculate-shu')->table($this->period))
        ->assertActionVisible(TestAction::make('distribute-shu')->table($this->period))
        ->assertActionVisible(TestAction::make('import-jasa-usaha')->table($this->period));

    $this->period->update(['status' => 'draft']);

    Livewire::test(ListShuPeriods::class)
        ->assertActionVisible(TestAction::make('calculate-shu')->table($this->period))
        ->assertActionHidden(TestAction::make('distribute-shu')->table($this->period));
});

it('mengimpor file templat lewat tombol di daftar periode SHU', function (): void {
    ($this->member)('A-1');
    Gate::before(fn () => true);
    Filament::setCurrentPanel(Filament::getPanel('koperasi'));
    Filament::setTenant($this->cooperative, isQuiet: true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $this->cooperative->id]));

    Storage::fake('local');
    ShuMigrationContribution::create([
        'cooperative_id' => $this->cooperative->id, 'member_id' => Member::query()->value('id'),
        'period_year' => 2026, 'trade_amount' => 750_000,
    ]);
    Excel::store(new ShuMigrationContributionTemplateExport($this->period), 'jasa.xlsx', 'local');
    ShuMigrationContribution::query()->delete();
    $file = UploadedFile::fake()->createWithContent('jasa.xlsx', Storage::disk('local')->get('jasa.xlsx'));

    Livewire::test(ListShuPeriods::class)
        ->mountAction(TestAction::make('import-jasa-usaha')->table($this->period))
        ->setActionData(['file' => $file])
        ->assertMountedActionModalSee('1 anggota')
        ->assertMountedActionModalSee('Anggota A-1')
        ->callMountedAction()
        ->assertNotified('Impor jasa usaha berhasil');

    expect((float) ShuMigrationContribution::query()->value('trade_amount'))->toBe(750_000.0);
});
