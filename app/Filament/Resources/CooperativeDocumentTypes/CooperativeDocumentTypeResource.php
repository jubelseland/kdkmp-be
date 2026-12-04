<?php

namespace App\Filament\Resources\CooperativeDocumentTypes;

use App\Filament\Concerns\HiddenFromCooperativePanels;
use App\Filament\Resources\CooperativeDocumentTypes\Pages\ManageCooperativeDocumentTypes;
use App\Models\CooperativeDocumentType;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class CooperativeDocumentTypeResource extends Resource
{
    use HiddenFromCooperativePanels;

    protected static bool $isScopedToTenant = false;

    protected static ?string $model = CooperativeDocumentType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $navigationLabel = 'Jenis Dokumen KDKMP';

    protected static ?string $pluralModelLabel = 'Jenis Dokumen KDKMP';

    protected static ?string $modelLabel = 'Jenis Dokumen KDKMP';

    protected static string|UnitEnum|null $navigationGroup = 'Master Data';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Jenis Dokumen')
                    ->description('Dokumen wajib untuk mengukur kelengkapan arsip KDKMP')
                    ->schema([
                        TextInput::make('code')
                            ->label('Kode')
                            ->placeholder('Contoh: nib')
                            ->required()
                            ->maxLength(50)
                            ->unique(ignoreRecord: true),
                        TextInput::make('name')
                            ->label('Nama')
                            ->placeholder('Contoh: NIB (Nomor Induk Berusaha)')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('sort_order')
                            ->label('Urutan Tampil')
                            ->numeric()
                            ->default(0)
                            ->required(),
                        Toggle::make('is_required')
                            ->label('Wajib')
                            ->default(true)
                            ->helperText('Kalau nonaktif, jenis ini tidak dihitung di indikator "% lengkap"'),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('sort_order')
                    ->label('Urutan')
                    ->sortable(),
                TextColumn::make('code')
                    ->label('Kode')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable(),
                ToggleColumn::make('is_required')
                    ->label('Wajib')
                    ->disabled(fn (): bool => ! (Auth::user()?->can('Update:CooperativeDocumentType') ?? false)),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCooperativeDocumentTypes::route('/'),
        ];
    }
}
