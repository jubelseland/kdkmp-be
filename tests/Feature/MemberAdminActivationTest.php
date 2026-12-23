<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\Members\MemberResource;
use App\Filament\Resources\Members\Pages\CreateMember;
use App\Filament\Resources\Members\Pages\EditMember;
use App\Filament\Resources\Members\Pages\ListMembers;
use App\Filament\Resources\Members\Pages\ViewMember;
use App\Filament\Resources\Members\RelationManagers\AddressesRelationManager;
use App\Filament\Resources\Members\RelationManagers\MemberBankAccountsRelationManager;
use App\Filament\Resources\Members\RelationManagers\MemberDocumentsRelationManager;
use App\Filament\Resources\Members\Support\MemberProfile;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingType;
use App\Models\User;
use App\Services\MemberAdminCreateService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * @param  list<string>  $typeNames
 */
function activationCooperative(array $typeNames = ['Simpanan Pokok', 'Simpanan Wajib', 'Simpanan Sukarela']): Cooperative
{
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Aktivasi',
        'slug' => 'koperasi-aktivasi-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);

    foreach ($typeNames as $name) {
        SavingType::create([
            'cooperative_id' => $cooperative->id,
            'name' => $name,
            'code' => str($name)->slug()->toString(),
            'minimum_amount' => 10000,
            'is_active' => true,
        ]);
    }

    return $cooperative;
}

/**
 * @return array<string, mixed>
 */
function newMemberData(string $suffix = '001'): array
{
    return [
        'nik' => '3201234567890'.$suffix,
        'full_name' => 'Anggota Baru '.$suffix,
        'phone' => '081234567'.$suffix,
        'gender' => 'male',
        'join_date' => '2026-11-15',
        'address' => 'Jl. Contoh No. 1',
    ];
}

it('mengaktifkan anggota baru dari pengelola dengan nomor anggota, rekening simpanan, dan tagihan Simpanan Pokok', function () {
    $cooperative = activationCooperative();

    $result = app(MemberAdminCreateService::class)->createOrRestore(newMemberData(), $cooperative->id, activate: true);

    $member = $result->member;

    expect($result->activated)->toBeTrue()
        ->and($result->activationIssue)->toBeNull()
        ->and($member->membership_status)->toBe('active')
        ->and($member->member_number)->not->toBeEmpty()
        ->and(SavingAccount::query()->where('member_id', $member->id)->count())->toBe(3)
        ->and(SavingObligation::query()->where('member_id', $member->id)->count())->toBe(1);
});

it('tetap menunggu persetujuan bila jenis simpanan belum lengkap', function () {
    $cooperative = activationCooperative(['Simpanan Pokok']);

    $result = app(MemberAdminCreateService::class)->createOrRestore(newMemberData(), $cooperative->id, activate: true);

    expect($result->activated)->toBeFalse()
        ->and($result->activationIssue)->toContain('Simpanan Wajib', 'Simpanan Sukarela')
        ->and($result->member->membership_status)->toBe('pending')
        ->and($result->member->member_number)->toBeNull()
        ->and(SavingAccount::query()->where('member_id', $result->member->id)->count())->toBe(0);
});

it('tidak mengaktifkan anggota bila aktivasi tidak diminta', function () {
    $cooperative = activationCooperative();

    $result = app(MemberAdminCreateService::class)->createOrRestore(newMemberData(), $cooperative->id);

    expect($result->activated)->toBeFalse()
        ->and($result->member->membership_status)->toBe('pending');
});

it('menampilkan tambah anggota dalam satu halaman tanpa tab dokumen dan rekening bank', function () {
    $cooperative = activationCooperative();

    Gate::before(fn (): bool => true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative, isQuiet: true);

    Livewire::test(CreateMember::class)
        ->assertSeeInOrder(['Data Diri', 'Informasi Tambahan', 'Informasi Akun'])
        ->assertDontSee('Dokumen Anggota')
        ->assertDontSee('Rekening Bank Anggota')
        ->assertSee('Simpan & tambah lagi')
        ->assertFormSet(['join_date' => now()->toDateString()]);
});

it('mengubah anggota memakai susunan yang sama dengan tambah, dan Dokumen, Rekening Bank, serta Alamat menjadi tab halaman', function () {
    $cooperative = activationCooperative();
    $member = Member::create([...newMemberData('004'), 'cooperative_id' => $cooperative->id, 'membership_status' => 'active']);

    Gate::before(fn (): bool => true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative, isQuiet: true);

    Livewire::test(EditMember::class, ['record' => $member->getKey()])
        // Tab halaman: form di depan, lalu relation manager.
        ->assertSeeInOrder(['Data Anggota', 'Dokumen', 'Rekening Bank', 'Alamat Pengiriman'])
        // Satu halaman seperti tambah: Data Akun bukan tab tersendiri, melainkan bagian "Informasi Akun".
        ->assertSeeInOrder(['Data Diri', 'Informasi Tambahan', 'Informasi Akun'])
        ->assertDontSee('Data Akun')
        ->assertDontSee('Dokumen Anggota');
});

it('menyimpan dan menambah lagi mengosongkan formulir untuk anggota berikutnya', function () {
    $cooperative = activationCooperative();

    Gate::before(fn (): bool => true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative, isQuiet: true);

    Livewire::test(CreateMember::class)
        ->fillForm(newMemberData('005'))
        ->call('createAnother')
        ->assertHasNoFormErrors()
        ->assertNotified('Anggota ditambahkan')
        ->assertFormSet(['nik' => null, 'full_name' => null])
        ->fillForm(newMemberData('006'))
        ->call('createAnother')
        ->assertHasNoFormErrors();

    expect(Member::query()->whereIn('nik', [newMemberData('005')['nik'], newMemberData('006')['nik']])->where('membership_status', 'active')->count())->toBe(2);
});

it('menambah anggota lewat formulir dan langsung mengaktifkannya', function () {
    $cooperative = activationCooperative();

    Gate::before(fn (): bool => true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative, isQuiet: true);

    Livewire::test(CreateMember::class)
        ->fillForm(newMemberData('002'))
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified('Anggota ditambahkan');

    $member = Member::query()->where('nik', newMemberData('002')['nik'])->firstOrFail();

    expect($member->membership_status)->toBe('active')
        ->and($member->member_number)->not->toBeEmpty()
        ->and(SavingAccount::query()->where('member_id', $member->id)->count())->toBe(3);
});

it('menambah anggota dari modal daftar anggota dan langsung mengaktifkannya', function () {
    $cooperative = activationCooperative();

    Gate::before(fn (): bool => true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative, isQuiet: true);

    Livewire::test(ListMembers::class)
        ->callAction(TestAction::make('create'), newMemberData('003'))
        ->assertHasNoFormErrors()
        ->assertNotified('Anggota ditambahkan');

    expect(Member::query()->where('nik', newMemberData('003')['nik'])->value('membership_status'))->toBe('active');
});

it('mengarahkan ke halaman Lihat setelah anggota diubah', function () {
    $cooperative = activationCooperative();
    $member = Member::create([...newMemberData('007'), 'cooperative_id' => $cooperative->id, 'membership_status' => 'active', 'member_number' => 'AGT-0007']);

    Gate::before(fn (): bool => true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative, isQuiet: true);

    Livewire::test(EditMember::class, ['record' => $member->getKey()])
        ->assertDontSee('Status: Aktif')
        ->fillForm(['full_name' => 'Nama Sudah Diubah'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertRedirect(MemberResource::getUrl('view', ['record' => $member], panel: 'admin', tenant: $cooperative));

    expect($member->refresh()->full_name)->toBe('Nama Sudah Diubah');
});

/**
 * @return array{0: Member, 1: Cooperative}
 */
function memberForTabs(string $suffix): array
{
    $cooperative = activationCooperative();
    $member = Member::create([...newMemberData($suffix), 'cooperative_id' => $cooperative->id, 'membership_status' => 'active']);

    Gate::before(fn (): bool => true);
    test()->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative, isQuiet: true);

    return [$member, $cooperative];
}

it('menampilkan dokumen anggota di tab Dokumen dengan jenis yang terbaca dan menambahnya lewat modal', function () {
    Storage::fake('s3-proxy');
    [$member] = memberForTabs('008');
    $existing = $member->memberDocuments()->create(['document_type' => 'kk', 'file_path' => 'members/documents/kk.pdf']);

    Livewire::test(MemberDocumentsRelationManager::class, ['ownerRecord' => $member, 'pageClass' => EditMember::class])
        ->assertCanSeeTableRecords([$existing])
        ->assertSee('Kartu Keluarga')
        ->callAction(TestAction::make('create')->table(), [
            'document_type' => 'ktp',
            'file_path' => UploadedFile::fake()->createWithContent('ktp.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"),
        ])
        ->assertHasNoFormErrors();

    $created = $member->memberDocuments()->where('document_type', 'ktp')->sole();

    expect($created->file_path)->toEndWith('.pdf');
    Storage::disk('s3-proxy')->assertExists($created->file_path);
});

it('mengelola rekening bank di tab Rekening Bank lewat aturan yang sama dengan API', function () {
    [$member] = memberForTabs('010');
    $first = $member->memberBankAccounts()->create(['bank_name' => 'BRI', 'account_number' => '1234567890', 'account_holder_name' => 'Anggota 010', 'is_active' => true, 'is_primary' => true]);

    $component = Livewire::test(MemberBankAccountsRelationManager::class, ['ownerRecord' => $member, 'pageClass' => EditMember::class])
        ->assertCanSeeTableRecords([$first])
        ->assertSee('BRI');

    // Rekening kedua menjadi utama: rekening utama lama otomatis dilepas (satu utama saja).
    $component->callAction(TestAction::make('create')->table(), [
        'bank_name' => 'BCA', 'account_number' => '9876543210', 'account_holder_name' => 'Anggota 010', 'is_active' => true, 'is_primary' => true,
    ])->assertHasNoFormErrors();

    expect($member->memberBankAccounts()->where('is_primary', true)->count())->toBe(1)
        ->and($first->refresh()->is_primary)->toBeFalse();

    // Nomor yang sama ditolak.
    $component->callAction(TestAction::make('create')->table(), [
        'bank_name' => 'BCA', 'account_number' => '9876543210', 'account_holder_name' => 'Anggota 010', 'is_active' => true, 'is_primary' => false,
    ])->assertHasFormErrors();

    expect($member->memberBankAccounts()->count())->toBe(2);
});

it('mengaktifkan peringatan perubahan belum disimpan di panel pengelola koperasi', function (string $panel) {
    expect(Filament::getPanel($panel)->hasUnsavedChangesAlerts())->toBeTrue();
})->with(['admin', 'koperasi']);

it('menampilkan Alamat Pengiriman sebagai tab di halaman Lihat anggota', function () {
    $cooperative = activationCooperative();
    $member = Member::create([...newMemberData('009'), 'cooperative_id' => $cooperative->id, 'membership_status' => 'active']);

    Gate::before(fn (): bool => true);
    $this->actingAs(User::factory()->create(['cooperative_id' => $cooperative->id]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Filament::setTenant($cooperative, isQuiet: true);

    Livewire::test(ViewMember::class, ['record' => $member->getKey()])
        ->assertSeeInOrder(['Data Anggota', 'Alamat Pengiriman']);
});

it('menjadikan rekening bank sebagai utama dari kartunya', function () {
    [$member] = memberForTabs('011');
    $primary = $member->memberBankAccounts()->create(['bank_name' => 'BRI', 'account_number' => '1111111111', 'account_holder_name' => 'Anggota 011', 'is_active' => true, 'is_primary' => true]);
    $other = $member->memberBankAccounts()->create(['bank_name' => 'BCA', 'account_number' => '2222222222', 'account_holder_name' => 'Anggota 011', 'is_active' => true, 'is_primary' => false]);

    Livewire::test(MemberBankAccountsRelationManager::class, ['ownerRecord' => $member, 'pageClass' => EditMember::class])
        ->assertTableActionHidden('makePrimary', $primary)
        ->assertTableActionVisible('makePrimary', $other)
        ->callAction(TestAction::make('makePrimary')->table($other))
        ->assertNotified('Rekening utama diperbarui');

    expect($other->refresh()->is_primary)->toBeTrue()
        ->and($primary->refresh()->is_primary)->toBeFalse();
});

it('memberi ikon pada semua tab halaman anggota tanpa badge jumlah', function () {
    [$member] = memberForTabs('012');

    foreach ([MemberDocumentsRelationManager::class, MemberBankAccountsRelationManager::class, AddressesRelationManager::class] as $manager) {
        expect($manager::getIcon($member, EditMember::class))->not->toBeNull($manager)
            ->and($manager::getBadge($member, EditMember::class))->toBeNull($manager);
    }

    expect((new EditMember)->getContentTabIcon())->not->toBeNull();
});

it('memakai ikon dan warna yang sama pada semua tombol tambah di tab anggota', function () {
    [$member] = memberForTabs('013');

    $addButtons = collect([MemberDocumentsRelationManager::class, MemberBankAccountsRelationManager::class, AddressesRelationManager::class])
        ->map(function (string $manager) use ($member) {
            $action = collect(Livewire::test($manager, ['ownerRecord' => $member, 'pageClass' => EditMember::class])
                ->instance()->getTable()->getHeaderActions())->first(fn ($action): bool => $action->getName() === 'create');

            return [$manager, $action->getIcon(), $action->getColor()];
        });

    expect($addButtons->pluck(1)->unique())->toHaveCount(1)
        ->and($addButtons->pluck(1)->first())->not->toBeNull()
        ->and($addButtons->pluck(2)->unique())->toHaveCount(1);
});

it('menampilkan keadaan kosong yang jelas pada tab Dokumen, Rekening Bank, dan Alamat Pengiriman', function () {
    [$member] = memberForTabs('014');

    $empty = [
        MemberDocumentsRelationManager::class => 'Belum ada dokumen',
        MemberBankAccountsRelationManager::class => 'Belum ada rekening bank',
        AddressesRelationManager::class => 'Belum ada alamat pengiriman',
    ];

    foreach ($empty as $manager => $heading) {
        Livewire::test($manager, ['ownerRecord' => $member, 'pageClass' => EditMember::class])
            ->assertSee($heading)
            ->assertDontSee('Tidak ada data yang ditemukan');
    }
});

it('menampilkan profil anggota dengan banner, informasi pribadi, dan kartu anggota di halaman Lihat', function () {
    [$member, $cooperative] = memberForTabs('015');
    $member->update(['occupation' => 'pns', 'education' => 's1', 'member_number' => 'AGT-0015']);
    $cooperative->update(['legal_number' => 'AHU-0015.AH.01.29']);

    $pokok = SavingType::query()->where('cooperative_id', $cooperative->id)->where('name', 'Simpanan Pokok')->firstOrFail();
    $member->createSavingAccount($pokok)->update(['balance' => 150000]);

    Livewire::test(ViewMember::class, ['record' => $member->getKey()])
        // Banner identitas lalu kartu informasi, lalu kartu anggota di kolom kanan.
        ->assertSeeInOrder(['Anggota Baru 015', 'Anggota Aktif', 'Lama Keanggotaan', 'Informasi Pribadi', 'Alamat &amp; Kontak Darurat', 'Kartu Anggota'], escape: false)
        ->assertSee(['3201**********15', 'Pegawai Negeri Sipil (PNS)', 'Sarjana (S1/D4)'])
        ->assertSee(['AHU-0015.AH.01.29', 'AGT-0015', 'Total Simpanan', 'Rp 150.000', 'Sisa Pinjaman', 'Tidak ada angsuran yang menunggu'])
        ->assertSee('https://wa.me/6281234567015', escape: false)
        // Kartu anggota: tampak depan dengan tombol Kode QR, tampak belakang berisi QR (SVG).
        ->assertSee(['Kode QR', 'Pindai untuk memeriksa keanggotaan'])
        ->assertSee('xmlns="http://www.w3.org/2000/svg"', escape: false)
        ->assertDontSee('Status Keanggotaan')
        ->assertActionVisible('edit')
        ->assertActionVisible('delete');
});

it('membuat kode QR kartu anggota yang berisi nomor anggota', function () {
    $svg = MemberProfile::qrSvg('102004760001');

    expect($svg)->toStartWith('<svg')
        ->and($svg)->not->toContain('<?xml');
});

it('memilih kode pekerjaan dan pendidikan yang tepat saat data lama tersimpan sebagai label', function () {
    [$member] = memberForTabs('016');
    $member->update(['occupation' => 'Karyawan Swasta', 'education' => 'S1']);

    Livewire::test(EditMember::class, ['record' => $member->getKey()])
        ->assertSchemaStateSet(['occupation' => 'karyawan_swasta', 'education' => 's1'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($member->refresh()->only(['occupation', 'education']))
        ->toBe(['occupation' => 'karyawan_swasta', 'education' => 's1']);
});
