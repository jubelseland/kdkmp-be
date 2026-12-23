<?php

namespace App\Filament\Resources\TrialBalanceReports;

use App\Filament\Resources\TrialBalanceReports\Pages\ListTrialBalanceReports;
use App\Filament\Resources\TrialBalanceReports\Tables\TrialBalanceReportsTable;
use App\Models\ChartOfAccount;
use App\Models\User;
use App\Support\SafePermission;
use BackedEnum;
use Carbon\Carbon;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class TrialBalanceReportResource extends Resource
{
    protected static ?string $model = ChartOfAccount::class;

    protected static bool $isScopedToTenant = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?string $navigationLabel = 'Neraca Saldo';

    protected static ?string $pluralModelLabel = 'Neraca Saldo';

    protected static string|UnitEnum|null $navigationGroup = 'Laporan Keuangan';

    protected static ?int $navigationSort = 4;

    /** @var array<string, string> */
    public const ACCOUNT_TYPES = [
        'asset' => 'Aset',
        'liability' => 'Liabilitas',
        'equity' => 'Ekuitas',
        'revenue' => 'Pendapatan',
        'expense' => 'Beban',
    ];

    /**
     * Tanggal laporan dari filter halaman; bawaannya hari ini.
     *
     * @param  array<string, mixed>  $filters
     */
    public static function reportDate(array $filters): string
    {
        $value = $filters['as_of']['date'] ?? null;

        try {
            return filled($value) ? Carbon::parse($value)->format('Y-m-d') : Carbon::now()->format('Y-m-d');
        } catch (\Exception) {
            return Carbon::now()->format('Y-m-d');
        }
    }

    /**
     * Saldo bersih akun ditempatkan di kolom debit atau kredit.
     *
     * @return array{debit: float, credit: float}
     */
    public static function columns(object $record): array
    {
        $net = (float) $record->total_debit - (float) $record->total_credit;

        return [
            'debit' => $net >= 0.01 ? $net : 0.0,
            'credit' => $net <= -0.01 ? abs($net) : 0.0,
        ];
    }

    public static function amountText(float $amount): string
    {
        return abs($amount) < 0.01 ? '-' : 'Rp '.number_format($amount, 0, ',', '.');
    }

    /**
     * @param  iterable<int, object>  $records
     * @return array{debit: float, credit: float}
     */
    public static function totals(iterable $records): array
    {
        $totals = ['debit' => 0.0, 'credit' => 0.0];

        foreach ($records as $record) {
            $columns = self::columns($record);
            $totals['debit'] += $columns['debit'];
            $totals['credit'] += $columns['credit'];
        }

        return $totals;
    }

    public static function table(Table $table): Table
    {
        return TrialBalanceReportsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTrialBalanceReports::route('/'),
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
            'ViewAny:TrialBalanceReport',
            'view_any:_trial_balance_report',
        ]);
    }
}
