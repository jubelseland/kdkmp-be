<?php

namespace App\Filament\Resources\ShuAllocationTypes;

use App\Filament\Resources\ShuAllocationTypes\Pages\ManageShuAllocationTypes;
use App\Models\ChartOfAccount;
use App\Models\ShuAllocationType;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class ShuAllocationTypeResource extends Resource
{
    protected static bool $isScopedToTenant = false;

    protected static ?string $model = ShuAllocationType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolderOpen;

    protected static ?string $navigationLabel = 'Data Alokasi SHU';

    protected static ?string $pluralModelLabel = 'Data Alokasi SHU';

    protected static string | UnitEnum | null $navigationGroup = 'Sisa Hasil Usaha';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nama')
                    ->required()
                    ->placeholder('Contoh: Dana Sosial')
                    ->maxLength(255),
                TextInput::make('code')
                    ->label('Kode')
                    ->required()
                    ->placeholder('Contoh: dana_sosial')
                    ->maxLength(50),
                ToggleButtons::make('allocation_type')
                    ->label('Tipe Alokasi')
                    ->options(['wajib' => 'Wajib', 'opsional' => 'Opsional'])
                    ->colors([
                        'wajib' => 'danger',
                        'opsional' => 'warning',
                    ])
                    ->icons([
                        'wajib' => 'heroicon-o-check-circle',
                        'opsional' => 'heroicon-o-question-mark-circle',
                    ])
                    ->default('wajib')
                    ->required()
                    ->inline(),
                Select::make('chart_of_account_id')
                    ->label('Akun COA')
                    ->options(function () {
                        return ChartOfAccount::query()
                            ->whereNull('deleted_at') // Exclude soft deleted
                            ->orderBy('account_type')
                            ->orderBy('code')
                            ->get()
                            ->mapWithKeys(function ($account) {
                                return [$account->id => "{$account->code} - {$account->name}"];
                            });
                    })
                    ->searchable()
                    ->preload()
                    ->placeholder('Pilih Akun COA')
                    ->helperText('Pilih akun COA yang sesuai untuk tipe alokasi SHU ini.'),
                TextInput::make('order')
                    ->required()
                    ->numeric()
                    ->label('Urutan')
                    ->default(0)
                    ->helperText('Urutan tampilan tipe alokasi SHU. Angka lebih kecil muncul paling atas.'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('order', 'asc')
            ->columns([
                TextColumn::make('code')
                    ->label('Kode')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable(),
                TextColumn::make('allocation_type')
                    ->label('Tipe Alokasi')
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
                    }),
                TextColumn::make('chartOfAccount.name')
                    ->label('Akun COA')
                    ->placeholder('-')
                    ->searchable(),
                TextColumn::make('order')
                    ->label('Urutan')
                    ->numeric()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('deleted_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
                ForceDeleteAction::make(),
                RestoreAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageShuAllocationTypes::route('/'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
