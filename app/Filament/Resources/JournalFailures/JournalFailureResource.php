<?php

namespace App\Filament\Resources\JournalFailures;

use App\Filament\Resources\JournalFailures\Pages\ListJournalFailures;
use App\Filament\Resources\JournalFailures\Tables\JournalFailuresTable;
use App\Models\JournalFailure;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Transaksi yang jurnalnya gagal dibuat otomatis. Selama masih ada di sini, transaksinya belum masuk laporan keuangan.
 * Sistem mencoba ulang tiap 15 menit; bila akun belum lengkap, lengkapi lalu tekan Coba ulang.
 */
class JournalFailureResource extends Resource
{
    protected static ?string $model = JournalFailure::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static ?string $navigationLabel = 'Jurnal Gagal';

    protected static ?string $modelLabel = 'Jurnal Gagal';

    protected static ?string $pluralModelLabel = 'Jurnal Gagal';

    protected static ?string $slug = 'jurnal-gagal';

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $cooperativeId = auth()->user()?->cooperative_id;

        return $cooperativeId ? $query->where('cooperative_id', $cooperativeId) : $query;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()->unresolved()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return JournalFailuresTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJournalFailures::route('/'),
        ];
    }
}
