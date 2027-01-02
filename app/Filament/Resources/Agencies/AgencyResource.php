<?php

namespace App\Filament\Resources\Agencies;

use App\Filament\Resources\Agencies\Pages\ManageAgencies;
use App\Filament\Support\RowActions;
use App\Models\Agency;
use App\Models\Cooperative;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/** Daftar OPD; hanya muncul di koperasi yang fitur pegawainya dinyalakan tim ops. */
class AgencyResource extends Resource
{
    protected static ?string $model = Agency::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static ?string $navigationLabel = 'Data OPD';

    protected static ?string $modelLabel = 'OPD';

    protected static ?string $pluralModelLabel = 'Data OPD';

    protected static string|UnitEnum|null $navigationGroup = 'Anggota';

    protected static ?string $slug = 'opd';

    protected static ?string $recordTitleAttribute = 'name';

    public static function canAccess(): bool
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Cooperative
            && $tenant->employee_features_enabled
            && parent::canAccess();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nama OPD')
                    ->placeholder('Contoh: Dinas Pendidikan dan Kebudayaan')
                    ->required()
                    ->trim()
                    ->maxLength(200)
                    ->unique(ignoreRecord: true, modifyRuleUsing: self::withinCooperative(...))
                    ->validationMessages(['unique' => 'OPD dengan nama ini sudah ada.'])
                    ->columnSpanFull(),
                TextInput::make('code')
                    ->label('Kode')
                    ->placeholder('Contoh: DINDIK')
                    ->helperText('Opsional. Singkatan atau kode resmi OPD.')
                    ->trim()
                    ->maxLength(30)
                    ->unique(ignoreRecord: true, modifyRuleUsing: self::withinCooperative(...))
                    ->validationMessages(['unique' => 'Kode ini sudah dipakai OPD lain.']),
                Toggle::make('is_active')
                    ->label('Aktif')
                    ->helperText('OPD nonaktif tidak bisa dipilih untuk anggota baru.')
                    ->default(true)
                    ->inline(false),
                TextInput::make('treasurer_name')
                    ->label('Nama Bendahara')
                    ->trim()
                    ->maxLength(150),
                TextInput::make('treasurer_phone')
                    ->label('Nomor HP Bendahara')
                    ->placeholder('Contoh: 081234567890')
                    ->tel()
                    ->trim()
                    ->maxLength(30),
            ])
            ->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nama OPD')
                    ->description(fn (Agency $record): ?string => $record->code)
                    ->searchable(['name', 'code'])
                    ->sortable()
                    ->wrap(),
                TextColumn::make('treasurer_name')
                    ->label('Bendahara')
                    ->description(fn (Agency $record): ?string => $record->treasurer_phone)
                    ->placeholder('Belum diisi')
                    ->searchable(['treasurer_name', 'treasurer_phone']),
                TextColumn::make('employments_count')
                    ->label('Anggota')
                    ->counts('employments')
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Status')->trueLabel('Aktif')->falseLabel('Nonaktif'),
            ])
            ->searchPlaceholder('Cari nama, kode, atau bendahara')
            ->emptyStateIcon(Heroicon::OutlinedBuildingLibrary)
            ->emptyStateHeading('Belum ada OPD')
            ->emptyStateDescription('Tekan Tambah OPD untuk mendaftarkan OPD pertama.')
            ->recordActions(RowActions::make([
                fn (): EditAction => EditAction::make(),
                fn (): DeleteAction => DeleteAction::make()
                    ->before(function (Agency $record, DeleteAction $action): void {
                        $members = $record->employments()->count();

                        if ($members === 0) {
                            return;
                        }

                        Notification::make()
                            ->title('OPD belum bisa dihapus')
                            ->body("Masih dipakai {$members} anggota. Nonaktifkan saja agar tidak bisa dipilih lagi.")
                            ->danger()
                            ->send();
                        $action->cancel();
                    }),
            ]));
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAgencies::route('/'),
        ];
    }

    private static function withinCooperative(Unique $rule): Unique
    {
        return $rule->where('cooperative_id', Filament::getTenant()?->getKey());
    }
}
