<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Returns;

use App\Filament\Resources\Consignments\ConsignmentResource;
use App\Filament\Resources\Consignments\Returns\Pages\ListConsignmentReturns;
use App\Filament\Support\ConsignmentScreen;
use App\Filament\Support\RowActions;
use App\Models\ConsignmentReturn;
use App\Services\Consignment\ConsignmentAccess;
use App\Services\Consignment\ConsignmentReturnService;
use App\Support\ConsignmentQuantity;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ConsignmentReturnResource extends ConsignmentResource
{
    protected static ?string $model = ConsignmentReturn::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnLeft;

    protected static ?string $navigationLabel = 'Retur';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'Retur Konsinyasi';

    protected static ?string $pluralModelLabel = 'Retur Konsinyasi';

    protected static ?string $slug = 'retur';

    protected static function viewPermissions(): array
    {
        return [ConsignmentAccess::PERMISSION_RETURN, ConsignmentAccess::PERMISSION_VIEW_REPORT];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['member', 'product', 'recorder']))
            ->defaultSort('returned_at', 'desc')
            ->columns([
                TextColumn::make('return_number')
                    ->label('No.')
                    ->description(fn (ConsignmentReturn $record): string => $record->returned_at->translatedFormat('d M Y H:i'))
                    ->searchable(),
                TextColumn::make('product.name')
                    ->label('Barang')
                    ->description(fn (ConsignmentReturn $record): string => ConsignmentQuantity::format($record->product, $record->quantity))
                    ->searchable(),
                TextColumn::make('member.full_name')
                    ->label('Penitip')
                    ->description(fn (ConsignmentReturn $record): ?string => $record->member?->phone)
                    ->searchable(['full_name', 'member_number']),
                TextColumn::make('reason')->label('Alasan')->formatStateUsing(fn (string $state): string => ConsignmentReturn::reasonLabels()[$state] ?? $state),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ConsignmentReturn::statusLabels()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        ConsignmentReturn::STATUS_WAITING => 'warning',
                        ConsignmentReturn::STATUS_PICKED_UP => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('pickup_deadline')
                    ->label('Batas ambil')
                    ->date('d M Y')
                    ->placeholder(fn (ConsignmentReturn $record): string => $record->isWaiting() ? 'Belum diberi tahu' : '-')
                    ->color(fn (ConsignmentReturn $record): ?string => $record->isWaiting() && $record->pickup_deadline?->lt(today()) ? 'danger' : null)
                    ->sortable(),
                TextColumn::make('recorder.name')->label('Petugas')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(ConsignmentReturn::statusLabels()),
                SelectFilter::make('reason')->label('Alasan')->options(ConsignmentReturn::reasonLabels()),
                self::dateFilter('returned_at'),
            ])
            ->searchPlaceholder('Cari nomor, barang, atau penitip')
            ->emptyStateIcon('heroicon-o-arrow-uturn-left')
            ->emptyStateHeading('Belum ada retur')
            ->emptyStateDescription('Barang yang dikembalikan ke penitip muncul di sini, juga yang berasal dari hitung sisa.')
            ->recordActions([
                ...RowActions::make([
                    fn (): Action => self::step(
                        'markNotified',
                        'Sudah diberi tahu',
                        Heroicon::OutlinedBellAlert,
                        fn (ConsignmentReturn $record): bool => $record->notified_at === null,
                        'Batas ambil dihitung mulai hari ini.',
                        fn (ConsignmentReturn $record) => app(ConsignmentReturnService::class)->markNotified($record, ConsignmentScreen::user()),
                    ),
                    fn (): Action => self::step(
                        'markPickedUp',
                        'Sudah diambil',
                        Heroicon::OutlinedCheckCircle,
                        fn (): bool => true,
                        'Barangnya sudah dibawa pulang penitip.',
                        fn (ConsignmentReturn $record) => app(ConsignmentReturnService::class)->markPickedUp($record, ConsignmentScreen::user()),
                    ),
                    fn (): Action => self::step(
                        'discard',
                        'Keluarkan barang',
                        Heroicon::OutlinedTrash,
                        fn (ConsignmentReturn $record): bool => app(ConsignmentReturnService::class)->canDiscard($record),
                        'Barang yang tidak diambil dikeluarkan dari toko tanpa ganti rugi. Tindakan ini tidak bisa dibatalkan.',
                        fn (ConsignmentReturn $record) => app(ConsignmentReturnService::class)->discard($record, ConsignmentScreen::user()),
                    )
                        ->color('danger')
                        ->schema([
                            Checkbox::make('store_closed')
                                ->label('Toko sudah tutup dan barangnya belum diambil')
                                ->accepted()
                                ->visible(fn (ConsignmentReturn $record): bool => $record->product->consignment_category->isPickedUpSameDay()),
                        ]),
                ]),
            ]);
    }

    private static function step(string $name, string $label, Heroicon $icon, \Closure $applies, string $description, \Closure $run): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->visible(fn (ConsignmentReturn $record): bool => $record->isWaiting()
                && $applies($record)
                && ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_RETURN))
            ->requiresConfirmation()
            ->modalDescription($description)
            ->action(function (ConsignmentReturn $record) use ($run, $label): void {
                ConsignmentScreen::attempt('Status belum diubah', fn () => $run($record));
                ConsignmentScreen::success("{$record->return_number}: {$label}");
            });
    }

    public static function getPages(): array
    {
        return ['index' => ListConsignmentReturns::route('/')];
    }
}
