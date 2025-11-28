<?php

namespace App\Filament\Resources\ShuAllocationSettings\RelationManagers;

use App\Models\ShuAllocationType;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\RawJs;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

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
                    ->options(ShuAllocationType::all()->pluck('name', 'id'))
                    ->required()
                    ->searchable()
                    ->columnSpan(1),
                TextInput::make('percentage')
                    ->label('Persentase (%)')
                    ->numeric()
                    ->suffix('%')
                    ->required()
                    ->minValue(0)
                    ->maxValue(100)
                    ->step(0.01)
                    ->mask(RawJs::make('$money($input)'))
                    ->stripCharacters(',')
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
            ->modifyQueryUsing(fn(Builder $query) => $query->with('allocationType')->orderBy('order'))
            ->columns([
                TextColumn::make('allocationType.name')
                    ->label('Nama Alokasi')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('allocationType.allocation_type')
                    ->label('Tipe')
                    ->badge()
                    ->color(fn($state) => match ($state) {
                        'wajib' => 'danger',
                        'opsional' => 'warning',
                        default => 'gray',
                    })
                    ->icon(fn($state) => match ($state) {
                        'wajib' => 'heroicon-o-check-circle',
                        'opsional' => 'heroicon-o-question-mark-circle',
                        default => 'heroicon-o-question-mark-circle',
                    })
                    ->formatStateUsing(fn($state) => match ($state) {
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
                            ->formatStateUsing(fn($state) => $state . '%')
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
                    ->modalDescription('Buat item alokasi SHU untuk pengaturan ini'),
            ])
            ->recordActions([
                EditAction::make(),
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
