<?php

namespace App\Filament\Resources\Cooperatives\RelationManagers;

use App\Enums\OfficialLinkStatus;
use App\Models\Cooperative;
use App\Models\CooperativeOfficial;
use App\Services\Pimpinan\OfficialMatchingService;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class OfficialsRelationManager extends RelationManager
{
    protected static string $relationship = 'officials';

    protected static ?string $title = 'Pengurus & Pengawas';

    protected static ?string $modelLabel = 'pengurus';

    protected static ?string $pluralModelLabel = 'pengurus';

    /** @var Collection<int, OfficialLinkStatus>|null */
    private ?Collection $linkStatusCache = null;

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
        $matching = app(OfficialMatchingService::class);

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
                TextColumn::make('link_status')
                    ->label('SIMERAHPUTIH')
                    ->badge()
                    ->state(function (CooperativeOfficial $record) use ($matching): string {
                        return $this->linkStatusFor($record, $matching)->label();
                    })
                    ->color(function (CooperativeOfficial $record) use ($matching): string {
                        return $this->linkStatusFor($record, $matching)->color();
                    }),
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
                SelectFilter::make('link_status')
                    ->label('Tautan SIMERAHPUTIH')
                    ->options(OfficialLinkStatus::options())
                    ->query(function (Builder $query, array $data) use ($matching): Builder {
                        $value = $data['value'] ?? null;

                        if (blank($value)) {
                            return $query;
                        }

                        $status = OfficialLinkStatus::tryFrom((string) $value);

                        if ($status === null) {
                            return $query;
                        }

                        return $matching->constrainToStatus($query, $status);
                    }),
            ])
            ->paginated([10, 25, 50]);
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    private function linkStatusFor(
        CooperativeOfficial $record,
        OfficialMatchingService $matching,
    ): OfficialLinkStatus {
        if ($this->linkStatusCache === null) {
            $this->linkStatusCache = $matching->statusesFor(
                $this->getOwnerRecord()->officials()->get(['id', 'cooperative_id', 'nik']),
            );
        }

        return $this->linkStatusCache->get($record->id)
            ?? $matching->statusFor($record);
    }

    private function getSummaryDescription(): string
    {
        /** @var Cooperative $cooperative */
        $cooperative = $this->getOwnerRecord();
        $summary = app(OfficialMatchingService::class)->summaryFor($cooperative);

        return sprintf(
            'Total: %d · Punya akun: %d · Anggota tanpa akun: %d · Belum anggota: %d',
            $summary['total'],
            $summary['punya_akun'],
            $summary['tertaut_tanpa_akun'],
            $summary['belum_anggota'],
        );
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
