<?php

namespace App\Filament\Resources\ReportingPeriods;

use App\Enums\Quarter;
use App\Enums\ReportingPeriodStatus;
use App\Filament\Resources\ReportingPeriods\Pages\ManageReportingPeriods;
use App\Models\ReportingPeriod;
use App\Services\Pimpinan\PeriodSnapshotService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class ReportingPeriodResource extends Resource
{
    protected static bool $isScopedToTenant = false;

    protected static ?string $model = ReportingPeriod::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = 'Periode Pelaporan';

    protected static ?string $pluralModelLabel = 'Periode Pelaporan';

    protected static ?string $modelLabel = 'Periode Pelaporan';

    protected static string|UnitEnum|null $navigationGroup = 'Master Data';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Periode')
                    ->description('Triwulan yang dipakai portal pimpinan untuk snapshot & perbandingan periode')
                    ->schema([
                        TextInput::make('year')
                            ->label('Tahun')
                            ->numeric()
                            ->minValue(2020)
                            ->maxValue(2100)
                            ->required(),
                        Select::make('quarter')
                            ->label('Triwulan')
                            ->options(collect(Quarter::cases())->mapWithKeys(
                                fn (Quarter $quarter): array => [$quarter->value => $quarter->label()],
                            ))
                            ->required()
                            ->unique(
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('year', $get('year')),
                            )
                            ->validationMessages([
                                'unique' => 'Triwulan ini untuk tahun tersebut sudah ada.',
                            ]),
                        DatePicker::make('start_date')
                            ->label('Tanggal Mulai')
                            ->required(),
                        DatePicker::make('end_date')
                            ->label('Tanggal Akhir')
                            ->required()
                            ->afterOrEqual('start_date'),
                        Select::make('status')
                            ->label('Status')
                            ->options(collect(ReportingPeriodStatus::cases())->mapWithKeys(
                                fn (ReportingPeriodStatus $status): array => [$status->value => $status->label()],
                            ))
                            ->default(ReportingPeriodStatus::Open->value)
                            ->required()
                            ->helperText('Terkunci = angka pimpinan untuk periode ini tidak berubah lagi. Tidak bisa diubah balik ke terbuka.'),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('year', 'desc')
            ->columns([
                TextColumn::make('year')
                    ->label('Tahun')
                    ->sortable(),
                TextColumn::make('quarter')
                    ->label('Triwulan')
                    ->formatStateUsing(fn (Quarter $state): string => $state->label())
                    ->sortable(),
                TextColumn::make('start_date')
                    ->label('Mulai')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('end_date')
                    ->label('Akhir')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (ReportingPeriodStatus $state): string => $state->label())
                    ->color(fn (ReportingPeriodStatus $state): string => $state->color()),
            ])
            ->recordActions([
                Action::make('captureSnapshot')
                    ->label('Ambil Snapshot')
                    ->icon(Heroicon::OutlinedCamera)
                    ->color('gray')
                    ->visible(fn (ReportingPeriod $record): bool => $record->isOpen())
                    ->requiresConfirmation()
                    ->modalHeading('Ambil snapshot periode')
                    ->modalDescription('Menyimpan angka KDKMP saat ini untuk periode ini (bisa diulang selama periode masih terbuka).')
                    ->action(function (ReportingPeriod $record): void {
                        $count = app(PeriodSnapshotService::class)->capture($record);

                        Notification::make()
                            ->title('Snapshot disimpan')
                            ->body("{$count} KDKMP berhasil di-snapshot untuk {$record->label()}.")
                            ->success()
                            ->send();
                    }),
                Action::make('lockAndCapture')
                    ->label('Kunci & Snapshot')
                    ->icon(Heroicon::OutlinedLockClosed)
                    ->color('warning')
                    ->visible(fn (ReportingPeriod $record): bool => $record->isOpen())
                    ->requiresConfirmation()
                    ->modalHeading('Kunci periode & ambil snapshot')
                    ->modalDescription('Periode akan dikunci. Dashboard pimpinan memakai snapshot ini (tidak berubah lagi). Tidak bisa dibuka ulang.')
                    ->action(function (ReportingPeriod $record): void {
                        $count = app(PeriodSnapshotService::class)->capture($record);
                        $record->update(['status' => ReportingPeriodStatus::Locked->value]);

                        Notification::make()
                            ->title('Periode dikunci')
                            ->body("{$count} snapshot disimpan. {$record->label()} sekarang terkunci.")
                            ->success()
                            ->send();
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageReportingPeriods::route('/'),
        ];
    }
}
