<?php

use App\Enums\CooperativeType;
use App\Enums\FollowUpStatus;
use App\Enums\MonitoringAspect;
use App\Filament\Pimpinan\Pages\MonitoringOverview;
use App\Filament\Pimpinan\Pages\PembinaanOverview;
use App\Filament\Resources\Cooperatives\Pages\ViewCooperative;
use App\Filament\Resources\Cooperatives\RelationManagers\MonitoringsRelationManager;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\MonitoringResource;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\Pages\ViewMonitoring;
use App\Models\Cooperative;
use App\Models\CooperativeMonitoring;
use App\Models\ReportingPeriod;
use App\Models\User;
use Database\Seeders\PembinaRoleSeeder;
use Database\Seeders\PimpinanRoleSeeder;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * @return array{0: Cooperative, 1: ReportingPeriod, 2: CooperativeMonitoring}
 */
function makeMonitoringViewFixture(): array
{
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Detail Monev',
        'slug' => 'koperasi-detail-monev-'.uniqid(),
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

    $monitoring = CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'visit_date' => '2026-05-12',
        'assignment_letter_number' => 'SP/12/V/2026',
        'lhp_date' => '2026-05-15',
        'follow_up_due_at' => '2026-08-13',
        'attendees' => [
            ['name' => 'Andi Ketua', 'role' => 'Ketua'],
        ],
        'monev_team' => [
            ['name' => 'Farhan Maulana'],
            ['name' => 'Diva Maulana'],
        ],
        'attachment_paths' => [
            'cooperatives/monitorings/lhp.pdf',
            'cooperatives/monitorings/ba.jpg',
        ],
        'photo_paths' => [
            'cooperatives/monitorings/photos/kegiatan-1.jpg',
        ],
        'shu_override' => 1500000,
    ]);

    // Lebih dari satu temuan: Laravel baru menolak lazy loading saat model dimuat sebagai koleksi > 1.
    $monitoring->findings()->createMany([
        [
            'aspect' => MonitoringAspect::TataKelola->value,
            'finding' => 'Notulen RAT belum lengkap',
            'recommendation' => 'Lengkapi notulen RAT',
            'status' => FollowUpStatus::Open->value,
            'sort' => 0,
        ],
        [
            'aspect' => MonitoringAspect::KinerjaKeuangan->value,
            'finding' => 'Omset belum tercatat rutin',
            'recommendation' => 'Input transaksi harian',
            'status' => FollowUpStatus::Open->value,
            'sort' => 1,
        ],
    ]);

    return [$cooperative, $period, $monitoring];
}

it('pembina dapat membuka detail monitoring lengkap dengan lampiran dan foto', function (): void {
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    [$cooperative, , $monitoring] = makeMonitoringViewFixture();

    $pembina = User::factory()->dinas()->create();
    $pembina->assignRole('pembina');

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($pembina);

    $this->get(MonitoringResource::getUrl('view', ['cooperative' => $cooperative, 'record' => $monitoring]))
        ->assertOk()
        ->assertSee('Detail Monitoring Triwulan II 2026')
        ->assertSee('Status Kunjungan')
        ->assertSee('Sudah dimonitor')
        ->assertSee('SP/12/V/2026')
        ->assertSee('Andi Ketua')
        ->assertSee('Farhan Maulana, Diva Maulana')
        ->assertSee('Lampiran 1')
        ->assertSee('Lampiran 2')
        ->assertSee('Foto kegiatan 1', false)
        ->assertSee('Notulen RAT belum lengkap')
        ->assertSee('Lengkapi notulen RAT');

    Livewire::test(ViewMonitoring::class, [
        'parentRecord' => $cooperative,
        'record' => $monitoring->getRouteKey(),
    ])->assertActionVisible(EditAction::class);
});

it('pimpinan dapat membuka detail monitoring tanpa tombol edit', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();

    [$cooperative, , $monitoring] = makeMonitoringViewFixture();

    $pimpinan = User::factory()->pimpinan()->create();
    $pimpinan->assignRole('pimpinan');

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($pimpinan);

    $this->get(MonitoringResource::getUrl('view', ['cooperative' => $cooperative, 'record' => $monitoring], panel: 'pimpinan'))
        ->assertOk()
        ->assertSee('Notulen RAT belum lengkap');

    Livewire::test(ViewMonitoring::class, [
        'parentRecord' => $cooperative,
        'record' => $monitoring->getRouteKey(),
    ])->assertActionHidden(EditAction::class);
});

it('menu monitoring dan pembinaan pimpinan menautkan ke detail monitoring', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();

    [$cooperative, $period, $monitoring] = makeMonitoringViewFixture();

    $pimpinan = User::factory()->pimpinan()->create();
    $pimpinan->assignRole('pimpinan');

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($pimpinan);

    $detailUrl = MonitoringResource::getUrl('view', ['cooperative' => $cooperative, 'record' => $monitoring]);

    Livewire::test(MonitoringOverview::class, ['reporting_period_id' => $period->id])
        ->assertTableActionVisible('viewMonitoring', $cooperative)
        ->assertTableActionHasUrl('viewMonitoring', $detailUrl, $cooperative);

    Livewire::test(PembinaanOverview::class, ['reporting_period_id' => $period->id])
        ->assertTableActionHasUrl('viewMonitoring', $detailUrl, $monitoring->findings->first());
});

it('menu monitoring pimpinan menyembunyikan tombol detail untuk koperasi yang belum dimonitor', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();

    [, $period] = makeMonitoringViewFixture();

    $belum = Cooperative::create([
        'name' => 'Koperasi Belum Monev',
        'slug' => 'koperasi-belum-monev-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $pimpinan = User::factory()->pimpinan()->create();
    $pimpinan->assignRole('pimpinan');

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($pimpinan);

    Livewire::test(MonitoringOverview::class, ['reporting_period_id' => $period->id])
        ->assertTableActionHidden('viewMonitoring', $belum);
});

it('tabel riwayat monitoring memuat banyak periode tanpa lazy loading', function (): void {
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    [$cooperative, , $monitoring] = makeMonitoringViewFixture();

    $nextPeriod = ReportingPeriod::create([
        'year' => 2026,
        'quarter' => 3,
        'start_date' => '2026-07-01',
        'end_date' => '2026-09-30',
        'status' => 'open',
    ]);

    $second = CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $nextPeriod->id,
        'visit_date' => '2026-08-01',
    ]);

    $pembina = User::factory()->dinas()->create();
    $pembina->assignRole('pembina');

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($pembina);

    Livewire::test(MonitoringsRelationManager::class, [
        'ownerRecord' => $cooperative,
        'pageClass' => ViewCooperative::class,
    ])
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$monitoring, $second])
        ->assertSee('Triwulan II 2026')
        ->assertSee('Triwulan III 2026');
});
