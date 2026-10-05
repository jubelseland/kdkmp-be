<?php

use App\Enums\Affiliation;
use App\Enums\CooperativeType;
use App\Filament\Resources\Users\UserResource;
use App\Models\Cooperative;
use App\Models\Role;
use App\Models\User;
use App\Services\UserAdminCreateService;
use App\Support\UserDirectory;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;

function directoryPanel(string $panelId): void
{
    Filament::setCurrentPanel(Filament::getPanel($panelId));
}

function directoryCooperative(CooperativeType $type, string $name): Cooperative
{
    return Cooperative::query()->create([
        'village_id' => null,
        'name' => $name,
        'type' => $type,
        'status' => 'active',
    ]);
}

it('menolak pimpinan dari direktori pengguna di semua portal', function () {
    $user = User::factory()->pimpinan()->create();
    $this->actingAs($user);

    directoryPanel('pimpinan');

    expect(UserDirectory::canOpen($user))->toBeFalse()
        ->and(UserDirectory::canCreate($user))->toBeFalse()
        ->and(UserResource::canAccess())->toBeFalse()
        ->and($user->can('create', User::class))->toBeFalse();

    directoryPanel('ops');

    expect(UserDirectory::canOpen($user))->toBeFalse()
        ->and(UserResource::canAccess())->toBeFalse();
});

it('membatasi dinas ke pengguna pengelola koperasi pada portal dinas', function () {
    $kdkmp = directoryCooperative(CooperativeType::KDKMP, 'Koperasi Merah Directory');
    $umum = directoryCooperative(CooperativeType::Umum, 'Koperasi Umum Directory');

    $dinas = User::factory()->dinas()->create();
    $ops = User::factory()->ops()->create();
    $pimpinan = User::factory()->pimpinan()->create();
    $kdkmpUser = User::factory()->create(['cooperative_id' => $kdkmp->id]);
    $umumUser = User::factory()->create(['cooperative_id' => $umum->id]);

    $this->actingAs($dinas);
    directoryPanel('superadmin');

    expect(UserDirectory::canOpen($dinas))->toBeTrue()
        ->and(UserDirectory::canCreate($dinas))->toBeTrue()
        ->and(UserDirectory::canChangeAffiliation($dinas))->toBeFalse()
        ->and(UserResource::canCreate())->toBeTrue();

    $ids = UserDirectory::constrain(User::query(), $dinas)->pluck('id');

    expect($ids)->toContain($kdkmpUser->id)
        ->and($ids)->not->toContain($ops->id)
        ->and($ids)->not->toContain($pimpinan->id)
        ->and($ids)->not->toContain($umumUser->id)
        ->and($ids)->not->toContain($dinas->id);

    expect(UserDirectory::canManage($dinas, $kdkmpUser))->toBeTrue()
        ->and(UserDirectory::canManage($dinas, $ops))->toBeFalse();
});

it('mengabaikan affiliation ops saat dinas membuat pengguna', function () {
    $kdkmp = directoryCooperative(CooperativeType::KDKMP, 'Koperasi Dinas Create');
    $dinas = User::factory()->dinas()->create();

    directoryPanel('superadmin');

    $payload = UserDirectory::normalize($dinas, [
        'affiliation' => Affiliation::Ops,
        'cooperative_id' => $kdkmp->id,
        'name' => 'Pengurus Baru',
        'email' => 'pengurus-dinas@example.com',
    ]);

    expect($payload['affiliation'])->toBe(Affiliation::Cooperative)
        ->and($payload['cooperative_id'])->toBe($kdkmp->id);

    $result = app(UserAdminCreateService::class)->createOrRestore([
        'affiliation' => Affiliation::Pimpinan,
        'cooperative_id' => $kdkmp->id,
        'name' => 'Pengurus Baru',
        'email' => 'pengurus-dinas@example.com',
        'password' => 'Password1',
    ], $dinas);

    expect($result->user->affiliation)->toBe(Affiliation::Cooperative)
        ->and($result->user->cooperative_id)->toBe($kdkmp->id);
});

it('membolehkan ops membuat akun pimpinan tanpa koperasi', function () {
    $kdkmp = directoryCooperative(CooperativeType::KDKMP, 'Koperasi Ops Create');
    $ops = User::factory()->ops()->create();

    directoryPanel('ops');
    $this->actingAs($ops);

    $payload = UserDirectory::normalize($ops, [
        'affiliation' => Affiliation::Pimpinan,
        'cooperative_id' => $kdkmp->id,
        'name' => 'Kepala Dinas',
        'email' => 'pimpinan@example.com',
    ]);

    expect($payload['affiliation'])->toBe(Affiliation::Pimpinan)
        ->and($payload['cooperative_id'])->toBeNull()
        ->and(UserResource::canAccess())->toBeTrue();

    $result = app(UserAdminCreateService::class)->createOrRestore([
        'affiliation' => Affiliation::Pimpinan,
        'cooperative_id' => $kdkmp->id,
        'name' => 'Kepala Dinas',
        'email' => 'pimpinan@example.com',
        'password' => 'Password1',
    ], $ops);

    expect($result->user->affiliation)->toBe(Affiliation::Pimpinan)
        ->and($result->user->cooperative_id)->toBeNull()
        ->and($result->user->isPimpinan())->toBeTrue();
});

it('membatasi pengelola koperasi hanya ke staf koperasinya', function () {
    $own = directoryCooperative(CooperativeType::KDKMP, 'Koperasi Sendiri');
    $other = directoryCooperative(CooperativeType::KDKMP, 'Koperasi Lain');

    $admin = User::factory()->create(['cooperative_id' => $own->id]);
    $staff = User::factory()->create(['cooperative_id' => $own->id]);
    $outsider = User::factory()->create(['cooperative_id' => $other->id]);

    directoryPanel('admin');
    $this->actingAs($admin);

    expect(UserDirectory::canOpen($admin))->toBeFalse();

    $ids = UserDirectory::constrain(User::query(), $admin)->pluck('id');

    expect($ids)->toContain($staff->id)
        ->and($ids)->not->toContain($outsider->id)
        ->and(UserDirectory::canManage($admin, $outsider))->toBeFalse();
});

it('mencegah dinas menetapkan role super_admin', function () {
    setPermissionsTeamId(0);

    $superAdmin = Role::findOrCreate((string) config('filament-shield.super_admin.name'), 'web');
    $kasir = Role::findOrCreate('kasir', 'web');

    $dinas = User::factory()->dinas()->create();
    $ops = User::factory()->ops()->create();

    directoryPanel('superadmin');

    expect(UserDirectory::syncableRoleIds($dinas, [$superAdmin->id, $kasir->id]))
        ->toBe([$kasir->id]);

    directoryPanel('ops');

    expect(UserDirectory::syncableRoleIds($ops, [$superAdmin->id, $kasir->id]))
        ->toEqualCanonicalizing([$superAdmin->id, $kasir->id]);
});

it('menolak koperasi yang tidak sesuai portal dinas', function () {
    $umum = directoryCooperative(CooperativeType::Umum, 'Koperasi Umum Salah Portal');
    $dinas = User::factory()->dinas()->create();

    directoryPanel('superadmin');

    UserDirectory::normalize($dinas, [
        'affiliation' => Affiliation::Cooperative,
        'cooperative_id' => $umum->id,
        'name' => 'Tidak Valid',
        'email' => 'tidak-valid@example.com',
    ]);
})->throws(ValidationException::class);
