<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Suppliers;

use App\Enums\SupplierType;
use App\Filament\Resources\Consignments\Actions\ConsignmentForms;
use App\Filament\Resources\Consignments\ConsignmentResource;
use App\Filament\Resources\Consignments\Suppliers\Pages\ListSuppliers;
use App\Filament\Resources\Consignments\Suppliers\Pages\ServeConsignor;
use App\Filament\Support\ConsignmentScreen;
use App\Filament\Support\RowActions;
use App\Models\Supplier;
use App\Services\Consignment\ConsignmentAccess;
use App\Services\Consignment\SupplierService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

/** Menu Penitip: tugas hari ini, data supplier, dan pintu ke halaman tiap penitip. */
class SupplierResource extends ConsignmentResource
{
    protected static ?string $model = Supplier::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'Penitip';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'Penitip';

    protected static ?string $pluralModelLabel = 'Penitip';

    protected static ?string $slug = 'penitip';

    protected static function viewPermissions(): array
    {
        return [
            ConsignmentAccess::PERMISSION_RECEIVE,
            ConsignmentAccess::PERMISSION_RETURN,
            ConsignmentAccess::PERMISSION_MANAGE_TERMS,
            ConsignmentAccess::PERMISSION_SETTLE,
            ConsignmentAccess::PERMISSION_VIEW_REPORT,
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with('member')
                ->withCount(['consignedProducts as active_goods_count' => fn (Builder $query) => $query->where('is_active', true)]))
            ->heading('Semua penitip')
            ->defaultSort('name')
            ->recordUrl(fn (Supplier $record): string => self::getUrl('serve', ['record' => $record]))
            ->columns([
                TextColumn::make('name')
                    ->label('Nama')
                    ->description(fn (Supplier $record): string => $record->type->label())
                    ->searchable(['name', 'identity_number'])
                    ->sortable(),
                TextColumn::make('membership')
                    ->label('Keanggotaan')
                    ->state(fn (Supplier $record): string => $record->membershipLabel())
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Anggota' ? 'info' : 'success')
                    ->description(fn (Supplier $record): ?string => $record->isMember() ? $record->member->member_number : null),
                TextColumn::make('identity_number')
                    ->label('No. KTP/NIB')
                    ->placeholder('Belum diisi')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('phone')
                    ->label('Nomor HP')
                    ->description(fn (Supplier $record): ?string => $record->email)
                    ->placeholder('-')
                    ->searchable(['phone', 'email']),
                TextColumn::make('active_goods_count')->label('Barang titipan')->alignEnd()->sortable(),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->filters([
                TernaryFilter::make('membership')
                    ->label('Keanggotaan')
                    ->trueLabel('Anggota')
                    ->falseLabel('Bukan anggota')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->membership(true),
                        false: fn (Builder $query): Builder => $query->membership(false),
                        blank: fn (Builder $query): Builder => $query,
                    ),
                SelectFilter::make('type')->label('Jenis')->options(SupplierType::options()),
                TernaryFilter::make('is_active')->label('Status')->trueLabel('Aktif')->falseLabel('Nonaktif'),
            ])
            ->searchPlaceholder('Cari nama, nomor KTP/NIB, atau nomor HP')
            ->emptyStateIcon('heroicon-o-user-group')
            ->emptyStateHeading('Belum ada penitip')
            ->emptyStateDescription('Tekan Tambah penitip saat ada yang pertama kali menitipkan barang.')
            ->recordActions([
                ...RowActions::make([
                    self::editAction(...),
                    fn (): Action => Action::make('toggleActive')
                        ->label(fn (Supplier $record): string => $record->is_active ? 'Nonaktifkan' : 'Aktifkan')
                        ->icon(fn (Supplier $record): Heroicon => $record->is_active ? Heroicon::OutlinedPause : Heroicon::OutlinedPlay)
                        ->color(fn (Supplier $record): string => $record->is_active ? 'danger' : 'success')
                        ->visible(fn (): bool => ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_MANAGE_TERMS))
                        ->requiresConfirmation()
                        ->modalDescription(fn (Supplier $record): string => $record->is_active
                            ? 'Penitip ini tidak bisa menitipkan barang baru. Barang yang masih di toko tetap bisa dijual, dihitung, dan dibayar.'
                            : 'Penitip ini bisa menitipkan barang lagi.')
                        ->action(function (Supplier $record): void {
                            $active = ! $record->is_active;
                            ConsignmentScreen::attempt('Status belum diubah', fn () => app(SupplierService::class)->setActive($record, $active, ConsignmentScreen::user()));
                            ConsignmentScreen::success($active ? 'Penitip diaktifkan' : 'Penitip dinonaktifkan');
                        }),
                ]),
            ]);
    }

    /** Sesudah disimpan, halaman penitip barunya langsung terbuka untuk mendaftarkan dan menerima barangnya. */
    public static function createAction(): Action
    {
        return self::saveAction('createSupplier')
            ->label('Tambah penitip')
            ->icon(Heroicon::OutlinedPlus)
            ->modalHeading('Tambah penitip');
    }

    public static function editAction(): Action
    {
        return self::saveAction('editSupplier')
            ->label('Ubah')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->modalHeading(fn (Supplier $record): string => "Ubah {$record->name}")
            ->fillForm(fn (Supplier $record): array => [
                ...$record->only(['identity_number', 'name', 'phone', 'email', 'member_id']),
                'type' => $record->type->value,
                'is_member' => $record->member_id !== null,
            ]);
    }

    /** Formulir yang sama untuk menambah dan mengubah. */
    private static function saveAction(string $name): Action
    {
        return Action::make($name)
            ->visible(fn (): bool => ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_MANAGE_TERMS))
            ->modalWidth('2xl')
            ->modalSubmitActionLabel('Simpan')
            ->modalCancelActionLabel('Batal')
            ->schema(ConsignmentForms::supplier())
            ->action(function (array $data, ?Supplier $record, Component $livewire): void {
                $supplier = ConsignmentScreen::attempt('Data penitip belum disimpan', fn () => app(SupplierService::class)->save(
                    ConsignmentScreen::cooperativeId(),
                    $data,
                    ConsignmentScreen::user(),
                    $record,
                ));
                $isLinkedAutomatically = $supplier->member_id !== null && blank($data['member_id'] ?? null);

                ConsignmentScreen::success(
                    "{$supplier->name} disimpan",
                    $isLinkedAutomatically ? 'No. KTP-nya milik anggota koperasi, jadi penitip ini ditandai Anggota.' : null,
                );

                if ($record === null) {
                    $livewire->redirect(self::getUrl('serve', ['record' => $supplier]), navigate: true);
                }
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSuppliers::route('/'),
            'serve' => ServeConsignor::route('/{record}'),
        ];
    }
}
