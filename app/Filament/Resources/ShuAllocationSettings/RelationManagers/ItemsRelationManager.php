<?php

namespace App\Filament\Resources\ShuAllocationSettings\RelationManagers;

use App\Models\ShuAllocationItem;
use App\Models\ShuAllocationSetting;
use App\Models\ShuAllocationType;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Item Alokasi SHU';

    protected static bool $isLazy = false;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Item Alokasi SHU';
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('shu_allocation_type_id')
                    ->label('Tipe Alokasi')
                    ->options(function (Get $get): array {
                        /** @var ShuAllocationSetting $setting */
                        $setting = $this->getOwnerRecord();
                        $mounted = $this->mountedTableActionRecord ?? null;

                        $currentTypeId = $get('shu_allocation_type_id') ?? $mounted?->shu_allocation_type_id;

                        $usedByOtherItems = $setting->items()
                            ->when($mounted, fn (Builder $query) => $query->whereKeyNot($mounted->getKey()))
                            ->pluck('shu_allocation_type_id')
                            ->filter()
                            ->map(fn ($id) => (int) $id)
                            ->all();

                        return ShuAllocationType::query()
                            ->forCooperative($setting->cooperative_id)
                            ->orderBy('order')
                            ->get()
                            ->filter(function (ShuAllocationType $type) use ($usedByOtherItems, $currentTypeId): bool {
                                if ($currentTypeId !== null && $currentTypeId !== '' && (int) $type->getKey() === (int) $currentTypeId) {
                                    return true;
                                }

                                return ! in_array((int) $type->getKey(), $usedByOtherItems, true);
                            })
                            ->mapWithKeys(fn (ShuAllocationType $type): array => [$type->getKey() => $type->name])
                            ->all();
                    })
                    ->required()
                    ->searchable()
                    ->columnSpan(1),
                TextInput::make('percentage')
                    ->label('Persentase (%)')
                    ->numeric()
                    ->suffix('%')
                    ->inputMode('decimal')
                    ->required()
                    ->minValue(0)
                    ->maxValue(100)
                    ->step(0.01)
                    ->helperText('Persentase alokasi untuk kategori ini')
                    ->default(0),
                TextInput::make('order')
                    ->label('Urutan')
                    ->numeric()
                    ->default(0)
                    ->required()
                    ->helperText('Urutan tampil (0 = paling atas)'),
                Textarea::make('description')
                    ->label('Keterangan')
                    ->placeholder('Keterangan tambahan (opsional)')
                    ->rows(3)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute(function ($record) {
                return $record->allocationType?->name ?? 'Unknown';
            })
            ->modifyQueryUsing(fn (Builder $query) => $query->with('allocationType')->orderBy('order'))
            ->columns([
                TextColumn::make('allocationType.name')
                    ->label('Nama Alokasi')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('allocationType.allocation_type')
                    ->label('Tipe')
                    ->badge()
                    ->color(fn ($state) => match ($state) {
                        'wajib' => 'danger',
                        'opsional' => 'warning',
                        default => 'gray',
                    })
                    ->icon(fn ($state) => match ($state) {
                        'wajib' => 'heroicon-o-check-circle',
                        'opsional' => 'heroicon-o-question-mark-circle',
                        default => 'heroicon-o-question-mark-circle',
                    })
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'wajib' => 'Wajib',
                        'opsional' => 'Opsional',
                        default => $state,
                    })
                    ->sortable(),
                TextColumn::make('percentage')
                    ->label('Persentase (%)')
                    ->numeric()
                    ->suffix('%')
                    ->summarize(
                        Sum::make('percentage')
                            ->formatStateUsing(fn ($state) => $state.'%')
                    )
                    ->alignEnd()
                    ->sortable()
                    ->weight('bold'),

                ToggleColumn::make('is_active')
                    ->label('Status'),

                TextColumn::make('description')
                    ->label('Keterangan')
                    ->limit(50)
                    ->wrap()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Buat Item Alokasi SHU')
                    ->icon('heroicon-o-plus-circle')
                    ->modalHeading('Buat Item Alokasi SHU')
                    ->modalDescription('Buat item alokasi SHU untuk pengaturan ini')
                    ->using(function (array $data): Model {
                        /** @var ShuAllocationSetting $setting */
                        $setting = $this->getOwnerRecord();
                        $incoming = (float) ($data['percentage'] ?? 0);
                        $typeId = (int) ($data['shu_allocation_type_id'] ?? 0);
                        if ($typeId !== 0 && ! $setting->allocationTypeIsAssignableToCooperative($typeId)) {
                            Notification::make()
                                ->title('Tipe alokasi tidak diizinkan')
                                ->body('Hanya tipe global atau tipe yang dibuat untuk koperasi ini yang dapat dipilih.')
                                ->danger()
                                ->send();

                            throw ValidationException::withMessages([
                                'shu_allocation_type_id' => 'Tipe alokasi tidak tersedia untuk koperasi pengaturan ini.',
                            ]);
                        }
                        if ($typeId !== 0 && $setting->allocationTypeAlreadyUsed($typeId)) {
                            Notification::make()
                                ->title('Tipe alokasi sudah digunakan')
                                ->body('Setiap tipe alokasi hanya boleh sekali pada pengaturan ini.')
                                ->danger()
                                ->send();

                            throw ValidationException::withMessages([
                                'shu_allocation_type_id' => 'Tipe alokasi ini sudah ada pada pengaturan ini.',
                            ]);
                        }
                        if (round((float) $setting->items()->sum('percentage') + $incoming, 2) > 100) {
                            Notification::make()
                                ->title('Total persentase melebihi 100%')
                                ->body('Sisa kuota untuk pengaturan ini: '.$setting->remainingPercentageCapacity().'%.')
                                ->danger()
                                ->send();

                            throw ValidationException::withMessages([
                                'percentage' => 'Jumlah persentase semua item tidak boleh melebihi 100%.',
                            ]);
                        }

                        return $this->getRelationship()->create($data);
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->using(function (ShuAllocationItem $record, array $data): Model {
                        /** @var ShuAllocationSetting $setting */
                        $setting = $this->getOwnerRecord();
                        $incoming = (float) ($data['percentage'] ?? 0);
                        $typeId = (int) ($data['shu_allocation_type_id'] ?? 0);
                        if ($typeId !== 0 && ! $setting->allocationTypeIsAssignableToCooperative($typeId)) {
                            Notification::make()
                                ->title('Tipe alokasi tidak diizinkan')
                                ->body('Hanya tipe global atau tipe yang dibuat untuk koperasi ini yang dapat dipilih.')
                                ->danger()
                                ->send();

                            throw ValidationException::withMessages([
                                'shu_allocation_type_id' => 'Tipe alokasi tidak tersedia untuk koperasi pengaturan ini.',
                            ]);
                        }
                        if ($typeId !== 0 && $setting->allocationTypeAlreadyUsed($typeId, $record->getKey())) {
                            Notification::make()
                                ->title('Tipe alokasi sudah digunakan')
                                ->body('Setiap tipe alokasi hanya boleh sekali pada pengaturan ini.')
                                ->danger()
                                ->send();

                            throw ValidationException::withMessages([
                                'shu_allocation_type_id' => 'Tipe alokasi ini sudah ada pada pengaturan ini.',
                            ]);
                        }
                        $othersSum = (float) $setting->items()->whereKeyNot($record->getKey())->sum('percentage');
                        if (round($othersSum + $incoming, 2) > 100) {
                            Notification::make()
                                ->title('Total persentase melebihi 100%')
                                ->body('Sisa kuota setelah mengabaikan item ini: '.$setting->remainingPercentageCapacity($record->getKey()).'%.')
                                ->danger()
                                ->send();

                            throw ValidationException::withMessages([
                                'percentage' => 'Jumlah persentase semua item tidak boleh melebihi 100%.',
                            ]);
                        }

                        $record->update($data);

                        return $record->fresh() ?? $record;
                    }),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                // Tidak ada bulk actions
            ])
            ->defaultSort('order', 'asc')
            ->emptyStateHeading('Belum ada item alokasi')
            ->emptyStateDescription('Item alokasi akan dibuat otomatis saat pengaturan dibuat.')
            ->emptyStateIcon('heroicon-o-list-bullet');
    }
}
