<?php

namespace App\Filament\Resources\TrialBalanceReports\Tables;

use App\Filament\Resources\TrialBalanceReports\TrialBalanceReportResource;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;

class TrialBalanceReportsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label('Kode Akun')
                    ->searchable()
                    ->sortable()
                    ->weight('medium'),
                TextColumn::make('name')
                    ->label('Nama Akun')
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('account_type')
                    ->label('Jenis')
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (?string $state): string => TrialBalanceReportResource::ACCOUNT_TYPES[$state] ?? (string) $state),
                TextColumn::make('debit')
                    ->label('Debit')
                    ->alignEnd()
                    ->state(fn ($record): float => TrialBalanceReportResource::columns($record)['debit'])
                    ->formatStateUsing(fn ($state): string => TrialBalanceReportResource::amountText((float) $state)),
                TextColumn::make('credit')
                    ->label('Kredit')
                    ->alignEnd()
                    ->state(fn ($record): float => TrialBalanceReportResource::columns($record)['credit'])
                    ->formatStateUsing(fn ($state): string => TrialBalanceReportResource::amountText((float) $state)),
            ])
            ->recordActions([
                Action::make('ledger')
                    ->label('Buku Besar')
                    ->icon('heroicon-o-book-open')
                    ->color('gray')
                    ->modalHeading(fn ($record): string => "Buku Besar - {$record->code} - {$record->name}")
                    ->modalWidth('6xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->modalContent(function ($record, $livewire): View {
                        $asOf = Carbon::parse(TrialBalanceReportResource::reportDate($livewire->tableFilters ?? []));

                        return view('filament.resources.general-ledger-reports.components.ledger-detail-modal', [
                            'accountCode' => $record->code,
                            'startDate' => $asOf->copy()->startOfYear()->format('Y-m-d'),
                            'endDate' => $asOf->format('Y-m-d'),
                        ]);
                    }),
            ])
            ->filters([
                Filter::make('hide_empty')
                    ->label('Sembunyikan akun tanpa saldo')
                    ->toggle()
                    ->default()
                    // Disaring dengan HAVING, sehingga harus lewat baseQuery.
                    ->baseQuery(fn ($query) => $query->havingRaw('ABS(total_debit - total_credit) >= 0.01')),

                Filter::make('as_of')
                    ->label('Per tanggal')
                    ->schema([
                        DatePicker::make('date')
                            ->label('Per tanggal')
                            ->default(now())
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                    ])
                    ->indicateUsing(fn (array $data): ?string => filled($data['date'] ?? null)
                        ? 'Per tanggal: '.Carbon::parse($data['date'])->format('d/m/Y')
                        : null),
            ])
            ->contentFooter(fn ($livewire): View => view('filament.resources.trial-balance-reports.components.trial-balance-footer', [
                'totals' => TrialBalanceReportResource::totals($livewire->getFilteredTableQuery()->get()),
            ]))
            ->paginated(false)
            ->defaultSort('code')
            ->emptyStateHeading('Tidak ada saldo pada tanggal ini')
            ->emptyStateDescription('Belum ada jurnal yang diposting sampai tanggal yang dipilih.');
    }
}
