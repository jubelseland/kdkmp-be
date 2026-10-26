<?php

namespace App\Filament\Resources\MonitoringResults\Tables;

use App\Enums\FollowUpStatus;
use App\Models\CooperativeMonitoring;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MonitoringResultsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with('reportingPeriod')
                ->withCount([
                    'findings',
                    'findings as open_findings_count' => fn (Builder $findingQuery) => $findingQuery->where('status', FollowUpStatus::Open->value),
                ]))
            ->columns([
                TextColumn::make('period_label')
                    ->label('Periode')
                    ->state(fn (CooperativeMonitoring $record): ?string => $record->reportingPeriod?->label())
                    ->weight('medium'),
                TextColumn::make('visit_date')
                    ->label('Tanggal Kunjungan')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('lhp_date')
                    ->label('Tanggal LHP')
                    ->date('d M Y')
                    ->placeholder('-'),
                TextColumn::make('follow_up_due_at')
                    ->label('Batas Tindak Lanjut')
                    ->date('d M Y')
                    ->placeholder('-')
                    ->color(fn (CooperativeMonitoring $record): ?string => $record->follow_up_due_at?->isPast() && $record->open_findings_count > 0
                        ? 'danger'
                        : null),
                TextColumn::make('findings_count')
                    ->label('Rekomendasi')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('open_findings_count')
                    ->label('Belum Selesai')
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'warning' : 'success'),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label('Lihat')
                    ->icon(Heroicon::OutlinedEye),
            ])
            ->defaultSort('visit_date', 'desc')
            ->emptyStateHeading('Belum ada hasil monitoring')
            ->emptyStateDescription('Hasil kunjungan monitoring dari Dinas Koperasi akan tampil di sini.')
            ->emptyStateIcon(Heroicon::OutlinedClipboardDocumentCheck);
    }
}
