<?php

use App\Enums\CooperativeType;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Mail\UserApprovedMail;
use App\Mail\UserRejectedMail;
use App\Models\Cooperative;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\UserStatusService;
use App\Support\PermissionTeam;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

function statusCoop(string $name = 'Koperasi Status A'): Cooperative
{
    return Cooperative::query()->create([
        'village_id' => null,
        'name' => $name,
        'type' => CooperativeType::KDKMP,
        'status' => 'active',
        'slug' => str($name)->slug().'-'.uniqid(),
    ]);
}

/** Role katalog bernama persis seperti di produksi; hanya Ketua, Wakil Ketua Bidang Anggota, dan Sekretaris memegang izin status. */
function statusRole(string $name): Role
{
    PermissionTeam::activate(PermissionTeam::GLOBAL_ID);

    $role = Role::findOrCreate($name, 'web');
    // Semua pengurus boleh membuka daftar pengguna; yang diuji adalah izin mengubah statusnya.
    $role->givePermissionTo(Permission::findOrCreate('ViewAny:User', 'web'));

    if (in_array($name, ['Ketua', 'Wakil Ketua Bidang Anggota', 'Sekretaris'], true)) {
        $role->givePermissionTo(
            Permission::findOrCreate(UserStatusService::PERMISSION_APPROVE, 'web'),
            Permission::findOrCreate(UserStatusService::PERMISSION_REJECT, 'web'),
        );
    }

    return $role;
}

function statusUser(Cooperative $cooperative, ?string $role = null, string $status = User::STATUS_APPROVED): User
{
    $user = User::factory()->create(['cooperative_id' => $cooperative->id, 'status' => $status]);

    if ($role !== null) {
        PermissionTeam::syncUserRoles($user, [statusRole($role)->id]);
    }

    return $user;
}

/** Masuk sebagai pengguna ke portal pengelola koperasi (tenant ikut) atau portal lain. */
function statusActAs(User $user, string $panel = 'admin', ?Cooperative $tenant = null): void
{
    test()->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel($panel));

    if ($tenant) {
        Filament::setTenant($tenant);
    }

    PermissionTeam::syncFromFilament();
}

beforeEach(function () {
    Mail::fake();
    $this->coop = statusCoop();
    $this->service = app(UserStatusService::class);
});

it('Ops dapat menyetujui dan menolak pengguna mana pun', function () {
    $ops = User::factory()->ops()->create();
    $pending = statusUser($this->coop, null, User::STATUS_PENDING);
    $pimpinan = User::factory()->pimpinan()->create(['status' => User::STATUS_PENDING]);

    statusActAs($ops, 'ops');

    $this->service->approve($ops, $pending);

    expect($pending->fresh())
        ->status->toBe(User::STATUS_APPROVED)
        ->approved_by->toBe($ops->id)
        ->approved_at->not->toBeNull();

    $this->service->reject($ops, $pimpinan);
    expect($pimpinan->fresh()->status)->toBe(User::STATUS_REJECTED);

    $again = statusUser($this->coop, null, User::STATUS_PENDING);
    $this->service->reject($ops, $again);
    expect($again->fresh()->status)->toBe(User::STATUS_REJECTED);

    Mail::assertSent(UserApprovedMail::class, 1);
    Mail::assertSent(UserRejectedMail::class, 2);
});

it('Ops tidak dapat mengubah status akunnya sendiri', function () {
    $ops = User::factory()->ops()->create();
    statusActAs($ops, 'ops');

    expect(fn () => $this->service->reject($ops, $ops))->toThrow(AuthorizationException::class)
        ->and($ops->fresh()->status)->toBe(User::STATUS_APPROVED);
});

it('Dinas dapat mengubah pengelola KDKMP tetapi tidak akun Ops, Dinas, atau Pimpinan', function () {
    $dinas = User::factory()->dinas()->create();
    $manager = statusUser($this->coop, null, User::STATUS_PENDING);
    $ops = User::factory()->ops()->create(['status' => User::STATUS_PENDING]);
    $otherDinas = User::factory()->dinas()->create(['status' => User::STATUS_PENDING]);
    $pimpinan = User::factory()->pimpinan()->create(['status' => User::STATUS_PENDING]);

    statusActAs($dinas, 'superadmin');

    $this->service->approve($dinas, $manager);
    expect($manager->fresh()->status)->toBe(User::STATUS_APPROVED);

    foreach ([$ops, $otherDinas, $pimpinan] as $protected) {
        expect(fn () => $this->service->approve($dinas, $protected))->toThrow(AuthorizationException::class)
            ->and($protected->fresh()->status)->toBe(User::STATUS_PENDING);
    }
});

it('Ketua dapat mengubah status pengguna koperasinya sendiri', function () {
    $ketua = statusUser($this->coop, 'Ketua');
    $bendahara = statusUser($this->coop, 'Bendahara', User::STATUS_PENDING);
    $anggota = statusUser($this->coop, null, User::STATUS_PENDING);

    statusActAs($ketua, 'admin', $this->coop);

    $this->service->approve($ketua, $bendahara);
    $this->service->reject($ketua, $anggota);

    expect($bendahara->fresh()->status)->toBe(User::STATUS_APPROVED)
        ->and($anggota->fresh()->status)->toBe(User::STATUS_REJECTED);
});

it('Ketua tidak dapat mengubah dirinya sendiri, sesama Ketua, atau pengguna koperasi lain', function () {
    $ketua = statusUser($this->coop, 'Ketua');
    $otherKetua = statusUser($this->coop, 'Ketua', User::STATUS_PENDING);
    $otherCoopUser = statusUser(statusCoop('Koperasi Status B'), null, User::STATUS_PENDING);
    $ops = User::factory()->ops()->create(['status' => User::STATUS_PENDING]);

    statusActAs($ketua, 'admin', $this->coop);

    expect(fn () => $this->service->reject($ketua, $ketua))->toThrow(AuthorizationException::class)
        ->and($ketua->fresh()->status)->toBe(User::STATUS_APPROVED);

    foreach ([$otherKetua, $otherCoopUser, $ops] as $blocked) {
        expect(fn () => $this->service->approve($ketua, $blocked))->toThrow(AuthorizationException::class)
            ->and($blocked->fresh()->status)->toBe(User::STATUS_PENDING);
    }
});

it('Wakil Ketua Bidang Anggota dan Sekretaris hanya dapat mengubah akun anggota, bukan pengurus', function (string $roleName) {
    $actor = statusUser($this->coop, $roleName);
    $anggota = statusUser($this->coop, null, User::STATUS_PENDING);
    $pengurus = statusUser($this->coop, 'Bendahara', User::STATUS_PENDING);
    $ketua = statusUser($this->coop, 'Ketua', User::STATUS_PENDING);

    statusActAs($actor, 'admin', $this->coop);

    $this->service->approve($actor, $anggota);
    expect($anggota->fresh()->status)->toBe(User::STATUS_APPROVED);

    foreach ([$pengurus, $ketua] as $blocked) {
        expect(fn () => $this->service->approve($actor, $blocked))->toThrow(AuthorizationException::class)
            ->and($blocked->fresh()->status)->toBe(User::STATUS_PENDING);
    }
})->with(['Wakil Ketua Bidang Anggota', 'Sekretaris']);

it('peran lain tidak boleh mengubah status meski izinnya diberikan lewat menu peran', function (string $roleName) {
    $role = statusRole($roleName);
    $role->givePermissionTo(
        Permission::findOrCreate(UserStatusService::PERMISSION_APPROVE, 'web'),
        Permission::findOrCreate(UserStatusService::PERMISSION_REJECT, 'web'),
    );

    $actor = statusUser($this->coop, $roleName);
    $anggota = statusUser($this->coop, null, User::STATUS_PENDING);

    statusActAs($actor, 'admin', $this->coop);

    expect(fn () => $this->service->approve($actor, $anggota))->toThrow(AuthorizationException::class)
        ->and($anggota->fresh()->status)->toBe(User::STATUS_PENDING);
})->with(['Bendahara', 'Wakil Ketua Bidang Usaha', 'Ketua Pengawas', 'Anggota Pengawas']);

it('peran Ketua tanpa izin Approve:User tetap ditolak', function () {
    $ketua = statusUser($this->coop, 'Ketua');
    statusRole('Ketua')->revokePermissionTo([UserStatusService::PERMISSION_APPROVE, UserStatusService::PERMISSION_REJECT]);
    $anggota = statusUser($this->coop, null, User::STATUS_PENDING);

    statusActAs($ketua, 'admin', $this->coop);

    expect(fn () => $this->service->approve($ketua, $anggota))->toThrow(AuthorizationException::class);
});

it('anggota, kurir, dan pimpinan tidak boleh mengubah status', function () {
    $anggota = statusUser($this->coop);
    $pimpinan = User::factory()->pimpinan()->create();
    $target = statusUser($this->coop, null, User::STATUS_PENDING);

    statusActAs($anggota, 'admin', $this->coop);
    expect(fn () => $this->service->approve($anggota, $target))->toThrow(AuthorizationException::class);

    statusActAs($pimpinan, 'pimpinan');
    expect(fn () => $this->service->approve($pimpinan, $target))->toThrow(AuthorizationException::class)
        ->and($target->fresh()->status)->toBe(User::STATUS_PENDING);
});

it('menolak transisi status yang tidak valid', function () {
    $ops = User::factory()->ops()->create();
    statusActAs($ops, 'ops');

    $approved = statusUser($this->coop);
    $rejected = statusUser($this->coop, null, User::STATUS_REJECTED);

    // Tolak hanya dari Menunggu; setujui tidak dari Disetujui.
    expect(fn () => $this->service->reject($ops, $approved))->toThrow(RuntimeException::class)
        ->and(fn () => $this->service->reject($ops, $rejected))->toThrow(RuntimeException::class)
        ->and(fn () => $this->service->approve($ops, $approved))->toThrow(RuntimeException::class);

    // Yang ditolak boleh disetujui ulang.
    $this->service->approve($ops, $rejected);
    expect($rejected->fresh()->status)->toBe(User::STATUS_APPROVED);
});

it('status tersimpan walau email gagal terkirim, dan kegagalannya dilaporkan', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP mati'));

    $ops = User::factory()->ops()->create();
    $pending = statusUser($this->coop, null, User::STATUS_PENDING);
    statusActAs($ops, 'ops');

    $change = $this->service->approve($ops, $pending);

    expect($pending->fresh()->status)->toBe(User::STATUS_APPROVED)
        ->and($change->emailFailed)->toBeTrue()
        ->and($change->emailSent)->toBeFalse();
});

it('tidak mengirim email bila akun tidak punya alamat email', function () {
    $ops = User::factory()->ops()->create();
    $pending = statusUser($this->coop, null, User::STATUS_PENDING);
    $pending->forceFill(['email' => null])->saveQuietly();
    statusActAs($ops, 'ops');

    $change = $this->service->approve($ops, $pending);

    expect($pending->fresh()->status)->toBe(User::STATUS_APPROVED)
        ->and($change->emailSent)->toBeFalse()->and($change->emailFailed)->toBeFalse();
    Mail::assertNothingSent();
});

it('Wakil Anggota dan Sekretaris tidak punya hak mengubah akun pengurus lewat policy', function () {
    $sekretaris = statusUser($this->coop, 'Sekretaris');
    $bendahara = statusUser($this->coop, 'Bendahara', User::STATUS_PENDING);
    $anggota = statusUser($this->coop, null, User::STATUS_PENDING);

    statusActAs($sekretaris, 'admin', $this->coop);

    expect($sekretaris->can('approve', $bendahara))->toBeFalse()
        ->and($sekretaris->can('approve', $anggota))->toBeTrue()
        ->and($sekretaris->can('reject', $anggota))->toBeTrue();
});

describe('tabel pengguna', function () {
    it('menampilkan tombol per baris sesuai status dan kewenangan', function () {
        $ketua = statusUser($this->coop, 'Ketua');
        $pending = statusUser($this->coop, null, User::STATUS_PENDING);
        $rejected = statusUser($this->coop, null, User::STATUS_REJECTED);
        $approved = statusUser($this->coop);
        $otherKetua = statusUser($this->coop, 'Ketua', User::STATUS_PENDING);

        statusActAs($ketua, 'admin', $this->coop);

        Livewire::test(ListUsers::class)
            ->assertTableActionVisible('approve', $pending)
            ->assertTableActionVisible('reject', $pending)
            ->assertTableActionVisible('approve', $rejected)
            ->assertTableActionHidden('reject', $rejected)
            ->assertTableActionHidden('approve', $approved)
            ->assertTableActionHidden('reject', $approved)
            ->assertTableActionHidden('approve', $otherKetua)
            ->assertTableActionHidden('approve', $ketua);
    });

    it('menyetujui dan menolak lewat tombol per baris', function () {
        $ketua = statusUser($this->coop, 'Ketua');
        $a = statusUser($this->coop, null, User::STATUS_PENDING);
        $b = statusUser($this->coop, null, User::STATUS_PENDING);

        statusActAs($ketua, 'admin', $this->coop);

        Livewire::test(ListUsers::class)
            ->callTableAction('approve', $a)
            ->assertNotified()
            ->callTableAction('reject', $b)
            ->assertNotified();

        expect($a->fresh()->status)->toBe(User::STATUS_APPROVED)
            ->and($b->fresh()->status)->toBe(User::STATUS_REJECTED);
    });

    it('menolak pemanggilan langsung oleh peran yang tidak berhak', function () {
        $bendahara = statusUser($this->coop, 'Bendahara');
        $pending = statusUser($this->coop, null, User::STATUS_PENDING);

        statusActAs($bendahara, 'admin', $this->coop);

        Livewire::test(ListUsers::class)
            ->assertTableActionHidden('approve', $pending)
            ->assertTableActionHidden('reject', $pending)
            ->assertTableBulkActionHidden('approve')
            ->assertTableBulkActionHidden('reject')
            // Lewati pemeriksaan tombol milik helper tes: ini meniru request Livewire yang dibuat langsung.
            ->call('mountTableAction', 'approve', (string) $pending->getKey())
            ->call('callMountedTableAction');

        expect($pending->fresh()->status)->toBe(User::STATUS_PENDING);
    });

    it('aksi massal memakai aturan yang sama dan melewati akun di luar kewenangan', function () {
        $sekretaris = statusUser($this->coop, 'Sekretaris');
        $anggota1 = statusUser($this->coop, null, User::STATUS_PENDING);
        $anggota2 = statusUser($this->coop, null, User::STATUS_PENDING);
        $pengurus = statusUser($this->coop, 'Bendahara', User::STATUS_PENDING);
        $sudahDisetujui = statusUser($this->coop);

        statusActAs($sekretaris, 'admin', $this->coop);

        Livewire::test(ListUsers::class)
            ->assertTableBulkActionVisible('approve')
            ->callTableBulkAction('approve', [$anggota1, $anggota2, $pengurus, $sudahDisetujui])
            ->assertNotified();

        expect($anggota1->fresh()->status)->toBe(User::STATUS_APPROVED)
            ->and($anggota2->fresh()->status)->toBe(User::STATUS_APPROVED)
            ->and($pengurus->fresh()->status)->toBe(User::STATUS_PENDING)
            ->and($sudahDisetujui->fresh()->status)->toBe(User::STATUS_APPROVED);
    });

    it('aksi massal hanya menolak akun berstatus menunggu', function () {
        $ketua = statusUser($this->coop, 'Ketua');
        $pending = statusUser($this->coop, null, User::STATUS_PENDING);
        $approved = statusUser($this->coop);

        statusActAs($ketua, 'admin', $this->coop);

        Livewire::test(ListUsers::class)
            ->callTableBulkAction('reject', [$pending, $approved]);

        expect($pending->fresh()->status)->toBe(User::STATUS_REJECTED)
            ->and($approved->fresh()->status)->toBe(User::STATUS_APPROVED);
    });
});
