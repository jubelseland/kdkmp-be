<?php

namespace App\Filament\Resources\Loans\Tables;

use App\Filament\Resources\Loans\Actions\ApproveLoanAction;
use App\Filament\Resources\Loans\Actions\CompleteLoanAction;
use App\Filament\Resources\Loans\Actions\DisburseLoanAction;
use App\Filament\Resources\Loans\Actions\RejectLoanAction;
use App\Models\Loan;
use App\Models\LoanType;
use App\Support\CurrencyInputHelper;
use App\Support\LoanStatusPresenter;
use App\Support\LockedRecordsBulkDelete;
use Carbon\Carbon;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class LoansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withMin(
                ['loanSchedules as oldest_overdue_due_date' => fn (Builder $schedules) => $schedules
                    ->where('status', '!=', 'paid')
                    ->whereDateBefore('due_date', now()->toDateString())],
                'due_date',
            ))
            ->columns([
                TextColumn::make('loan_number')
                    ->label('ID Pinjaman')
                    ->sortable()
                    ->searchable()
                    ->copyable(),
                TextColumn::make('member.full_name')
                    ->label('Anggota')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('loanType.name')
                    ->label('Jenis Pinjaman')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('amount')
                    ->label('Jumlah Pinjaman')
                    ->sortable()
                    ->alignEnd()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 0, ',', '.'))
                    ->weight('bold'),
                TextColumn::make('requested_amount')
                    ->label('Jumlah Diajukan')
                    ->alignEnd()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 0, ',', '.'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('term_months')
                    ->label('Tenor')
                    ->suffix(' Bulan')
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => LoanStatusPresenter::color($state))
                    ->icon(fn (string $state): string => LoanStatusPresenter::icon($state))
                    ->formatStateUsing(fn (string $state): string => LoanStatusPresenter::label($state))
                    ->sortable(),
                TextColumn::make('overdue_days')
                    ->label('Terlambat')
                    ->state(fn ($record): ?int => $record->oldest_overdue_due_date === null
                        ? null
                        : (int) Carbon::parse($record->oldest_overdue_due_date)->diffInDays(now()->startOfDay(), true))
                    ->placeholder('-')
                    ->suffix(' hari')
                    ->badge()
                    ->color('danger')
                    ->tooltip('Lama angsuran tertua yang belum dibayar melewati jatuh tempo'),
                TextColumn::make('application_date')
                    ->label('Tanggal Pengajuan')
                    ->placeholder('Belum diterima')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('interest_rate')
                    ->label('Bunga Per Bulan')
                    ->sortable()
                    ->alignEnd()
                    ->suffix('%')
                    ->formatStateUsing(fn ($state) => CurrencyInputHelper::formatPercent($state))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('total_loan_amount')
                    ->label('Total Pinjaman')
                    ->sortable()
                    ->alignEnd()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 0, ',', '.'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('admin_fee')
                    ->label('Biaya Administrasi')
                    ->sortable()
                    ->alignEnd()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 0, ',', '.'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('provision_fee')
                    ->label('Biaya Provisi')
                    ->sortable()
                    ->alignEnd()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 0, ',', '.'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('other_fee')
                    ->label('Biaya Lain-Lain')
                    ->sortable()
                    ->alignEnd()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format((float) $state, 0, ',', '.'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('approval_date')
                    ->label('Tanggal Disetujui')
                    ->placeholder('Belum disetujui')
                    ->date('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('disbursement_date')
                    ->label('Tanggal Pencairan')
                    ->placeholder('Belum dicairkan')
                    ->date('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->groups([
                Group::make('loanType.name')
                    ->label('Jenis Pinjaman')
                    ->collapsible(),
                Group::make('application_month')
                    ->label('Bulan Pengajuan')
                    ->getKeyFromRecordUsing(fn (Loan $record): string => ($record->application_date ?? $record->created_at)?->format('Y-m') ?? '-')
                    ->getTitleFromRecordUsing(fn (Loan $record): string => ($record->application_date ?? $record->created_at)?->translatedFormat('F Y') ?? '-')
                    ->orderQueryUsing(fn (Builder $query, string $direction): Builder => $query->orderBy('application_date', $direction))
                    ->scopeQueryByKeyUsing(fn (Builder $query, string $key): Builder => $query->whereRaw("DATE_FORMAT(COALESCE(application_date, created_at), '%Y-%m') = ?", [$key]))
                    ->groupQueryUsing(fn (\Illuminate\Database\Query\Builder $query): \Illuminate\Database\Query\Builder => $query->groupBy(DB::raw("DATE_FORMAT(COALESCE(application_date, created_at), '%Y-%m')")))
                    ->collapsible(),
            ])
            ->filters([
                // Filter Status Pinjaman
                SelectFilter::make('status')
                    ->label('Status Pinjaman')
                    ->searchable()
                    ->options(LoanStatusPresenter::options())
                    ->placeholder('Semua Status')
                    ->multiple(),

                // Filter Jenis Pinjaman
                SelectFilter::make('loan_type_id')
                    ->label('Jenis Pinjaman')
                    ->searchable()
                    ->options(fn () => LoanType::query()->orderBy('name')->pluck('name', 'id'))
                    ->placeholder('Semua Jenis')
                    ->multiple(),

                // Filter Rentang Tanggal Pengajuan
                Filter::make('application_date_range')
                    ->form([
                        DatePicker::make('application_from')
                            ->label('Tanggal Pengajuan Dari'),
                        DatePicker::make('application_to')
                            ->label('Tanggal Pengajuan Sampai'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['application_from'],
                                fn (Builder $query, $date): Builder => $query->whereDateFrom('application_date', $date),
                            )
                            ->when(
                                $data['application_to'],
                                fn (Builder $query, $date): Builder => $query->whereDateUntil('application_date', $date),
                            );
                    }),

                // Filter Tenor (dari data)
                SelectFilter::make('term_months')
                    ->label('Tenor (Bulan)')
                    ->searchable()
                    ->options(fn (): array => Loan::query()->distinct()->orderBy('term_months')->pluck('term_months')
                        ->mapWithKeys(fn ($months): array => [$months => $months.' Bulan'])
                        ->all())
                    ->placeholder('Semua Tenor')
                    ->multiple(),

                Filter::make('overdue')
                    ->label('Hanya yang menunggak')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereHas('loanSchedules', fn (Builder $schedules) => $schedules
                        ->where('status', '!=', 'paid')
                        ->whereDateBefore('due_date', now()->toDateString()))),

                TrashedFilter::make(),
            ], layout: FiltersLayout::Modal)
            ->filtersFormWidth(Width::ThreeExtraLarge)
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    ApproveLoanAction::make(),
                    RejectLoanAction::make(),
                    DisburseLoanAction::make(),
                    CompleteLoanAction::make(),
                    EditAction::make()
                        ->visible(fn (Model $record): bool => $record->status === 'pending'),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->using(LockedRecordsBulkDelete::using()),
                    ForceDeleteBulkAction::make()->using(LockedRecordsBulkDelete::using(force: true)),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
