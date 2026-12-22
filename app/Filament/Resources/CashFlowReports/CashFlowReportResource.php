<?php

namespace App\Filament\Resources\CashFlowReports;

use App\Filament\Resources\CashFlowReports\Pages\ListCashFlowReports;
use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Models\User;
use App\Support\SafePermission;
use Filament\Resources\Resource;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class CashFlowReportResource extends Resource
{
    protected static ?string $model = null;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Laporan Arus Kas';

    protected static ?string $pluralModelLabel = 'Laporan Arus Kas';

    protected static string|UnitEnum|null $navigationGroup = 'Laporan Keuangan';

    protected static ?int $navigationSort = 8;

    public static function table(Table $table): Table
    {
        return $table
            ->heading('Rincian transaksi kas')
            ->description('Setiap baris adalah mutasi kas atau bank dari satu jurnal pada periode di atas.')
            ->columns([
                TextColumn::make('category')
                    ->label('Kategori')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'cash_equivalent' => 'Kas / Setara Kas',
                        'operating' => 'Operasi',
                        'investing' => 'Investasi',
                        'financing' => 'Pendanaan',
                        'Kas / Setara Kas' => 'Kas / Setara Kas',
                        'Operasi' => 'Operasi',
                        'Investasi' => 'Investasi',
                        'Pendanaan' => 'Pendanaan',
                        default => ucwords(str_replace('_', ' ', $state)),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'cash_equivalent' => 'primary',
                        'operating' => 'info',
                        'investing' => 'warning',
                        'financing' => 'success',
                        'Kas / Setara Kas' => 'primary',
                        'Operasi' => 'info',
                        'Investasi' => 'warning',
                        'Pendanaan' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('journal_date')
                    ->label('Tanggal')
                    ->date('d/m/Y'),
                TextColumn::make('journal_number')
                    ->label('No. Jurnal')
                    ->url(fn ($record): ?string => $record->journal_entry_id ? JournalEntryResource::getUrl('view', ['record' => $record->journal_entry_id]) : null)
                    ->openUrlInNewTab()
                    ->color('primary')
                    ->icon(Heroicon::ArrowTopRightOnSquare)
                    ->iconPosition(IconPosition::After)
                    ->extraAttributes(['style' => 'text-decoration:underline;'])
                    ->tooltip('Buka jurnal di tab baru'),
                TextColumn::make('account_name')
                    ->label('Keterangan Jurnal')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('cash_amount')
                    ->label('Jumlah')
                    ->money('IDR', decimalPlaces: 0)
                    ->alignEnd()
                    ->color(fn ($state): string => $state < 0 ? 'danger' : 'success')
                    ->summarize([
                        Sum::make()
                            ->money('IDR', decimalPlaces: 0)
                            ->label('Total'),
                    ]),
            ])
            ->defaultGroup('category')
            ->groups([
                Group::make('category')
                    ->label('Kategori')
                    ->collapsible()
                    ->titlePrefixedWithLabel(false)
                    // Urut Operasi, Investasi, Pendanaan; bukan abjad.
                    ->orderQueryUsing(fn (Builder $query, string $direction): Builder => $query->orderBy('category_order', $direction)),
            ])
            ->filters([])
            ->defaultSort(null)
            // Jurnal bisa puluhan ribu baris; memuat semuanya sekaligus membuat halaman berat.
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(50);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCashFlowReports::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canViewAny(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        if (! $user) {
            return false;
        }

        // Super admin selalu bisa akses
        if (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
            return true;
        }

        // Custom Shield: ViewAny:CashFlowReport; nama snake_case lama mungkin dipakai role lama
        return SafePermission::userCanAny($user, [
            'ViewAny:CashFlowReport',
            'view_any:_cash_flow_report',
        ]);
    }
}
