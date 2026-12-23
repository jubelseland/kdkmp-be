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
use Illuminate\Contracts\View\View;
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
                TextColumn::make('opening')
                    ->label('Saldo Awal')
                    ->alignEnd()
                    ->state(fn ($record): string => self::balanceText((float) $record->beginning_debit, (float) $record->beginning_credit)),
                TextColumn::make('period_debit')
                    ->label('Debit Periode')
                    ->alignEnd()
                    ->formatStateUsing(fn ($state): string => self::amountText((float) $state)),
                TextColumn::make('period_credit')
                    ->label('Kredit Periode')
                    ->alignEnd()
                    ->formatStateUsing(fn ($state): string => self::amountText((float) $state)),
                TextColumn::make('closing')
                    ->label('Saldo Akhir')
                    ->alignEnd()
                    ->weight('bold')
                    ->state(fn ($record): string => self::balanceText((float) $record->total_debit, (float) $record->total_credit)),
            ])
            ->actions([
                Action::make('view_detail')
                    ->label('Riwayat')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalHeading(fn ($record) => "Buku Besar Detail - {$record->code} - {$record->name}")
                    ->modalWidth('6xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->modalContent(function ($record, $livewire) {
                        $period = self::periodFromFilters($livewire->tableFilters ?? []);
                        $startDate = $period['start'];
                        $endDate = $period['end'];

                        // Use Livewire component
                        return view('filament.resources.general-ledger-reports.components.ledger-detail-modal', [
                            'accountCode' => $record->code,
                            'startDate' => $startDate,
                            'endDate' => $endDate,
                        ]);
                    }),
            ])
            ->filters([
                Filter::make('hide_empty')
                    ->label('Sembunyikan akun tanpa transaksi')
                    ->toggle()
                    ->default()
                    // Filter biasa dibungkus kondisi WHERE, sedangkan akun tanpa transaksi disaring dengan HAVING.
                    ->baseQuery(fn ($query) => $query->havingRaw('(total_debit + total_credit) > 0')),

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
            ->contentFooter(fn ($livewire): View => view('filament.resources.general-ledger-reports.components.ledger-footer', [
                'totals' => self::totals($livewire->getFilteredTableQuery()->get()),
            ]))
            ->paginated(false)
            ->defaultSort('code');
    }

    /**
     * Rentang tanggal yang dipilih di filter halaman; bawaannya awal bulan sampai hari ini.
     *
     * @param  array<string, mixed>  $filters
     * @return array{start: string, end: string}
     */
    public static function periodFromFilters(array $filters): array
    {
        $parse = function (mixed $value, Carbon $default): string {
            try {
                return filled($value) ? Carbon::parse($value)->format('Y-m-d') : $default->format('Y-m-d');
            } catch (\Exception) {
                return $default->format('Y-m-d');
            }
        };

        return [
            'start' => $parse($filters['date_range']['start_date'] ?? null, Carbon::now()->startOfMonth()),
            'end' => $parse($filters['date_range']['end_date'] ?? null, Carbon::now()),
        ];
    }

    /** Nilai bersih debit dikurangi kredit, ditulis dengan sisinya (D atau K). */
    public static function balanceText(float $debit, float $credit): string
    {
        $net = round($debit - $credit, 2);

        return abs($net) < 0.01 ? '-' : 'Rp '.number_format(abs($net), 0, ',', '.').' '.($net > 0 ? 'D' : 'K');
    }

    public static function amountText(float $amount): string
    {
        return abs($amount) < 0.01 ? '-' : 'Rp '.number_format($amount, 0, ',', '.');
    }

    /**
     * @param  iterable<int, ChartOfAccount>  $records
     * @return array{period_debit: float, period_credit: float, closing_net: float}
     */
    public static function totals(iterable $records): array
    {
        $totals = ['period_debit' => 0.0, 'period_credit' => 0.0, 'closing_net' => 0.0];

        foreach ($records as $record) {
            $totals['period_debit'] += (float) $record->period_debit;
            $totals['period_credit'] += (float) $record->period_credit;
            $totals['closing_net'] += (float) $record->total_debit - (float) $record->total_credit;
        }

        return $totals;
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
