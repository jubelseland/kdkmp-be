<?php

namespace App\Filament\Resources\GeneralLedgerReports;

use App\Filament\Resources\GeneralLedgerReports\Pages\ListGeneralLedgerReports;
use App\Models\ChartOfAccount;
use App\Models\User;
use App\Support\SafePermission;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class GeneralLedgerReportResource extends Resource
{
    protected static ?string $model = ChartOfAccount::class;

    protected static bool $isScopedToTenant = false;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?string $navigationLabel = 'Buku Besar';

    protected static ?string $pluralModelLabel = 'Buku Besar';

    protected static string|UnitEnum|null $navigationGroup = 'Laporan Keuangan';

    protected static ?int $navigationSort = 3;

    public static function table(Table $table): Table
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
                TextColumn::make('total_debit')
                    ->label('Total Debit')
                    ->money('IDR', decimalPlaces: 0)
                    ->alignEnd()
                    ->placeholder('-')
                    ->description(function ($record) {
                        $beginningDebit = $record->beginning_debit ?? 0;
                        $periodDebit = $record->period_debit ?? 0;
                        if ($beginningDebit > 0 || $periodDebit > 0) {
                            return 'Awal: '.number_format($beginningDebit, 0, ',', '.').' | Periode: '.number_format($periodDebit, 0, ',', '.');
                        }

                        return null;
                    }),
                TextColumn::make('total_credit')
                    ->label('Total Kredit')
                    ->money('IDR', decimalPlaces: 0)
                    ->alignEnd()
                    ->placeholder('-')
                    ->description(function ($record) {
                        $beginningCredit = $record->beginning_credit ?? 0;
                        $periodCredit = $record->period_credit ?? 0;
                        if ($beginningCredit > 0 || $periodCredit > 0) {
                            return 'Awal: '.number_format($beginningCredit, 0, ',', '.').' | Periode: '.number_format($periodCredit, 0, ',', '.');
                        }

                        return null;
                    }),
                TextColumn::make('balance')
                    ->label('Saldo')
                    ->money('IDR', decimalPlaces: 0)
                    ->alignEnd()
                    ->state(function ($record) {
                        // Total sudah include saldo awal (beginning + period)
                        $debit = $record->total_debit ?? 0;
                        $credit = $record->total_credit ?? 0;
                        $balance = $record->normal_balance === 'debit' ? $debit - $credit : $credit - $debit;

                        return $balance;
                    })
                    ->color(fn ($state): string => $state < 0 ? 'danger' : ($state > 0 ? 'success' : 'gray'))
                    ->description(function ($record) {
                        $beginningDebit = $record->beginning_debit ?? 0;
                        $beginningCredit = $record->beginning_credit ?? 0;
                        $beginningBalance = $record->normal_balance === 'debit'
                            ? $beginningDebit - $beginningCredit
                            : $beginningCredit - $beginningDebit;

                        if (abs($beginningBalance) > 0.01) {
                            $side = $beginningBalance >= 0 ? 'Debit' : 'Kredit';

                            return 'Saldo Awal: '.$side.' '.number_format(abs($beginningBalance), 0, ',', '.');
                        }

                        return null;
                    }),
            ])
            ->actions([
                Action::make('view_detail')
                    ->label('Riwayat')
                    ->icon('heroicon-o-eye')
                    ->color('info')
                    ->modalHeading(fn ($record) => "Buku Besar Detail - {$record->code} - {$record->name}")
                    ->modalWidth('6xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->modalContent(function ($record, $livewire) {
                        // Get date range from parent component's table filters
                        $startDate = Carbon::now()->startOfMonth()->format('Y-m-d');
                        $endDate = Carbon::now()->format('Y-m-d');

                        // Access tableFilters from parent component (ListGeneralLedgerReports)
                        // $livewire should be the page component instance
                        if ($livewire && property_exists($livewire, 'tableFilters')) {
                            $filters = $livewire->tableFilters ?? [];
                            if (isset($filters['date_range']['start_date'])) {
                                try {
                                    $startDate = Carbon::parse($filters['date_range']['start_date'])->format('Y-m-d');
                                } catch (\Exception $e) {
                                    // Use default
                                }
                            }
                            if (isset($filters['date_range']['end_date'])) {
                                try {
                                    $endDate = Carbon::parse($filters['date_range']['end_date'])->format('Y-m-d');
                                } catch (\Exception $e) {
                                    // Use default
                                }
                            }
                        }

                        // Use Livewire component
                        return view('filament.resources.general-ledger-reports.components.ledger-detail-modal', [
                            'accountCode' => $record->code,
                            'startDate' => $startDate,
                            'endDate' => $endDate,
                        ]);
                    }),
            ])
            ->filters([
                Filter::make('date_range')
                    ->form([
                        DatePicker::make('start_date')
                            ->label('Tanggal Mulai')
                            ->default(Carbon::now()->startOfMonth()),
                        DatePicker::make('end_date')
                            ->label('Tanggal Akhir')
                            ->default(Carbon::now()),
                    ])
                    ->indicateUsing(function (array $data): ?string {
                        if (! $data['start_date'] && ! $data['end_date']) {
                            return null;
                        }

                        $start = $data['start_date'] ? Carbon::parse($data['start_date'])->format('d/m/Y') : '-';
                        $end = $data['end_date'] ? Carbon::parse($data['end_date'])->format('d/m/Y') : '-';

                        return "Periode: {$start} - {$end}";
                    })
                    ->columnSpan(2),

                SelectFilter::make('account_type')
                    ->label('Tipe Akun')
                    ->options([
                        'asset' => 'Aset',
                        'liability' => 'Liabilitas',
                        'equity' => 'Ekuitas',
                        'revenue' => 'Pendapatan',
                        'expense' => 'Beban',
                    ])
                    ->query(function ($query, array $data) {
                        if (! empty($data['value'])) {
                            $query->where('chart_of_accounts.account_type', $data['value']);
                        }
                    }),

                SelectFilter::make('category')
                    ->label('Kategori')
                    ->options(function () {
                        $cooperativeId = Filament::getTenant()?->id;

                        return ChartOfAccount::query()
                            ->when($cooperativeId, fn ($q) => $q->forCooperative($cooperativeId))
                            ->where('is_active', true)
                            ->whereNotNull('category')
                            ->distinct()
                            ->pluck('category', 'category')
                            ->toArray();
                    })
                    ->searchable()
                    ->query(function ($query, array $data) {
                        if (! empty($data['value'])) {
                            $query->where('chart_of_accounts.category', $data['value']);
                        }
                    }),
            ])
            ->filtersFormColumns(2)
            ->paginated(false)
            ->defaultSort('code');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGeneralLedgerReports::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canViewAny(): bool
    {
        /** @var User|null $user */
        $user = Auth::user();

        if (! $user) {
            return false;
        }

        // Super admin selalu bisa akses
        if (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
            return true;
        }

        return SafePermission::userCanAny($user, [
            'ViewAny:GeneralLedgerReport',
            'view_any:_general_ledger_report',
        ]);
    }
}
