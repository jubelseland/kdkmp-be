<?php

namespace App\Filament\Resources\ProgramTypes;

use App\Filament\Concerns\HiddenFromCooperativePanels;
use App\Filament\Resources\ProgramTypes\Pages\ManageProgramTypes;
use App\Models\ProgramType;
use App\Support\MediaUrl;
use App\Support\UploadHelper;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class ProgramTypeResource extends Resource
{
    use HiddenFromCooperativePanels;

    protected static bool $isScopedToTenant = false;

    protected static ?string $model = ProgramType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Jenis Tabungan';

    protected static ?string $pluralModelLabel = 'Jenis Tabungan';

    protected static string|UnitEnum|null $navigationGroup = 'Master Data';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Details')
                    ->icon('heroicon-o-identification')
                    ->description('Informasi dasar jenis tabungan')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama')
                            ->placeholder('Contoh: Haji')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('code')
                            ->label('Kode')
                            ->placeholder('Contoh: HAJI')
                            ->required()
                            ->maxLength(50)
                            // Unique aktif saja; soft-deleted di-restore lewat ProgramTypeService.
                            ->scopedUnique(modifyQueryUsing: fn (Builder $query) => $query),
                        RichEditor::make('description')
                            ->label('Deskripsi')
                            ->maxLength(500),
                        FileUpload::make('icon')
                            ->label('Icon')
                            ->disk('s3-proxy')
                            ->directory('program-types/icons')
                            ->acceptedFileTypes(UploadHelper::IMAGE_TYPES)
                            ->visibility('public')
                            ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
                            ->image()
                            ->imageEditor()
                            ->maxSize(2048),
                    ]),
            ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                ImageColumn::make('icon')
                    ->label('Icon')
                    ->getStateUsing(fn ($record) => MediaUrl::fromKey($record->icon)),
                TextColumn::make('code')
                    ->label('Kode')
                    ->weight(FontWeight::Bold)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('description')
                    ->label('Deskripsi')
                    ->html(),
                ToggleColumn::make('is_active')
                    ->label('Status'),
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
            'index' => ManageProgramTypes::route('/'),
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
