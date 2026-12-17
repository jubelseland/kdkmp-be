<?php

namespace App\Filament\Resources\SavingObligations\Tables;

use App\Exceptions\SavingOperationException;
use App\Filament\Resources\SavingObligations\Actions\ReleaseObligationsBulkAction;
use App\Filament\Resources\SavingObligations\Actions\UnreleaseObligationsBulkAction;
use App\Models\Member;
use App\Services\SavingObligationPaymentService;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class SavingObligationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('member.full_name')
                    ->label('Anggota')
                    ->description(fn ($record): ?string => $record->member?->member_number)
                    // Nomor anggota digabung ke kolom ini agar kolom Status muat di layar.
                    ->searchable(['full_name', 'member_number'])
                    ->sortable(),

                TextColumn::make('savingType.name')
                    ->label('Jenis Simpanan')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('period_display')
                    ->label('Periode')
                    ->getStateUsing(function ($record) {
                        $months = [
                            1 => 'Jan',
                            2 => 'Feb',
                            3 => 'Mar',
                            4 => 'Apr',
                            5 => 'Mei',
                            6 => 'Jun',
                            7 => 'Jul',
                            8 => 'Agu',
                            9 => 'Sep',
                            10 => 'Okt',
                            11 => 'Nov',
                            12 => 'Des',
                        ];

                        return $months[$record->period_month].' '.$record->period_year;
                    })
                    ->sortable(['period_year', 'period_month']),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->icon(fn (string $state): ?string => match ($state) {
                        'pending' => 'heroicon-o-clock',
                        'paid' => 'heroicon-o-check-circle',
                        'overdue' => 'heroicon-o-exclamation-circle',
                        default => null,
                    })
                    ->colors([
                        'warning' => 'pending',
                        'success' => 'paid',
                        'danger' => 'overdue',
                    ])
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending' => 'Belum Dibayar',
                        'paid' => 'Lunas',
                        'overdue' => 'Terlambat',
                    }),

                IconColumn::make('is_release')
                    ->label('Ditampilkan')
                    ->boolean(),

                TextColumn::make('obligated_amount')
                    ->label('Jumlah Kewajiban')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->sortable(),

                TextColumn::make('paid_amount')
                    ->label('Sudah Dibayar')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->sortable(),

                TextColumn::make('remaining_amount')
                    ->label('Sisa')
                    ->prefix('Rp ')
                    ->formatStateUsing(fn ($state) => number_format($state, 0, ',', '.'))
                    ->sortable(),

                TextColumn::make('paid_off_date')
                    ->label('Tanggal Pembayaran')
                    ->placeholder('Belum dibayar')
                    ->date('d/m/Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'pending' => 'Belum Dibayar',
                        'paid' => 'Lunas',
                        'overdue' => 'Terlambat',
                    ])
                    ->multiple(),

                SelectFilter::make('member_id')
                    ->label('Anggota')
                    ->options(
                        Member::query()
                            ->where('membership_status', 'active')
                            ->orderBy('full_name')
                            ->pluck('full_name', 'id')
                            ->toArray()
                    )
                    ->searchable()
                    ->preload(),

                SelectFilter::make('period_year')
                    ->label('Tahun')
                    ->searchable()
                    ->options(function () {
                        $years = [];
                        $currentYear = now()->year;
                        for ($i = $currentYear - 2; $i <= $currentYear + 2; $i++) {
                            $years[$i] = $i;
                        }

                        return $years;
                    })
                    ->multiple(),

                SelectFilter::make('period_month')
                    ->label('Bulan')
                    ->searchable()
                    ->options([
                        1 => 'Januari',
                        2 => 'Februari',
                        3 => 'Maret',
                        4 => 'April',
                        5 => 'Mei',
                        6 => 'Juni',
                        7 => 'Juli',
                        8 => 'Agustus',
                        9 => 'September',
                        10 => 'Oktober',
                        11 => 'November',
                        12 => 'Desember',
                    ])
                    ->multiple(),

                Filter::make('created_at')
                    ->form([
                        DatePicker::make('created_from')
                            ->label('Dibuat dari'),
                        DatePicker::make('created_until')
                            ->label('Dibuat sampai'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['created_from'],
                                fn (Builder $query, $date): Builder => $query->whereDateFrom('created_at', $date),
                            )
                            ->when(
                                $data['created_until'],
                                fn (Builder $query, $date): Builder => $query->whereDateUntil('created_at', $date),
                            );
                    }),

                TrashedFilter::make(),
            ], layout: FiltersLayout::Modal)
            ->filtersFormWidth(Width::ThreeExtraLarge)
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ReleaseObligationsBulkAction::make(),
                    UnreleaseObligationsBulkAction::make(),

                    BulkAction::make('mark_paid')
                        ->authorize(fn (): bool => Auth::user()?->can('Update:SavingObligation') ?? false)
                        ->label('Tandai sebagai Lunas')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Tandai Kewajiban sebagai Lunas')
                        ->modalDescription('Apakah Anda yakin ingin menandai kewajiban yang dipilih sebagai lunas? Status akan diubah menjadi "lunas" dan tanggal lunas akan diset')
                        ->action(function ($records) {
                            try {
                                $result = app(SavingObligationPaymentService::class)->markPaidByAdmin(
                                    $records,
                                    Auth::id(),
                                );

                                Notification::make()
                                    ->title('Status Diperbarui')
                                    ->body($result['paid_count'].' kewajiban berhasil ditandai sebagai lunas')
                                    ->success()
                                    ->send();
                            } catch (SavingOperationException $e) {
                                Notification::make()
                                    ->title('Gagal Update Status')
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        })
                        ->deselectRecordsAfterCompletion(),

                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
