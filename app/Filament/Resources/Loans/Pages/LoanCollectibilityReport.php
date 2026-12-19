<?php

namespace App\Filament\Resources\Loans\Pages;

use App\Exports\LoanCollectibilityExport;
use App\Filament\Resources\Loans\LoanResource;
use App\Filament\Resources\Loans\Widgets\LoanCollectibilityStats;
use App\Models\Loan;
use App\Services\LoanCollectibilityService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Resources\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Laporan kolektibilitas pinjaman: kualitas, sisa pokok, penyisihan piutang, dan rasio NPL.
 */
class LoanCollectibilityReport extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = LoanResource::class;

    protected string $view = 'filament.member-credit.table-page';

    protected static ?string $title = 'Kolektibilitas Pinjaman';

    private const LEVEL_COLORS = [
        'lancar' => 'success',
        'kurang_lancar' => 'warning',
        'diragukan' => 'danger',
        'macet' => 'danger',
    ];

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportExcel')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('success')
                ->action(fn () => Excel::download(
                    new LoanCollectibilityExport((int) Filament::getTenant()?->getKey(), app(LoanCollectibilityService::class)),
                    'Kolektibilitas_Pinjaman_'.now()->format('Y-m-d_His').'.xlsx',
                )),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            LoanCollectibilityStats::class,
        ];
    }

    public function table(Table $table): Table
    {
        $service = app(LoanCollectibilityService::class);

        $level = fn (Loan $record): array => $service->classify($service->daysLate($record));

        return $table
            ->query(fn (): Builder => $service->openLoansQuery((int) Filament::getTenant()?->getKey())->with('member'))
            ->defaultSort('oldest_unpaid_due_date')
            ->groups([
                Group::make('collectibility')
                    ->label('Kolektibilitas')
                    ->getKeyFromRecordUsing(fn (Loan $record): string => $level($record)['key'])
                    ->getTitleFromRecordUsing(fn (Loan $record): string => $level($record)['label'])
                    ->orderQueryUsing(fn (Builder $query, string $direction): Builder => $query->orderBy('oldest_unpaid_due_date', $direction === 'asc' ? 'desc' : 'asc'))
                    ->collapsible(),
            ])
            ->columns([
                TextColumn::make('member.full_name')
                    ->label('Anggota')
                    ->description(fn (Loan $record): string => (string) $record->loan_number)
                    ->searchable(['loan_number']),
                TextColumn::make('oldest_unpaid_due_date')
                    ->label('Jatuh Tempo Tertua')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('days_late')
                    ->label('Terlambat')
                    ->state(fn (Loan $record): int => $service->daysLate($record))
                    ->suffix(' hari')
                    ->alignEnd(),
                TextColumn::make('collectibility')
                    ->label('Kolektibilitas')
                    ->badge()
                    ->state(fn (Loan $record): string => $level($record)['label'])
                    ->color(fn (Loan $record): string => self::LEVEL_COLORS[$level($record)['key']] ?? 'gray'),
                TextColumn::make('outstanding_principal')
                    ->label('Sisa Pokok')
                    ->money('IDR', decimalPlaces: 0)
                    ->alignEnd(),
                TextColumn::make('provision')
                    ->label('Penyisihan')
                    ->state(fn (Loan $record): float => (float) $record->getAttribute('outstanding_principal') * (float) $level($record)['provision_rate'] / 100)
                    ->money('IDR', decimalPlaces: 0)
                    ->alignEnd(),
            ])
            ->filters([
                SelectFilter::make('collectibility')
                    ->label('Kolektibilitas minimal')
                    ->options(collect($service->levels())
                        ->reject(fn (array $item): bool => $item['key'] === $service->levels()[0]['key'])
                        ->mapWithKeys(fn (array $item): array => [$item['key'] => $item['label']])
                        ->all())
                    ->query(function (Builder $query, array $data) use ($service): Builder {
                        $key = $data['value'] ?? null;

                        if ($key === null) {
                            return $query;
                        }

                        return $query->whereHas('loanSchedules', fn (Builder $schedules) => $schedules
                            ->where('status', '!=', 'paid')
                            ->whereDate('due_date', '<=', today()->subDays($service->minDaysLate($key))));
                    }),
            ])
            ->recordUrl(fn (Loan $record): string => LoanResource::getUrl('view', ['record' => $record]));
    }
}
