<?php

namespace App\Filament\Resources\Members\RelationManagers;

use App\Exceptions\MemberAddressOperationException;
use App\Models\MemberAddress;
use App\Services\MemberAddressService;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Validation\ValidationException;

class AddressesRelationManager extends RelationManager
{
    protected static string $relationship = 'addresses';

    protected static bool $isLazy = false;

    protected static string|\BackedEnum|null $icon = 'heroicon-o-map-pin';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Alamat Pengiriman';
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Data Alamat')
                    ->description('Informasi lengkap alamat pengiriman')
                    ->schema([
                        ToggleButtons::make('label')
                            ->label('Tandai Sebagai')
                            ->required()
                            ->inline()
                            ->options([
                                'Rumah' => 'Rumah',
                                'Kantor' => 'Kantor',
                            ])
                            ->icons([
                                'Rumah' => 'heroicon-o-home',
                                'Kantor' => 'heroicon-o-building-office',
                            ]),

                        TextInput::make('recipient_name')
                            ->label('Nama Penerima')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('Nama lengkap penerima'),

                        TextInput::make('recipient_phone')
                            ->label('No. HP Penerima')
                            ->required()
                            ->tel()
                            ->maxLength(20)
                            ->placeholder('08xxxxxxxxxx'),

                        Select::make('village_id')
                            ->label('Desa/Kelurahan')
                            ->relationship('village', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),

                        TextInput::make('postal_code')
                            ->label('Kode Pos')
                            ->maxLength(10)
                            ->placeholder('12345'),

                        Textarea::make('address')
                            ->label('Alamat Lengkap')
                            ->required()
                            ->rows(3)
                            ->placeholder('Jl. Nama Jalan No. XX, RT/RW XX/XX'),

                        Textarea::make('notes')
                            ->label('Catatan Tambahan')
                            ->rows(2)
                            ->placeholder('Petunjuk arah, patokan, dll. (Opsional)'),

                        Toggle::make('is_primary')
                            ->label('Alamat Utama')
                            ->helperText('Centang jika ini adalah alamat utama')
                            ->default(false),

                        Toggle::make('is_active')
                            ->label('Aktif')
                            ->default(true),
                    ]),
            ])->columns(1);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('label')
            ->columns([
                TextColumn::make('label')
                    ->label('Label')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('recipient_name')
                    ->label('Nama Penerima')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('recipient_phone')
                    ->label('No. HP')
                    ->searchable()
                    ->copyable()
                    ->copyMessage('Nomor HP disalin')
                    ->copyMessageDuration(1500),

                TextColumn::make('village.name')
                    ->label('Desa/Kelurahan')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('address')
                    ->label('Alamat')
                    ->searchable()
                    ->limit(50)
                    ->tooltip(function (TextColumn $column): ?string {
                        $state = $column->getState();

                        return strlen($state) > 50 ? $state : null;
                    }),

                IconColumn::make('is_primary')
                    ->label('Utama')
                    ->boolean(),

                ToggleColumn::make('is_active')
                    ->label('Status')
                    ->updateStateUsing(function (MemberAddress $record, bool $state): bool {
                        try {
                            app(MemberAddressService::class)->update(
                                $this->getOwnerRecord(),
                                (int) $record->id,
                                ['is_active' => $state],
                            );

                            return $state;
                        } catch (MemberAddressOperationException $e) {
                            Notification::make()
                                ->title('Gagal memperbarui status alamat')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();

                            return (bool) $record->is_active;
                        }
                    }),

                TextColumn::make('notes')
                    ->label('Catatan')
                    ->limit(30)
                    ->tooltip(function (TextColumn $column): ?string {
                        $state = $column->getState();

                        return $state ? (strlen($state) > 30 ? $state : null) : null;
                    })
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('is_primary')
                    ->label('Alamat Utama')
                    ->options([
                        1 => 'Ya',
                        0 => 'Tidak',
                    ]),

                SelectFilter::make('is_active')
                    ->label('Status Aktif')
                    ->options([
                        1 => 'Aktif',
                        0 => 'Tidak Aktif',
                    ]),

                TrashedFilter::make(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Tambah Alamat')
                    ->icon(Heroicon::OutlinedPlusCircle)
                    ->modalHeading('Tambah Alamat')
                    ->using(function (array $data): Model {
                        try {
                            return app(MemberAddressService::class)->store($this->getOwnerRecord(), $data);
                        } catch (MemberAddressOperationException $e) {
                            Notification::make()
                                ->title('Gagal menambah alamat')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();

                            throw ValidationException::withMessages([
                                'is_primary' => $e->getMessage(),
                            ]);
                        }
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->using(function (array $data, MemberAddress $record): Model {
                        try {
                            return app(MemberAddressService::class)->update(
                                $this->getOwnerRecord(),
                                (int) $record->id,
                                $data,
                            );
                        } catch (MemberAddressOperationException $e) {
                            Notification::make()
                                ->title('Gagal memperbarui alamat')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();

                            throw ValidationException::withMessages([
                                'is_primary' => $e->getMessage(),
                            ]);
                        }
                    }),
                DeleteAction::make()
                    ->using(function (MemberAddress $record): void {
                        try {
                            app(MemberAddressService::class)->destroy(
                                $this->getOwnerRecord(),
                                (int) $record->id,
                            );
                        } catch (MemberAddressOperationException $e) {
                            Notification::make()
                                ->title('Gagal menghapus alamat')
                                ->body($e->getMessage())
                                ->danger()
                                ->send();

                            throw ValidationException::withMessages([
                                'deleted' => $e->getMessage(),
                            ]);
                        }
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->label('Hapus'),
                    RestoreBulkAction::make()
                        ->label('Pulihkan'),
                ]),
            ])
            ->defaultSort('is_primary', 'desc')
            ->emptyStateHeading('Belum ada alamat pengiriman')
            ->emptyStateDescription('Tambahkan alamat untuk pengiriman pesanan anggota ini.')
            ->emptyStateIcon(Heroicon::OutlinedMapPin)
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withoutGlobalScopes([
                    SoftDeletingScope::class,
                ]));
    }
}
