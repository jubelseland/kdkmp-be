<?php

use App\Enums\CooperativeType;
use App\Enums\MonitoringStatus;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Cooperatives\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\Cooperatives\RelationManagers\MonitoringsRelationManager;
use App\Filament\Resources\Cooperatives\RelationManagers\PerformanceAssessmentsRelationManager;
use App\Models\Cooperative;
use App\Models\CooperativeDocument;
use App\Models\CooperativeDocumentType;
use App\Models\CooperativeMonitoring;
use App\Models\Permission;
use App\Models\ReportingPeriod;
use App\Models\User;
use Database\Seeders\PembinaRoleSeeder;
use Database\Seeders\PimpinanRoleSeeder;
use Database\Seeders\UserSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('membuat role pembina dengan permission input monitoring dan dokumen', function (): void {
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    $pembina = User::factory()->dinas()->create();
    $pembina->assignRole('pembina');

    expect($pembina->hasRole('pembina'))->toBeTrue()
        ->and($pembina->can('ViewAny:Cooperative'))->toBeTrue()
        ->and($pembina->can('View:Cooperative'))->toBeTrue()
        ->and($pembina->can('Create:Cooperative'))->toBeFalse()
        ->and($pembina->can('Update:Cooperative'))->toBeFalse()
        ->and($pembina->can('Create:CooperativeMonitoring'))->toBeTrue()
        ->and($pembina->can('Update:CooperativeMonitoring'))->toBeTrue()
        ->and($pembina->can('Create:CooperativeDocument'))->toBeTrue()
        ->and($pembina->can('ViewAny:ReportingPeriod'))->toBeTrue()
        ->and($pembina->can('Create:ReportingPeriod'))->toBeFalse();
});

it('pembina dengan izin Update:Cooperative bisa membuka halaman edit', function (): void {
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Pembina Edit',
        'slug' => 'koperasi-pembina-edit-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $pembina = User::factory()->dinas()->create();
    $pembina->assignRole('pembina');
    Permission::firstOrCreate([
        'name' => 'Update:Cooperative',
        'guard_name' => 'web',
    ]);
    $pembina->givePermissionTo('Update:Cooperative');
    $pembina->unsetRelation('roles')->unsetRelation('permissions');

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($pembina);

    expect($pembina->can('update', $cooperative))->toBeTrue();

    $this->get(CooperativeResource::getUrl('edit', ['record' => $cooperative], panel: 'superadmin'))
        ->assertOk();
});

it('pembina dinas bisa melihat dan mengelola monitoring lintas KDKMP', function (): void {
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Pembina Mon',
        'slug' => 'koperasi-pembina-mon-'.uniqid(),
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

    $monitoring = CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'status' => MonitoringStatus::Belum->value,
    ]);

    $pembina = User::factory()->dinas()->create();
    $pembina->assignRole('pembina');

    expect($pembina->can('view', $cooperative))->toBeTrue()
        ->and($pembina->can('viewAny', CooperativeMonitoring::class))->toBeTrue()
        ->and($pembina->can('view', $monitoring))->toBeTrue()
        ->and($pembina->can('create', CooperativeMonitoring::class))->toBeTrue()
        ->and($pembina->can('update', $monitoring))->toBeTrue()
        ->and($pembina->can('delete', $monitoring))->toBeTrue();
});

it('pembina bisa mengunggah dokumen sedangkan pimpinan hanya melihat', function (): void {
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();
    (new PimpinanRoleSeeder)->run();

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Pembina Doc',
        'slug' => 'koperasi-pembina-doc-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $type = CooperativeDocumentType::create([
        'code' => 'adart-'.uniqid(),
        'name' => 'AD/ART',
        'is_required' => true,
        'sort_order' => 1,
    ]);

    $document = CooperativeDocument::create([
        'cooperative_id' => $cooperative->id,
        'cooperative_document_type_id' => $type->id,
        'file_path' => 'cooperatives/documents/demo.pdf',
        'uploaded_at' => now(),
    ]);

    $pembina = User::factory()->dinas()->create();
    $pembina->assignRole('pembina');

    $pimpinan = User::factory()->pimpinan()->create();
    $pimpinan->assignRole('pimpinan');

    expect($pembina->can('create', CooperativeDocument::class))->toBeTrue()
        ->and($pembina->can('update', $document))->toBeTrue()
        ->and($pimpinan->can('view', $document))->toBeTrue()
        ->and($pimpinan->can('create', CooperativeDocument::class))->toBeFalse()
        ->and($pimpinan->can('update', $document))->toBeFalse();
});

it('pembina dapat membuka profil koperasi di panel dinas', function (): void {
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Pembina View',
        'slug' => 'koperasi-pembina-view-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $pembina = User::factory()->dinas()->create();
    $pembina->assignRole('pembina');

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($pembina);

    $this->get(CooperativeResource::getUrl('view', ['record' => $cooperative], panel: 'superadmin'))
        ->assertOk();

    Livewire::test(MonitoringsRelationManager::class, [
        'ownerRecord' => $cooperative,
        'pageClass' => CooperativeResource\Pages\ViewCooperative::class,
    ])
        ->assertSuccessful()
        ->assertTableActionVisible('create');

    $documentType = CooperativeDocumentType::create(['code' => 'pembina-'.uniqid(), 'name' => 'NIB', 'is_required' => true, 'sort_order' => 1]);

    Livewire::test(DocumentsRelationManager::class, [
        'ownerRecord' => $cooperative,
        'pageClass' => CooperativeResource\Pages\ViewCooperative::class,
    ])
        ->assertSuccessful()
        ->assertTableActionVisible('upload', $documentType);

    Livewire::test(PerformanceAssessmentsRelationManager::class, [
        'ownerRecord' => $cooperative,
        'pageClass' => CooperativeResource\Pages\ViewCooperative::class,
    ])
        ->assertSuccessful()
        ->assertTableActionVisible('create');
});

it('pimpinan tidak melihat aksi unggah di tab halaman lihat', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Pimpinan View',
        'slug' => 'koperasi-pimpinan-view-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    $pimpinan = User::factory()->pimpinan()->create();
    $pimpinan->assignRole('pimpinan');

    Filament::setCurrentPanel(Filament::getPanel('pimpinan'));
    $this->actingAs($pimpinan);

    $documentType = CooperativeDocumentType::create(['code' => 'pimpinan-'.uniqid(), 'name' => 'NIB', 'is_required' => true, 'sort_order' => 1]);

    Livewire::test(DocumentsRelationManager::class, [
        'ownerRecord' => $cooperative,
        'pageClass' => CooperativeResource\Pages\ViewCooperative::class,
    ])->assertTableActionHidden('upload', $documentType);

    Livewire::test(MonitoringsRelationManager::class, [
        'ownerRecord' => $cooperative,
        'pageClass' => CooperativeResource\Pages\ViewCooperative::class,
    ])->assertTableActionHidden('create');
});

it('user seeder menyiapkan akun demo pimpinan dan pembina', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();
    (new PembinaRoleSeeder)->run();

    Cooperative::create([
        'name' => 'Koperasi Seed Demo',
        'slug' => 'koperasi-seed-demo-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    (new UserSeeder)->run();

    $pimpinan = User::query()->where('email', 'pimpinan@kdkmp.co.id')->first();
    $pembina = User::query()->where('email', 'pembina@kdkmp.co.id')->first();

    expect($pimpinan)->not->toBeNull()
        ->and($pimpinan->isPimpinan())->toBeTrue()
        ->and($pimpinan->hasRole('pimpinan'))->toBeTrue()
        ->and($pembina)->not->toBeNull()
        ->and($pembina->isDinas())->toBeTrue()
        ->and($pembina->hasRole('pembina'))->toBeTrue()
        ->and($pembina->canAccessPanel(Filament::getPanel('superadmin')))->toBeTrue()
        ->and($pimpinan->canAccessPanel(Filament::getPanel('pimpinan')))->toBeTrue();
});

it('kolom tim monev menampilkan setiap nama sekali', function (): void {
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Tim Monev',
        'slug' => 'koperasi-tim-monev-'.uniqid(),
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
        'monev_team' => [
            ['name' => 'Farhan Maulana'],
            ['name' => 'Diva Maulana'],
        ],
    ]);

    $pembina = User::factory()->dinas()->create();
    $pembina->assignRole('pembina');

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($pembina);

    Livewire::test(MonitoringsRelationManager::class, [
        'ownerRecord' => $cooperative,
        'pageClass' => CooperativeResource\Pages\ViewCooperative::class,
    ])
        ->assertTableColumnFormattedStateSet('monev_team', 'Farhan Maulana, Diva Maulana', $monitoring)
        ->assertDontSeeText('Farhan Maulana, Diva Maulana, Farhan Maulana');
});

it('kolom tim monev dipotong 40 karakter dengan tooltip nama lengkap', function (): void {
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    $cooperative = Cooperative::create([
        'name' => 'Koperasi Tim Panjang',
        'slug' => 'koperasi-tim-panjang-'.uniqid(),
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

    $fullLabel = 'Farhan Maulana, Diva Maulana, Siti Rahmawati, Budi Santoso';

    $monitoring = CooperativeMonitoring::create([
        'cooperative_id' => $cooperative->id,
        'reporting_period_id' => $period->id,
        'monev_team' => [
            ['name' => 'Farhan Maulana'],
            ['name' => 'Diva Maulana'],
            ['name' => 'Siti Rahmawati'],
            ['name' => 'Budi Santoso'],
        ],
    ]);

    $pembina = User::factory()->dinas()->create();
    $pembina->assignRole('pembina');

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($pembina);

    Livewire::test(MonitoringsRelationManager::class, [
        'ownerRecord' => $cooperative,
        'pageClass' => CooperativeResource\Pages\ViewCooperative::class,
    ])
        ->assertTableColumnFormattedStateSet('monev_team', mb_substr($fullLabel, 0, 40).'...', $monitoring)
        ->assertSeeHtml($fullLabel);
});
