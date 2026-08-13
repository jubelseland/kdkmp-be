<?php

namespace App\Filament\Resources\Cooperatives\RelationManagers;

use App\Models\Cooperative;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class BusinessActivitiesRelationManager extends RelationManager
{
    protected static string $relationship = 'businessActivities';

    protected static ?string $title = 'KBLI';

    protected static ?string $modelLabel = 'aktivitas usaha';

    protected static ?string $pluralModelLabel = 'aktivitas usaha';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'KBLI';
    }

    public static function getTabComponent(Model $ownerRecord, string $pageClass): Tab
    {
        /** @var Cooperative $ownerRecord */
        return Tab::make('KBLI')
            ->icon(Heroicon::OutlinedBriefcase)
            ->badge((string) $ownerRecord->businessActivities()->count());
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            ->heading('Aktivitas Usaha (KBLI)')
            ->description('Data bidang usaha dari SIMKOPDES.')
            ->emptyStateHeading('Belum ada data KBLI')
            ->emptyStateDescription('Jalankan sync SIMKOPDES untuk mengambil aktivitas usaha dari pusat.')
            ->emptyStateIcon(Heroicon::OutlinedBriefcase)
            ->columns([
                TextColumn::make('kbli_code')
                    ->label('Kode')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('title')
                    ->label('Judul')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('business_type')
                    ->label('Jenis Usaha')
                    ->badge()
                    ->placeholder('-'),
                TextColumn::make('business_type_pmk49')
                    ->label('Jenis PMK49')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('monthly_sales_average')
                    ->label('Rata-rata Penjualan/Bulan')
                    ->numeric()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('kbli_code')
            ->paginated([10, 25, 50, 100]);
    }

    public function isReadOnly(): bool
    {
        return true;
    }
}
