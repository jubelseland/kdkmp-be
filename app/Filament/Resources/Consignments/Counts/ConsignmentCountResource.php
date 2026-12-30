<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Counts;

use App\Filament\Resources\Consignments\ConsignmentResource;
use App\Filament\Resources\Consignments\Counts\Pages\ListConsignmentCounts;
use App\Models\ConsignmentCount;
use App\Services\Consignment\ConsignmentAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Riwayat hitung sisa. Hitungan yang sudah disimpan tidak diubah; selisih berikutnya masuk hitungan berikutnya. */
class ConsignmentCountResource extends ConsignmentResource
{
    protected static ?string $model = ConsignmentCount::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Riwayat';

    protected static ?string $navigationLabel = 'Hitung Sisa';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'Hitung Sisa';

    protected static ?string $pluralModelLabel = 'Hitung Sisa';

    protected static ?string $slug = 'hitung-sisa';

    protected static function viewPermissions(): array
    {
        return [ConsignmentAccess::PERMISSION_RECEIVE, ConsignmentAccess::PERMISSION_SETTLE, ConsignmentAccess::PERMISSION_VIEW_REPORT];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['supplier.member', 'counter'])
                ->withCount('items')
                ->withSum('items', 'sold_amount')
                ->withSum('items', 'compensation_amount'))
            ->defaultSort('counted_at', 'desc')
            ->columns([
                TextColumn::make('count_number')->label('No.')->searchable(),
                TextColumn::make('counted_at')->label('Tanggal')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('supplier.name')
                    ->label('Penitip')
                    ->description(fn (ConsignmentCount $record): ?string => $record->supplier?->membershipLabel())
                    ->searchable(),
                TextColumn::make('reason')->label('Alasan')->formatStateUsing(fn (ConsignmentCount $record): string => $record->reasonLabel()),
                TextColumn::make('items_count')->label('Barang')->alignEnd(),
                TextColumn::make('items_sum_sold_amount')->label('Hak dari penjualan')->money('IDR', decimalPlaces: 0)->alignEnd(),
                TextColumn::make('items_sum_compensation_amount')->label('Ganti rugi')->money('IDR', decimalPlaces: 0)->alignEnd(),
                TextColumn::make('counter.name')->label('Petugas')->placeholder('-')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('reason')->label('Alasan')->options(ConsignmentCount::reasonLabels()),
                self::dateFilter('counted_at'),
            ])
            ->searchPlaceholder('Cari nomor hitungan atau penitip')
            ->emptyStateIcon('heroicon-o-clipboard-document-check')
            ->emptyStateHeading('Belum ada hitungan')
            ->emptyStateDescription('Hitungannya muncul di sini setelah sisa barang dihitung di menu Penitip.')
            ->recordActions([
                Action::make('details')
                    ->label('Rincian')
                    ->icon(Heroicon::OutlinedEye)
                    ->link()
                    ->modalHeading(fn (ConsignmentCount $record): string => $record->count_number)
                    ->modalWidth('3xl')
                    ->modalContent(fn (ConsignmentCount $record) => view('filament.consignment.count-details', ['count' => $record->load('items.product')]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListConsignmentCounts::route('/')];
    }
}
