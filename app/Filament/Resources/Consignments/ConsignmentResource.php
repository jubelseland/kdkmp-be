<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments;

use App\Filament\Clusters\TitipanAnggota\TitipanAnggotaCluster;
use App\Filament\Support\ConsignmentScreen;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Dasar semua daftar di Titipan Anggota. Datanya hanya berubah lewat aksi yang memanggil layanan titipan, jadi
 * tambah, ubah, dan hapus bawaan Filament ditutup. Izinnya izin khusus *:Consignment, bukan izin per model.
 */
abstract class ConsignmentResource extends Resource
{
    protected static ?string $cluster = TitipanAnggotaCluster::class;

    /** @return list<string> Salah satu izin ini cukup untuk membuka layarnya. */
    abstract protected static function viewPermissions(): array;

    public static function canViewAny(): bool
    {
        return ConsignmentScreen::allows(...static::viewPermissions());
    }

    public static function canAccess(): bool
    {
        return static::canViewAny();
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function canForceDelete(Model $record): bool
    {
        return false;
    }

    public static function canForceDeleteAny(): bool
    {
        return false;
    }

    public static function canRestore(Model $record): bool
    {
        return false;
    }

    public static function canRestoreAny(): bool
    {
        return false;
    }

    protected static function dateFilter(string $column): Filter
    {
        return Filter::make($column)
            ->label('Tanggal')
            ->schema([
                DatePicker::make('from')->label('Dari tanggal'),
                DatePicker::make('until')->label('Sampai tanggal'),
            ])
            ->query(fn (Builder $query, array $data): Builder => $query
                ->when($data['from'] ?? null, fn (Builder $query, $date) => $query->whereDateFrom($column, $date))
                ->when($data['until'] ?? null, fn (Builder $query, $date) => $query->whereDateUntil($column, $date)));
    }
}
