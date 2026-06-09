<?php

namespace App\Filament\Superadmin\Resources\SimkopdesFinancialAccounts;

use App\Filament\Superadmin\Resources\SimkopdesFinancialAccounts\Pages\ListSimkopdesFinancialAccounts;
use App\Filament\Superadmin\Resources\SimkopdesFinancialAccounts\Pages\ViewSimkopdesFinancialAccount;
use App\Filament\Superadmin\Resources\SimkopdesFinancialAccounts\RelationManagers\MappingsRelationManager;
use App\Models\SimkopdesFinancialAccount;
use App\Models\User;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class SimkopdesFinancialAccountResource extends Resource
{
    protected static ?string $model = SimkopdesFinancialAccount::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static ?string $navigationLabel = 'Pemetaan Laporan Keuangan';

    protected static ?string $pluralModelLabel = 'Akun Laporan Keuangan SIMKOPDES';

    protected static ?string $modelLabel = 'Akun Laporan Keuangan SIMKOPDES';

    protected static string|UnitEnum|null $navigationGroup = 'Integrasi SIMKOPDES';

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->isSuperAdmin();
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Akun SIMKOPDES')
                ->description('Struktur akun mengikuti template pusat KDKMP dan tidak dapat diubah. Atur pemetaan kode COA KDMP pada tabel di bawah.')
                ->columns(4)
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('account_code')->label('Kode Akun'),
                    TextEntry::make('account_name')->label('Nama Akun'),
                    TextEntry::make('section')
                        ->label('Bagian Laporan')
                        ->badge()
                        ->formatStateUsing(fn (string $state): string => $state === 'is' ? 'Laba Rugi' : 'Posisi Keuangan'),
                    TextEntry::make('normal')
                        ->label('Saldo Normal')
                        ->badge()
                        ->placeholder('-')
                        ->formatStateUsing(fn (?string $state): string => match ($state) {
                            'debit' => 'Debit',
                            'credit' => 'Kredit',
                            default => '-',
                        }),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('account_code')
                    ->label('Kode')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('account_name')
                    ->label('Nama Akun')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('section')
                    ->label('Bagian')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'is' ? 'info' : 'success')
                    ->formatStateUsing(fn (string $state): string => $state === 'is' ? 'Laba Rugi' : 'Posisi Keuangan')
                    ->sortable(),
                TextColumn::make('normal')
                    ->label('Saldo Normal')
                    ->badge()
                    ->placeholder('-')
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'debit' => 'Debit',
                        'credit' => 'Kredit',
                        default => '-',
                    }),
                TextColumn::make('mappings_count')
                    ->counts('mappings')
                    ->label('Jumlah Pemetaan')
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'primary' : 'gray')
                    ->alignCenter(),
            ])
            ->defaultSort('sort_order')
            ->filters([
                SelectFilter::make('section')
                    ->label('Bagian')
                    ->options([
                        'bs' => 'Posisi Keuangan',
                        'is' => 'Laba Rugi',
                    ]),
                SelectFilter::make('is_amount')
                    ->label('Tipe Baris')
                    ->options([
                        '1' => 'Baris Nilai',
                        '0' => 'Header',
                    ]),
            ])
            ->recordUrl(fn (SimkopdesFinancialAccount $record): ?string => $record->is_amount
                ? ViewSimkopdesFinancialAccount::getUrl(['record' => $record])
                : null);
    }

    public static function getRelations(): array
    {
        return [
            MappingsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSimkopdesFinancialAccounts::route('/'),
            'view' => ViewSimkopdesFinancialAccount::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }
}
