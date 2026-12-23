<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Illuminate\Database\Eloquent\Model;

/**
 * Aksi baris tabel yang menyesuaikan diri dengan jumlah aksi yang benar-benar tampil di baris itu.
 *
 * Jumlah dihitung per baris SESUDAH izin, status data, dan kondisi tampil tiap aksi diperiksa:
 * - 2 aksi atau lebih → satu menu titik tiga (⋮);
 * - tepat 1 aksi      → tampil langsung sebagai tautan, tanpa menu;
 * - 0 aksi            → kolom aksi kosong, tidak ada tombol apa pun.
 */
class RowActions
{
    /**
     * @param  array<int, callable(): Action>  $factories  Setiap pabrik mengembalikan Action baru (dipanggil dua kali: untuk menu dan untuk tautan langsung).
     * @return array<int, Action|ActionGroup>
     */
    public static function make(array $factories): array
    {
        $group = ActionGroup::make(array_map(fn (callable $factory): Action => $factory(), $factories));

        $visibleCount = fn (?Model $record): int => collect($group->record($record)->getActions())
            ->filter(fn (Action $action): bool => ! $action->record($record)->isHiddenInGroup())
            ->count();

        $group->hidden(fn (?Model $record): bool => $visibleCount($record) < 2);

        $singles = array_map(function (callable $factory) use ($visibleCount): Action {
            $action = $factory();

            return $action
                ->name($action->getName().'Direct')
                ->link()
                ->hidden(fn (?Model $record): bool => $visibleCount($record) !== 1);
        }, $factories);

        return [...$singles, $group];
    }
}
