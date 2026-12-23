<?php

namespace App\Filament\Resources\ShuPeriods\Tables;

use App\Filament\Resources\ShuPeriods\Actions\MigrationContributionActions;
use App\Models\Member;
use App\Models\ShuPeriod;
use App\Services\ShuCalculationService;
use App\Services\ShuDistributionService;
use App\Services\ShuJournalService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class ShuPeriodsTable
{
    private static function previewContent(ShuPeriod $period): View
    {
        $view = 'filament.resources.shu-periods.components.distribution-preview';

        try {
            $preview = app(ShuDistributionService::class)->preview($period);
        } catch (\Exception $exception) {
            return view($view, ['error' => $exception->getMessage()]);
        }

        return view($view, [
            'error' => null,
            'preview' => $preview,
            'members' => Member::whereKey(array_keys($preview['members']))
                ->orderBy('full_name')
                ->get(['id', 'full_name', 'member_number']),
        ]);
    }

    private static function viewAllocationAction(string $name): Action
    {
        return Action::make($name)
            ->label('Lihat Alokasi')
            ->icon('heroicon-o-chart-pie')
            ->color('gray')
            ->modalHeading(fn (ShuPeriod $record) => "Alokasi SHU {$record->period_year}")
            ->modalWidth('6xl')
            ->modalContent(fn (ShuPeriod $record) => view('filament.resources.shu-periods.components.allocation-summary', [
                'record' => $record,
                'allocations' => $record->allocations()->orderBy('order')->get(),
            ]))
            ->modalSubmitAction(false);
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('period_year', 'desc')
            ->columns([
                TextColumn::make('period_year')
                    ->label('Tahun')
                    ->badge()
                    ->sortable()
                    ->searchable(),
                TextColumn::make('period_start_date')
                    ->label('Mulai')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('period_end_date')
                    ->label('Akhir')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('total_revenue')
                    ->label('Pendapatan')
                    ->money('IDR', decimalPlaces: 0)
                    ->summarize(Sum::make()->money('IDR', decimalPlaces: 0))
                    ->sortable(),
                TextColumn::make('total_cogs')
                    ->label('HPP')
                    ->money('IDR', decimalPlaces: 0)
                    ->summarize(Sum::make()->money('IDR', decimalPlaces: 0))
                    ->sortable(),
                TextColumn::make('total_expense')
                    ->label('Beban')
                    ->money('IDR', decimalPlaces: 0)
                    ->summarize(Sum::make()->money('IDR', decimalPlaces: 0))
                    ->sortable(),
                TextColumn::make('shu_before_tax')
                    ->label('SHU Sebelum Pajak')
                    ->money('IDR', decimalPlaces: 0)
                    ->summarize(Sum::make()->money('IDR', decimalPlaces: 0))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('tax_amount')
                    ->label('Pajak (0,5%)')
                    ->money('IDR', decimalPlaces: 0)
                    ->summarize(Sum::make()->money('IDR', decimalPlaces: 0))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('shu_amount')
                    ->label('SHU Setelah Pajak')
                    ->money('IDR', decimalPlaces: 0)
                    ->summarize(Sum::make()->money('IDR', decimalPlaces: 0))
                    ->sortable()
                    ->color(fn ($record) => $record->shu_amount < 0 ? 'danger' : 'success'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn ($state) => match ($state) {
                        'draft' => 'gray',
                        'calculated' => 'info',
                        'distributed' => 'success',
                        'closed' => 'primary',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn ($state) => ucwords(str_replace('_', ' ', $state)))
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'draft' => 'Draft',
                        'calculated' => 'Calculated',
                        'distributed' => 'Distributed',
                        'closed' => 'Closed',
                    ]),
                TrashedFilter::make(),
            ])
            ->recordActions([
                Action::make('calculate-shu')
                    ->label('Hitung SHU')
                    ->button()
                    ->icon('heroicon-o-calculator')
                    ->requiresConfirmation()
                    ->visible(fn (ShuPeriod $record) => $record->status === 'draft')
                    ->action(function (ShuPeriod $record) {
                        try {
                            app(ShuCalculationService::class)->recalculateShu($record, Auth::id());

                            Notification::make()
                                ->title('SHU berhasil dihitung')
                                ->body("Periode {$record->period_year} telah diperbarui.")
                                ->success()
                                ->send();
                        } catch (\Throwable $th) {
                            Log::error('Failed to calculate SHU', [
                                'period_id' => $record->id,
                                'message' => $th->getMessage(),
                            ]);

                            Notification::make()
                                ->title('Gagal menghitung SHU')
                                ->body($th->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                Action::make('preview-shu')
                    ->label('Pratinjau Pembagian')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalHeading(fn (ShuPeriod $record) => "Pratinjau Pembagian SHU {$record->period_year}")
                    ->modalWidth('6xl')
                    ->visible(fn (ShuPeriod $record) => $record->status === 'calculated')
                    ->modalContent(fn (ShuPeriod $record) => self::previewContent($record))
                    ->modalSubmitAction(false),
                Action::make('distribute-shu')
                    ->label('Bagikan SHU')
                    ->button()
                    ->icon('heroicon-o-gift')
                    ->modalHeading('Bagikan SHU dan Buat Jurnal')
                    ->modalDescription('Aksi ini akan membagikan SHU ke anggota dan membuat jurnal pembagian SHU secara otomatis.')
                    ->schema([
                        DatePicker::make('rat_date')
                            ->label('Tanggal RAT')
                            ->helperText('Jurnal pembagian SHU dibukukan pada tanggal ini.')
                            ->default(fn (ShuPeriod $record) => $record->rat_date ?? now())
                            ->required()
                            ->native(false),
                    ])
                    ->visible(fn (ShuPeriod $record) => $record->status === 'calculated')
                    ->action(function (ShuPeriod $record, array $data) {
                        try {
                            // 1. Bagikan SHU ke anggota
                            $record->update(['rat_date' => $data['rat_date']]);

                            $result = app(ShuDistributionService::class)->distributeShu($record, Auth::id());

                            // 2. Refresh record untuk mendapatkan status terbaru
                            $record->refresh();

                            // 3. Buat jurnal pembagian SHU
                            $journal = null;
                            $journalError = null;
                            try {
                                $journal = app(ShuJournalService::class)->createDistributionJournal($record, Auth::id());
                            } catch (\Throwable $journalTh) {
                                $journalError = $journalTh->getMessage();
                                Log::error('Failed to create SHU journal after distribution', [
                                    'period_id' => $record->id,
                                    'message' => $journalError,
                                ]);
                            }

                            // 4. Notifikasi hasil
                            if ($journal) {
                                Notification::make()
                                    ->title('SHU berhasil dibagikan dan jurnal dibuat')
                                    ->body("Distribusi ke {$result['distributed']} anggota berhasil. Jurnal {$journal->journal_number} telah dibuat.")
                                    ->success()
                                    ->send();
                            } else {
                                Notification::make()
                                    ->title('SHU berhasil dibagikan, tetapi jurnal gagal dibuat')
                                    ->body("Distribusi ke {$result['distributed']} anggota berhasil. Namun, pembuatan jurnal gagal: {$journalError}")
                                    ->warning()
                                    ->send();
                            }
                        } catch (\Throwable $th) {
                            Log::error('Failed to distribute SHU', [
                                'period_id' => $record->id,
                                'message' => $th->getMessage(),
                            ]);

                            Notification::make()
                                ->title('Gagal membagikan SHU')
                                ->body($th->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                MigrationContributionActions::import(),
                self::viewAllocationAction('view-allocation')
                    ->visible(fn (ShuPeriod $record) => in_array($record->status, ['distributed', 'closed']) && $record->allocations()->exists()),
                ActionGroup::make([
                    self::viewAllocationAction('view-allocation-menu')
                        ->visible(fn (ShuPeriod $record) => $record->status === 'calculated' && $record->allocations()->exists()),
                    Action::make('recalculate-shu')
                        ->label('Hitung Ulang')
                        ->icon('heroicon-o-calculator')
                        ->requiresConfirmation()
                        ->visible(fn (ShuPeriod $record) => $record->status === 'calculated')
                        ->action(function (ShuPeriod $record) {
                            try {
                                app(ShuCalculationService::class)->recalculateShu($record, Auth::id());

                                Notification::make()
                                    ->title('SHU berhasil dihitung')
                                    ->body("Periode {$record->period_year} telah diperbarui.")
                                    ->success()
                                    ->send();
                            } catch (\Throwable $th) {
                                Log::error('Failed to calculate SHU', [
                                    'period_id' => $record->id,
                                    'message' => $th->getMessage(),
                                ]);

                                Notification::make()
                                    ->title('Gagal menghitung SHU')
                                    ->body($th->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),
                    EditAction::make(),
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
