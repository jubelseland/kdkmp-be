<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\CooperativeDocumentTypes\CooperativeDocumentTypeResource;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Cooperatives\RelationManagers\DocumentsRelationManager;
use App\Models\Cooperative;
use App\Models\CooperativeDocument;
use App\Models\CooperativeDocumentType;
use App\Models\User;
use App\Services\Pimpinan\KdkmpOverviewService;
use App\Support\MediaUrl;
use Database\Seeders\CooperativeDocumentPermissionSeeder;
use Database\Seeders\PembinaRoleSeeder;
use Database\Seeders\PimpinanRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function makeDocumentCooperative(string $slug): Cooperative
{
    return Cooperative::create([
        'name' => 'Koperasi '.$slug,
        'slug' => $slug,
        'village_id' => null,
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);
}

it('menolak duplikat cooperative_id + cooperative_document_type_id', function (): void {
    $cooperative = makeDocumentCooperative('doc-unique-'.uniqid('', true));
    $type = CooperativeDocumentType::create(['code' => 'nib-'.uniqid('', true), 'name' => 'NIB', 'is_required' => true, 'sort_order' => 1]);

    CooperativeDocument::create([
        'cooperative_id' => $cooperative->id,
        'cooperative_document_type_id' => $type->id,
        'file_path' => 'cooperatives/documents/a.pdf',
        'uploaded_at' => now(),
    ]);

    expect(fn () => CooperativeDocument::create([
        'cooperative_id' => $cooperative->id,
        'cooperative_document_type_id' => $type->id,
        'file_path' => 'cooperatives/documents/b.pdf',
        'uploaded_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('menghitung kelengkapan dokumen sesuai jumlah jenis wajib dan koperasi', function (): void {
    $suffix = uniqid('', true);

    $typeA = CooperativeDocumentType::create(['code' => 'a-'.$suffix, 'name' => 'A', 'is_required' => true, 'sort_order' => 1]);
    $typeB = CooperativeDocumentType::create(['code' => 'b-'.$suffix, 'name' => 'B', 'is_required' => true, 'sort_order' => 2]);
    CooperativeDocumentType::create(['code' => 'c-'.$suffix, 'name' => 'C (opsional)', 'is_required' => false, 'sort_order' => 3]);

    $coopA = makeDocumentCooperative('doc-complete-a-'.$suffix);
    $coopB = makeDocumentCooperative('doc-complete-b-'.$suffix);

    // coopA lengkap (2 dari 2 wajib), coopB baru 1 dari 2.
    CooperativeDocument::create(['cooperative_id' => $coopA->id, 'cooperative_document_type_id' => $typeA->id, 'file_path' => 'x.pdf', 'uploaded_at' => now()]);
    CooperativeDocument::create(['cooperative_id' => $coopA->id, 'cooperative_document_type_id' => $typeB->id, 'file_path' => 'y.pdf', 'uploaded_at' => now()]);
    CooperativeDocument::create(['cooperative_id' => $coopB->id, 'cooperative_document_type_id' => $typeA->id, 'file_path' => 'z.pdf', 'uploaded_at' => now()]);

    $summary = app(KdkmpOverviewService::class)->summary();

    // 3 dokumen wajib terunggah dari total (2 jenis wajib x >=2 koperasi) slot.
    expect($summary['documents_uploaded'])->toBeGreaterThanOrEqual(3)
        ->and($summary['documents_required'])->toBeGreaterThanOrEqual(4)
        ->and($summary['documents_completeness'])->toBeGreaterThan(0)
        ->and($summary['documents_completeness'])->toBeLessThanOrEqual(100);
});

it('pimpinan dengan role pimpinan bisa melihat tapi tidak mengunggah dokumen koperasi', function (): void {
    setPermissionsTeamId(0);
    (new PimpinanRoleSeeder)->run();

    $cooperative = makeDocumentCooperative('doc-pimpinan-'.uniqid('', true));

    $pimpinan = User::factory()->pimpinan()->create();
    $pimpinan->assignRole('pimpinan');

    $document = CooperativeDocument::create([
        'cooperative_id' => $cooperative->id,
        'cooperative_document_type_id' => CooperativeDocumentType::create([
            'code' => 'view-only-'.uniqid('', true),
            'name' => 'Dokumen',
            'is_required' => true,
            'sort_order' => 1,
        ])->id,
        'file_path' => 'a.pdf',
        'uploaded_at' => now(),
    ]);

    expect($pimpinan->can('view', $document))->toBeTrue()
        ->and($pimpinan->can('create', CooperativeDocument::class))->toBeFalse()
        ->and($pimpinan->can('update', $document))->toBeFalse()
        ->and($pimpinan->can('delete', $document))->toBeFalse();

    $this->actingAs($pimpinan)
        ->get(CooperativeResource::getUrl('view', ['record' => $cooperative], panel: 'pimpinan'))
        ->assertOk();
});

it('admin koperasi hanya bisa mengelola dokumen koperasinya sendiri', function (): void {
    setPermissionsTeamId(0);
    (new CooperativeDocumentPermissionSeeder)->run();

    $own = makeDocumentCooperative('doc-own-'.uniqid('', true));
    $other = makeDocumentCooperative('doc-other-'.uniqid('', true));

    $role = Role::firstOrCreate(['name' => 'test-coop-doc-manager', 'guard_name' => 'web']);
    $role->givePermissionTo(['ViewAny:CooperativeDocument', 'View:CooperativeDocument', 'Create:CooperativeDocument', 'Update:CooperativeDocument', 'Delete:CooperativeDocument']);

    $admin = User::factory()->create(['cooperative_id' => $own->id]);
    $admin->assignRole($role);

    $type = CooperativeDocumentType::create(['code' => 'own-vs-other-'.uniqid('', true), 'name' => 'Dok', 'is_required' => true, 'sort_order' => 1]);

    $ownDocument = CooperativeDocument::create(['cooperative_id' => $own->id, 'cooperative_document_type_id' => $type->id, 'file_path' => 'own.pdf', 'uploaded_at' => now()]);
    $otherDocument = CooperativeDocument::create(['cooperative_id' => $other->id, 'cooperative_document_type_id' => $type->id, 'file_path' => 'other.pdf', 'uploaded_at' => now()]);

    expect($admin->can('view', $ownDocument))->toBeTrue()
        ->and($admin->can('update', $ownDocument))->toBeTrue()
        ->and($admin->can('view', $otherDocument))->toBeFalse()
        ->and($admin->can('update', $otherDocument))->toBeFalse();
});

it('menolak akses master jenis dokumen untuk user tanpa permission', function (): void {
    $dinas = User::factory()->dinas()->create();

    $this->actingAs($dinas)
        ->get(CooperativeDocumentTypeResource::getUrl('index', panel: 'superadmin'))
        ->assertForbidden();
});

it('menampilkan aksi lihat dokumen di tabel dengan url file', function (): void {
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    $cooperative = makeDocumentCooperative('doc-lihat-'.uniqid('', true));
    $type = CooperativeDocumentType::create([
        'code' => 'lihat-'.uniqid('', true),
        'name' => 'NIB',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $document = CooperativeDocument::create([
        'cooperative_id' => $cooperative->id,
        'cooperative_document_type_id' => $type->id,
        'file_path' => 'cooperatives/documents/contoh.pdf',
        'uploaded_at' => now(),
    ]);

    $pembina = User::factory()->dinas()->create();
    $pembina->assignRole('pembina');

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($pembina);

    $expectedUrl = MediaUrl::fromKey($document->file_path);

    expect($document->file_url)->toBe($expectedUrl);

    Livewire::test(DocumentsRelationManager::class, [
        'ownerRecord' => $cooperative,
        'pageClass' => CooperativeResource\Pages\ViewCooperative::class,
    ])
        ->assertSuccessful()
        ->assertSee('Lihat')
        ->assertTableActionVisible('lihat', $type);
});

it('menampilkan semua jenis dokumen dan mengunggah yang belum ada langsung dari barisnya', function (): void {
    Storage::fake('s3-proxy');
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    $cooperative = makeDocumentCooperative('doc-daftar-'.uniqid('', true));
    $cooperative->update(['art_file' => 'cooperatives/art/lama.pdf']);
    $existing = CooperativeDocumentType::create(['code' => 'ada-'.uniqid(), 'name' => 'Sudah Ada', 'is_required' => true, 'sort_order' => 1]);
    $missing = CooperativeDocumentType::create(['code' => 'belum-'.uniqid(), 'name' => 'Belum Ada', 'is_required' => true, 'sort_order' => 2]);
    $legacy = CooperativeDocumentType::query()->firstOrCreate(['code' => 'art'], ['name' => 'ART', 'is_required' => false, 'sort_order' => 3]);
    CooperativeDocument::create(['cooperative_id' => $cooperative->id, 'cooperative_document_type_id' => $existing->id, 'file_path' => 'cooperatives/documents/a.pdf', 'uploaded_at' => now()]);

    $pembina = User::factory()->dinas()->create();
    $pembina->assignRole('pembina');

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($pembina);

    Livewire::test(DocumentsRelationManager::class, [
        'ownerRecord' => $cooperative,
        'pageClass' => CooperativeResource\Pages\ViewCooperative::class,
    ])
        ->assertCanSeeTableRecords([$existing, $missing, $legacy])
        ->assertTableActionDoesNotExist('create')
        ->assertTableActionHidden('upload', $existing)
        ->assertTableActionVisible('ganti', $existing)
        ->assertTableActionHidden('ganti', $missing)
        ->assertTableActionHidden('lihat', $missing)
        ->assertTableColumnStateSet('status', 'Berkas lama', $legacy)
        ->assertTableActionVisible('lihat', $legacy)
        ->assertTableActionVisible('upload', $legacy)
        ->callTableAction('upload', $missing, data: [
            'file_path' => UploadedFile::fake()->createWithContent('baru.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"),
        ])
        ->assertHasNoTableActionErrors()
        ->assertNotified('Dokumen terunggah')
        ->assertTableColumnStateSet('status', 'Sudah diunggah', $missing);

    $uploaded = $cooperative->documents()->where('cooperative_document_type_id', $missing->id)->sole();

    expect($uploaded->uploaded_by)->toBe($pembina->id);
    Storage::disk('s3-proxy')->assertExists($uploaded->file_path);
});
