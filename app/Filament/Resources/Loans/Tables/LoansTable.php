<?php

namespace App\Filament\Resources\Loans\Tables;

use App\Filament\Resources\Loans\Actions\ApproveLoanAction;
use App\Filament\Resources\Loans\Actions\CompleteLoanAction;
use App\Filament\Resources\Loans\Actions\DisburseLoanAction;
use App\Filament\Resources\Loans\Actions\RejectLoanAction;
use App\Models\LoanType;
use App\Support\CurrencyInputHelper;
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
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LoansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('loan_number')
                    ->label('ID Pinjaman')
                    ->sortable()
                    ->searchable(),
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
                    ->searchable()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),
                TextColumn::make('interest_rate')
                    ->label('Bunga Per Bulan')
                    ->sortable()
                    ->suffix('%')
                    ->searchable()
                    ->formatStateUsing(fn ($state) => CurrencyInputHelper::formatPercent($state)),
                TextColumn::make('admin_fee')
                    ->label('Biaya Administrasi')
                    ->sortable()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),
                TextColumn::make('provision_fee')
                    ->label('Biaya Provisi')
                    ->sortable()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),
                TextColumn::make('other_fee')
                    ->label('Biaya Lain-Lain')
                    ->sortable()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),
                TextColumn::make('total_loan_amount')
                    ->label('Total Pinjaman')
                    ->sortable()
                    ->searchable()
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.')),
                TextColumn::make('term_months')
                    ->label('Tenor')
                    ->suffix(' Bulan')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'pending' => 'warning',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        'active' => 'info',
                        'completed' => 'success',
                        default => 'gray',
                    })
                    ->icon(fn (string $state): string => match ($state) {
                        'pending' => 'heroicon-o-clock',
                        'approved' => 'heroicon-o-check-circle',
                        'rejected' => 'heroicon-o-x-circle',
                        'active' => 'heroicon-o-banknotes',
                        'completed' => 'heroicon-o-check-circle',
                        default => 'heroicon-o-question-mark-circle',
                    })
                    ->sortable()
                    ->searchable()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Pending',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                        'active' => 'Berjalan',
                        'completed' => 'Selesai',
                        default => $state,
                    }),
                TextColumn::make('application_date')
                    ->label('Tanggal Pengajuan')
                    ->placeholder('Belum diterima')
                    ->date('d M Y')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('approval_date')
                    ->label('Tanggal Disetujui')
                    ->placeholder('Belum disetujui')
                    ->date('d M Y')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('disbursement_date')
                    ->label('Tanggal Pencairan')
                    ->placeholder('Belum dicairkan')
                    ->date('d M Y')
                    ->sortable()
                    ->searchable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                // Filter Status Pinjaman
                SelectFilter::make('status')
                    ->label('Status Pinjaman')
                    ->searchable()
                    ->options([
                        'pending' => 'Pending',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                        'active' => 'Berjalan',
                        'completed' => 'Selesai',
                    ])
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

                // Filter Tenor
                SelectFilter::make('term_months')
                    ->label('Tenor (Bulan)')
                    ->searchable()
                    ->options([
                        1 => '1 Bulan',
                        3 => '3 Bulan',
                        6 => '6 Bulan',
                        12 => '12 Bulan',
                        24 => '24 Bulan',
                        36 => '36 Bulan',
                    ])
                    ->placeholder('Semua Tenor')
                    ->multiple(),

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
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
