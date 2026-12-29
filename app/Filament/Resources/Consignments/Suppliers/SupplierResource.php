<?php

declare(strict_types=1);

namespace App\Filament\Resources\Consignments\Suppliers;

use App\Enums\SupplierType;
use App\Filament\Resources\Consignments\Actions\ConsignmentForms;
use App\Filament\Resources\Consignments\ConsignmentResource;
use App\Filament\Resources\Consignments\Suppliers\Pages\ListSuppliers;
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

/** Daftar penitip: perorangan dan badan usaha, dengan tanda anggota atau bukan. */
class SupplierResource extends ConsignmentResource
{
    protected static ?string $model = Supplier::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'Supplier';

    protected static ?int $navigationSort = 7;

    protected static ?string $modelLabel = 'Supplier';

    protected static ?string $pluralModelLabel = 'Supplier';

    protected static ?string $slug = 'supplier';

    protected static function viewPermissions(): array
    {
        return [ConsignmentAccess::PERMISSION_RECEIVE, ConsignmentAccess::PERMISSION_MANAGE_TERMS, ConsignmentAccess::PERMISSION_SETTLE, ConsignmentAccess::PERMISSION_VIEW_REPORT];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with('member')
                ->withCount(['consignedProducts as active_goods_count' => fn (Builder $query) => $query->where('is_active', true)]))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nama')
                    ->description(fn (Supplier $record): string => $record->type->label())
                    ->searchable()
                    ->sortable(),
                TextColumn::make('membership')
                    ->label('Keanggotaan')
                    ->state(fn (Supplier $record): string => $record->membershipLabel())
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Anggota' ? 'success' : 'gray')
                    ->description(fn (Supplier $record): ?string => $record->isMember() ? $record->member->member_number : null),
                TextColumn::make('identity_number')
                    ->label('No. KTP/NIB')
                    ->placeholder('Belum diisi')
                    ->searchable(),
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
            ->emptyStateHeading('Belum ada supplier')
            ->emptyStateDescription('Tambahkan penitip barang di sini, atau langsung saat mendaftarkan barang titipan.')
            ->recordActions([
                ...RowActions::make([
                    fn (): Action => self::saveAction('editSupplier')
                        ->label('Ubah')
                        ->icon(Heroicon::OutlinedPencilSquare)
                        ->modalHeading(fn (Supplier $record): string => "Ubah {$record->name}")
                        ->fillForm(fn (Supplier $record): array => [
                            ...$record->only(['identity_number', 'name', 'phone', 'email', 'member_id']),
                            'type' => $record->type->value,
                            'is_member' => $record->member_id !== null,
                        ]),
                    fn (): Action => Action::make('toggleActive')
                        ->label(fn (Supplier $record): string => $record->is_active ? 'Nonaktifkan' : 'Aktifkan')
                        ->icon(fn (Supplier $record): Heroicon => $record->is_active ? Heroicon::OutlinedPause : Heroicon::OutlinedPlay)
                        ->color(fn (Supplier $record): string => $record->is_active ? 'danger' : 'success')
                        ->visible(fn (): bool => ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_MANAGE_TERMS))
                        ->requiresConfirmation()
                        ->modalDescription(fn (Supplier $record): string => $record->is_active
                            ? 'Supplier ini tidak bisa menitipkan barang baru. Barang yang masih di toko tetap bisa dijual, dihitung, dan dibayar.'
                            : 'Supplier ini bisa menitipkan barang lagi.')
                        ->action(function (Supplier $record): void {
                            $active = ! $record->is_active;
                            ConsignmentScreen::attempt('Status belum diubah', fn () => app(SupplierService::class)->setActive($record, $active, ConsignmentScreen::user()));
                            ConsignmentScreen::success($active ? 'Supplier diaktifkan' : 'Supplier dinonaktifkan');
                        }),
                ]),
            ]);
    }

    /** Formulir yang sama untuk menambah dan mengubah. */
    public static function saveAction(string $name): Action
    {
        return Action::make($name)
            ->visible(fn (): bool => ConsignmentScreen::allows(ConsignmentAccess::PERMISSION_MANAGE_TERMS))
            ->modalWidth('2xl')
            ->modalSubmitActionLabel('Simpan supplier')
            ->modalCancelActionLabel('Batal')
            ->schema(ConsignmentForms::supplier())
            ->action(function (array $data, ?Supplier $record): void {
                $supplier = ConsignmentScreen::attempt('Supplier belum disimpan', fn () => app(SupplierService::class)->save(
                    ConsignmentScreen::cooperativeId(),
                    $data,
                    ConsignmentScreen::user(),
                    $record,
                ));
                $isLinkedAutomatically = $supplier->member_id !== null && blank($data['member_id'] ?? null);

                ConsignmentScreen::success(
                    "{$supplier->name} disimpan",
                    $isLinkedAutomatically ? 'No. KTP-nya milik anggota koperasi, jadi supplier ini ditandai Anggota.' : null,
                );
            });
    }

    public static function getPages(): array
    {
        return ['index' => ListSuppliers::route('/')];
    }
}
