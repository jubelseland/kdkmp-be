<?php

namespace App\Filament\Resources\TrialBalanceReports;

use App\Filament\Resources\TrialBalanceReports\Pages\ListTrialBalanceReports;
use App\Filament\Resources\TrialBalanceReports\Tables\TrialBalanceReportsTable;
use App\Models\ChartOfAccount;
use App\Models\User;
use App\Support\SafePermission;
use BackedEnum;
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
