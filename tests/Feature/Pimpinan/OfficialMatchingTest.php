<?php

use App\Enums\CooperativeType;
use App\Enums\OfficialLinkStatus;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Filament\Resources\Cooperatives\RelationManagers\OfficialsRelationManager;
use App\Models\Cooperative;
use App\Models\CooperativeOfficial;
use App\Models\Member;
use App\Models\User;
use App\Services\Pimpinan\OfficialMatchingService;
use Database\Seeders\PembinaRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function makeMatchingCooperative(): Cooperative
{
    return Cooperative::create([
        'name' => 'Koperasi Matching',
        'slug' => 'koperasi-matching-'.uniqid(),
        'status' => 'active',
        'type' => CooperativeType::KDKMP,
    ]);
}

function makeOfficial(Cooperative $cooperative, string $nik, string $boardRole = 'PENGURUS'): CooperativeOfficial
{
    return CooperativeOfficial::create([
        'cooperative_id' => $cooperative->id,
        'nik' => $nik,
        'name' => 'Official '.$nik,
        'position' => 'Ketua',
        'board_role' => $boardRole,
        'synced_from_simkopdes_at' => now(),
    ]);
}

it('menandai belum_anggota jika NIK official tidak ada di members', function (): void {
    $cooperative = makeMatchingCooperative();
    $official = makeOfficial($cooperative, (string) random_int(1000000000, 9999999999));

    expect(app(OfficialMatchingService::class)->statusFor($official))
        ->toBe(OfficialLinkStatus::BelumAnggota);
});

it('menandai tertaut_tanpa_akun jika anggota ada tanpa user_id', function (): void {
    $cooperative = makeMatchingCooperative();
    $nik = (string) random_int(1000000000, 9999999999);
    $official = makeOfficial($cooperative, $nik);

    Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => $nik,
        'full_name' => 'Anggota Tanpa Akun',
        'member_number' => 'MB-'.$nik,
        'membership_status' => 'active',
        'gender' => 'male',
    ]);

    expect(app(OfficialMatchingService::class)->statusFor($official))
        ->toBe(OfficialLinkStatus::TertautTanpaAkun);
});

it('menandai punya_akun jika anggota tertaut user_id', function (): void {
    $cooperative = makeMatchingCooperative();
    $nik = (string) random_int(1000000000, 9999999999);
    $official = makeOfficial($cooperative, $nik, 'PENGAWAS');

    Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => User::factory()->create(['cooperative_id' => $cooperative->id])->id,
        'nik' => $nik,
        'full_name' => 'Pengawas Berakun',
        'member_number' => 'MB-'.$nik,
        'membership_status' => 'active',
        'gender' => 'female',
    ]);

    expect(app(OfficialMatchingService::class)->statusFor($official))
        ->toBe(OfficialLinkStatus::PunyaAkun);
});

it('menyusun ringkasan tautan per koperasi tanpa N+1 statusesFor', function (): void {
    $cooperative = makeMatchingCooperative();
    $nikAkun = (string) random_int(1000000000, 9999999999);
    $nikTanpa = (string) random_int(1000000000, 9999999999);
    $nikBelum = (string) random_int(1000000000, 9999999999);

    makeOfficial($cooperative, $nikAkun);
    makeOfficial($cooperative, $nikTanpa, 'PENGAWAS');
    makeOfficial($cooperative, $nikBelum);

    Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => User::factory()->create(['cooperative_id' => $cooperative->id])->id,
        'nik' => $nikAkun,
        'full_name' => 'Dengan Akun',
        'member_number' => 'MB-'.$nikAkun,
        'membership_status' => 'active',
        'gender' => 'male',
    ]);
    Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => $nikTanpa,
        'full_name' => 'Tanpa Akun',
        'member_number' => 'MB-'.$nikTanpa,
        'membership_status' => 'active',
        'gender' => 'male',
    ]);

    $summary = app(OfficialMatchingService::class)->summaryFor($cooperative);

    expect($summary)->toMatchArray([
        'total' => 3,
        'punya_akun' => 1,
        'tertaut_tanpa_akun' => 1,
        'belum_anggota' => 1,
    ]);
});

it('menampilkan badge tautan di tab pengurus', function (): void {
    setPermissionsTeamId(0);
    (new PembinaRoleSeeder)->run();

    $cooperative = makeMatchingCooperative();
    $nik = (string) random_int(1000000000, 9999999999);
    makeOfficial($cooperative, $nik);

    Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => User::factory()->create(['cooperative_id' => $cooperative->id])->id,
        'nik' => $nik,
        'full_name' => 'Ketua Berakun',
        'member_number' => 'MB-'.$nik,
        'membership_status' => 'active',
        'gender' => 'male',
    ]);

    $pembina = User::factory()->dinas()->create();
    $pembina->assignRole('pembina');

    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $this->actingAs($pembina);

    Livewire::test(OfficialsRelationManager::class, [
        'ownerRecord' => $cooperative,
        'pageClass' => CooperativeResource\Pages\ViewCooperative::class,
    ])
        ->assertSuccessful()
        ->assertSee('Punya akun')
        ->assertSee('Punya akun: 1');
});
