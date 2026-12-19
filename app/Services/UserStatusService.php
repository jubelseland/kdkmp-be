<?php

namespace App\Services;

use App\Mail\UserApprovedMail;
use App\Mail\UserRejectedMail;
use App\Models\User;
use App\Support\SafePermission;
use App\Support\UserDirectory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Satu-satunya pintu untuk menyetujui / menolak akun pengguna.
 *
 * Tombol per baris, aksi massal, dan pemanggilan langsung semuanya lewat sini, jadi aturan hak aksesnya
 * sama dan tidak bergantung pada tombol yang tampil. Aturan:
 *
 * - Tidak ada yang boleh mengubah status akunnya sendiri.
 * - Ops: semua akun.
 * - Dinas: hanya akun pengelola koperasi, dan hanya yang terlihat di portal dinas yang dipakai.
 * - Pengurus koperasi: hanya akun koperasinya sendiri, wajib punya izin Approve:User / Reject:User, dan
 *     · Ketua                                        : semua akun kecuali sesama Ketua,
 *     · Wakil Ketua Bidang Anggota dan Sekretaris    : hanya akun tanpa peran (anggota, kurir),
 *     · peran lain                                   : tidak boleh.
 * - Transisi: setujui dari menunggu/ditolak; tolak hanya dari menunggu.
 */
class UserStatusService
{
    public const PERMISSION_APPROVE = 'Approve:User';

    public const PERMISSION_REJECT = 'Reject:User';

    private const ROLE_KETUA = 'Ketua';

    private const ROLES_MEMBER_AFFAIRS = ['Wakil Ketua Bidang Anggota', 'Sekretaris'];

    /**
     * Apakah pengguna ini pada dasarnya boleh memakai aksi status (untuk menampilkan tombol massal).
     * Kewenangan atas tiap akun tetap diperiksa saat aksinya dijalankan.
     */
    public function canUseActions(User $actor, bool $approve): bool
    {
        if ($actor->status !== User::STATUS_APPROVED || $actor->trashed() || $actor->isPimpinan()) {
            return false;
        }

        if ($actor->isOps() || $actor->isDinas()) {
            return true;
        }

        if (! $actor->isCooperativeUser() || $actor->cooperative_id === null) {
            return false;
        }

        $roles = $this->roleNames($actor);

        return SafePermission::userCanAny($actor, [$approve ? self::PERMISSION_APPROVE : self::PERMISSION_REJECT])
            && (in_array(self::ROLE_KETUA, $roles, true) || array_intersect(self::ROLES_MEMBER_AFFAIRS, $roles) !== []);
    }

    public function canApprove(User $actor, User $target): bool
    {
        return $this->denialReason($actor, $target, self::PERMISSION_APPROVE) === null
            && $this->canApproveFrom($target);
    }

    public function canReject(User $actor, User $target): bool
    {
        return $this->denialReason($actor, $target, self::PERMISSION_REJECT) === null
            && $this->canRejectFrom($target);
    }

    /**
     * @throws AuthorizationException bila tidak berwenang
     * @throws RuntimeException bila status sekarang tidak boleh berpindah ke status tujuan
     */
    public function approve(User $actor, User $target): UserStatusChange
    {
        return $this->change($actor, $target, User::STATUS_APPROVED);
    }

    /**
     * @throws AuthorizationException bila tidak berwenang
     * @throws RuntimeException bila status sekarang tidak boleh berpindah ke status tujuan
     */
    public function reject(User $actor, User $target): UserStatusChange
    {
        return $this->change($actor, $target, User::STATUS_REJECTED);
    }

    /**
     * Aksi massal: akun yang tidak boleh atau tidak bisa diubah dilewati dan dihitung, sisanya diproses.
     *
     * @param  iterable<User>  $targets
     */
    public function approveMany(User $actor, iterable $targets): UserStatusBatchResult
    {
        return $this->changeMany($actor, $targets, User::STATUS_APPROVED);
    }

    /**
     * @param  iterable<User>  $targets
     */
    public function rejectMany(User $actor, iterable $targets): UserStatusBatchResult
    {
        return $this->changeMany($actor, $targets, User::STATUS_REJECTED);
    }

    /**
     * @param  iterable<User>  $targets
     */
    private function changeMany(User $actor, iterable $targets, string $status): UserStatusBatchResult
    {
        $result = new UserStatusBatchResult;

        foreach ($targets as $target) {
            try {
                $change = $this->change($actor, $target, $status);
            } catch (AuthorizationException) {
                $result->forbidden++;

                continue;
            } catch (RuntimeException) {
                $result->invalid++;

                continue;
            }

            $result->changed++;
            $change->emailSent ? $result->emailSent++ : null;
            $change->emailFailed ? $result->emailFailed++ : null;
        }

        return $result;
    }

    private function change(User $actor, User $target, string $status): UserStatusChange
    {
        $permission = $status === User::STATUS_APPROVED ? self::PERMISSION_APPROVE : self::PERMISSION_REJECT;

        $reason = $this->denialReason($actor, $target, $permission);

        if ($reason !== null) {
            throw new AuthorizationException($reason);
        }

        $user = DB::transaction(function () use ($actor, $target, $status): User {
            // Status dibaca ulang dengan kunci agar dua orang yang menekan tombol bersamaan tidak saling menimpa.
            $locked = User::query()->whereKey($target->getKey())->lockForUpdate()->firstOrFail();

            $allowed = $status === User::STATUS_APPROVED
                ? $this->canApproveFrom($locked)
                : $this->canRejectFrom($locked);

            if (! $allowed) {
                throw new RuntimeException($this->invalidTransitionMessage($locked, $status));
            }

            $locked->update([
                'status' => $status,
                'approved_by' => $actor->getKey(),
                'approved_at' => now(),
            ]);

            return $locked;
        });

        $target->setRawAttributes($user->getAttributes(), true);

        return $this->notify($user, $status);
    }

    private function notify(User $user, string $status): UserStatusChange
    {
        if (! $user->email) {
            return new UserStatusChange($user);
        }

        try {
            Mail::to($user->email)->send(
                $status === User::STATUS_APPROVED ? new UserApprovedMail($user) : new UserRejectedMail($user),
            );
        } catch (Throwable $e) {
            // Status sudah tersimpan; email yang gagal hanya dicatat dan dilaporkan ke pengguna layar.
            Log::error("Gagal mengirim email status akun ({$status}) ke user {$user->getKey()}: ".$e->getMessage());

            return new UserStatusChange($user, emailFailed: true);
        }

        return new UserStatusChange($user, emailSent: true);
    }

    private function canApproveFrom(User $target): bool
    {
        return in_array($target->status, [User::STATUS_PENDING, User::STATUS_REJECTED], true);
    }

    private function canRejectFrom(User $target): bool
    {
        return $target->status === User::STATUS_PENDING;
    }

    private function invalidTransitionMessage(User $target, string $status): string
    {
        return $status === User::STATUS_APPROVED
            ? 'Hanya akun berstatus Menunggu atau Ditolak yang dapat disetujui.'
            : 'Hanya akun berstatus Menunggu yang dapat ditolak.';
    }

    /**
     * Alasan penolakan, atau null bila actor berwenang atas target (status target tidak dinilai di sini).
     */
    private function denialReason(User $actor, User $target, string $permission): ?string
    {
        if ($actor->getKey() === null || $target->getKey() === null) {
            return 'Akun tidak valid.';
        }

        if ($actor->status !== User::STATUS_APPROVED || $actor->trashed()) {
            return 'Akun Anda tidak aktif.';
        }

        if ($actor->is($target)) {
            return 'Anda tidak dapat mengubah status akun sendiri.';
        }

        if ($target->trashed()) {
            return 'Akun sudah dihapus.';
        }

        if ($actor->isPimpinan()) {
            return 'Pimpinan tidak berwenang mengubah status pengguna.';
        }

        if ($actor->isOps()) {
            return null;
        }

        if ($actor->isDinas()) {
            return $target->isCooperativeUser() && UserDirectory::canManage($actor, $target)
                ? null
                : 'Dinas hanya dapat mengubah status akun pengelola koperasi.';
        }

        return $this->cooperativeDenialReason($actor, $target, $permission);
    }

    private function cooperativeDenialReason(User $actor, User $target, string $permission): ?string
    {
        if (! $actor->isCooperativeUser() || $actor->cooperative_id === null) {
            return 'Anda tidak berwenang mengubah status pengguna.';
        }

        if (! $target->isCooperativeUser() || (int) $target->cooperative_id !== (int) $actor->cooperative_id) {
            return 'Anda hanya dapat mengubah status pengguna koperasi Anda sendiri.';
        }

        if (! SafePermission::userCanAny($actor, [$permission])) {
            return 'Anda tidak memiliki izin untuk tindakan ini.';
        }

        $actorRoles = $this->roleNames($actor);
        $targetRoles = $this->roleNames($target);

        if (in_array(self::ROLE_KETUA, $actorRoles, true)) {
            return in_array(self::ROLE_KETUA, $targetRoles, true) || in_array($this->superAdminRole(), $targetRoles, true)
                ? 'Status sesama Ketua tidak dapat diubah.'
                : null;
        }

        if (array_intersect(self::ROLES_MEMBER_AFFAIRS, $actorRoles) !== []) {
            return $targetRoles === []
                ? null
                : 'Anda hanya dapat mengubah status akun anggota dan kurir, bukan akun pengurus.';
        }

        return 'Peran Anda tidak berwenang mengubah status pengguna.';
    }

    /**
     * Semua peran akun ini (global maupun koperasi), tanpa terpengaruh konteks panel yang sedang aktif.
     *
     * @return list<string>
     */
    private function roleNames(User $user): array
    {
        return $user->assignedRoles()->pluck('name')->all();
    }

    private function superAdminRole(): string
    {
        return (string) config('filament-shield.super_admin.name', 'super_admin');
    }
}
