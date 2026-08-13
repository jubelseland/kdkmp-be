<?php

namespace App\Filament\Resources\Cooperatives\RelationManagers;

use App\Models\Cooperative;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class OfficialsRelationManager extends RelationManager
{
    protected static string $relationship = 'officials';

    protected static ?string $title = 'Pengurus & Pengawas';

    protected static ?string $modelLabel = 'pengurus';

    protected static ?string $pluralModelLabel = 'pengurus';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Pengurus';
    }

    public static function getTabComponent(Model $ownerRecord, string $pageClass): Tab
    {
        /** @var Cooperative $ownerRecord */
        return Tab::make('Pengurus')
            ->icon(Heroicon::OutlinedUserGroup)
            ->badge((string) $ownerRecord->officials()->count());
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->heading('Pengurus & Pengawas')
            ->description($this->getSummaryDescription())
            ->emptyStateHeading('Belum ada data pengurus')
            ->emptyStateDescription('Jalankan sync SIMKOPDES untuk mengambil data pengurus dan pengawas dari pusat.')
            ->emptyStateIcon(Heroicon::OutlinedUserGroup)
            ->columns([
                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('position')
                    ->label('Jabatan')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('board_role')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'PENGURUS' => 'Pengurus',
                        'PENGAWAS' => 'Pengawas',
                        default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'PENGURUS' => 'success',
                        'PENGAWAS' => 'warning',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('phone')
                    ->label('No. HP')
                    ->formatStateUsing(fn (?string $state): string => $this->maskPhone($state))
                    ->placeholder('-'),
                TextColumn::make('nik')
                    ->label('NIK')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('synced_from_simkopdes_at')
                    ->label('Sync SIMKOPDES')
                    ->dateTime('d M Y H:i')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('board_role')
            ->filters([
                SelectFilter::make('board_role')
                    ->label('Status')
                    ->options([
                        'PENGURUS' => 'Pengurus',
                        'PENGAWAS' => 'Pengawas',
                    ]),
            ])
            ->paginated([10, 25, 50]);
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    private function getSummaryDescription(): string
    {
        /** @var Cooperative $cooperative */
        $cooperative = $this->getOwnerRecord();

        $total = $cooperative->officials()->count();
        $pengurus = $cooperative->officials()->where('board_role', 'PENGURUS')->count();
        $pengawas = $cooperative->officials()->where('board_role', 'PENGAWAS')->count();

        return "Total: {$total} · Pengurus: {$pengurus} · Pengawas: {$pengawas} (sumber: SIMKOPDES)";
    }

    private function maskPhone(?string $phone): string
    {
        if ($phone === null || $phone === '') {
            return '-';
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? $phone;
        if (strlen($digits) < 8) {
            return $phone;
        }

        return substr($digits, 0, 3).str_repeat('*', max(strlen($digits) - 7, 3)).substr($digits, -4);
    }
}
