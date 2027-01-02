<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Models\Cooperative;
use App\Models\Supplier;
use App\Models\User;
use App\Support\ConcurrentUpdate;
use App\Support\SafePermission;
use Closure;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/** Pemeriksaan akses dan penanganan pesan yang sama di semua layar titipan. */
final class ConsignmentScreen
{
    /** Fiturnya menyala untuk koperasi yang dibuka dan pengguna punya salah satu izin ini. */
    public static function allows(string ...$permissions): bool
    {
        $user = Auth::user();
        $tenant = Filament::getTenant();

        return $user instanceof User
            && $tenant instanceof Cooperative
            && $tenant->consignment_enabled
            && SafePermission::userCanAny($user, $permissions);
    }

    public static function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    public static function cooperativeId(): int
    {
        return (int) (Filament::getTenant()?->getKey() ?? self::user()->cooperative_id);
    }

    public static function supplier(mixed $supplierId): Supplier
    {
        return Supplier::query()->where('cooperative_id', self::cooperativeId())->find($supplierId)
            ?? throw new RuntimeException('Penitip tidak ditemukan.');
    }

    /**
     * Jalankan perintah ke layanan; pesan penolakannya tampil ke pengguna dan formulirnya tetap terbuka.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function attempt(string $failureTitle, Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (RuntimeException $e) {
            Notification::make()->title($failureTitle)->body(ConcurrentUpdate::messageFor($e))->danger()->send();

            throw new Halt;
        }
    }

    public static function success(string $title, ?string $body = null): void
    {
        Notification::make()->title($title)->body($body)->success()->send();
    }

    public static function money(float|int|string|null $amount): string
    {
        return ($amount < 0 ? '-' : '').'Rp'.number_format(abs((float) $amount), 0, ',', '.');
    }
}
