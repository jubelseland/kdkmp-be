<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use App\Models\Courier;
use App\Models\DeliveryTracking;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Filament\Schemas\Components\Tabs\Tab;

class DeliveryTrackingsRelationManager extends RelationManager
{
    protected static string $relationship = 'deliveryTrackings';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Riwayat Pengiriman';
    }

    public static function gettabComponent(Model $ownerRecord, string $pageClass): Tab
    {
        return Tab::make('Riwayat Pengiriman')
            ->icon('heroicon-o-truck')
            ->badge(DeliveryTracking::where('order_id', $ownerRecord->id)->count());
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    protected static bool $isLazy = false;

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Tracking')
                    ->schema([
                        Select::make('courier_id')
                            ->label('Kurir')
                            ->relationship(
                                'courier',
                                'name',
                                fn($query, $livewire) => $query->where('cooperative_id', $livewire->ownerRecord->cooperative_id)
                            )
                            ->searchable()
                            ->preload()
                            ->required()
                            ->getOptionLabelFromRecordUsing(fn(Courier $record) => $record->name . ' (' . $record->code . ')'),
                        Select::make('status')
                            ->label('Status')
                            ->options([
                                DeliveryTracking::STATUS_ASSIGNED => 'Ditugaskan',
                                DeliveryTracking::STATUS_PICKED_UP => 'Diambil',
                                DeliveryTracking::STATUS_ON_THE_WAY => 'Dalam Perjalanan',
                                DeliveryTracking::STATUS_ARRIVED => 'Tiba di Tujuan',
                                DeliveryTracking::STATUS_DELIVERED => 'Terkirim',
                            ])
                            ->required()
                            ->native(false),
                        Textarea::make('notes')
                            ->label('Catatan')
                            ->rows(3)
                            ->maxLength(500),
                    ])->columns(2),
                Section::make('Lokasi & Bukti')
                    ->schema([
                        TextInput::make('latitude')
                            ->label('Latitude')
                            ->numeric()
                            ->step(0.00000001)
                            ->helperText('Koordinat GPS latitude'),
                        TextInput::make('longitude')
                            ->label('Longitude')
                            ->numeric()
                            ->step(0.00000001)
                            ->helperText('Koordinat GPS longitude'),
                        FileUpload::make('photo')
                            ->label('Foto Bukti')
                            ->image()
                            ->directory('delivery-tracking/photos')
                            ->disk('public')
                            ->maxSize(2048)
                            ->imagePreviewHeight('150')
                            ->helperText('Foto bukti pengiriman (maksimal 2MB)'),
                    ])->columns(2),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('status')
            ->columns([
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn(string $state): string => match ($state) {
                        DeliveryTracking::STATUS_ASSIGNED => 'info',
                        DeliveryTracking::STATUS_PICKED_UP => 'warning',
                        DeliveryTracking::STATUS_ON_THE_WAY => 'warning',
                        DeliveryTracking::STATUS_ARRIVED => 'success',
                        DeliveryTracking::STATUS_DELIVERED => 'success',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn(string $state): string => match ($state) {
                        DeliveryTracking::STATUS_ASSIGNED => 'Ditugaskan',
                        DeliveryTracking::STATUS_PICKED_UP => 'Diambil',
                        DeliveryTracking::STATUS_ON_THE_WAY => 'Dalam Perjalanan',
                        DeliveryTracking::STATUS_ARRIVED => 'Tiba di Tujuan',
                        DeliveryTracking::STATUS_DELIVERED => 'Terkirim',
                        default => $state,
                    })
                    ->sortable(),
                TextColumn::make('courier.name')
                    ->label('Kurir')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('courier.code')
                    ->label('ID Driver')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('notes')
                    ->label('Catatan')
                    ->limit(50)
                    ->tooltip(fn($record) => $record->notes)
                    ->toggleable(),
                TextColumn::make('latitude')
                    ->label('Latitude')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('longitude')
                    ->label('Longitude')
                    ->toggleable(isToggledHiddenByDefault: true),
                ImageColumn::make('photo')
                    ->label('Foto')
                    ->circular()
                    ->placeholder('-'),
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        DeliveryTracking::STATUS_ASSIGNED => 'Ditugaskan',
                        DeliveryTracking::STATUS_PICKED_UP => 'Diambil',
                        DeliveryTracking::STATUS_ON_THE_WAY => 'Dalam Perjalanan',
                        DeliveryTracking::STATUS_ARRIVED => 'Tiba di Tujuan',
                        DeliveryTracking::STATUS_DELIVERED => 'Terkirim',
                    ]),
            ])
            ->headerActions([
                // CreateAction removed - tracking entries are created automatically when order is assigned to courier
            ])
            ->recordActions([
                EditAction::make()
                    ->label('Update Status'),
                // DeleteAction removed - tracking history should not be deleted
            ])
            ->toolbarActions([
                // Bulk actions removed - tracking history should be preserved
            ])
            ->defaultSort('created_at', 'desc');
    }
}
