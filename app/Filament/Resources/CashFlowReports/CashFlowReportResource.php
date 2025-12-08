<?php

namespace App\Filament\Resources\CashFlowReports;

use App\Filament\Resources\CashFlowReports\Pages\ListCashFlowReports;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class CashFlowReportResource extends Resource
{
    protected static ?string $model = null;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Laporan Arus Kas';

    protected static ?string $pluralModelLabel = 'Laporan Arus Kas';

    protected static string | UnitEnum | null $navigationGroup = 'Laporan Keuangan';

    protected static ?int $navigationSort = 8;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('category')
                    ->label('Kategori')
                    ->badge()
                    ->formatStateUsing(fn(string $state): string => match ($state) {
                        'cash_equivalent' => 'Kas / Setara Kas',
                        'operating' => 'Operasi',
                        'investing' => 'Investasi',
                        'financing' => 'Pendanaan',
                        default => ucwords(str_replace('_', ' ', $state)),
                    })
                    ->color(fn(string $state): string => match ($state) {
                        'cash_equivalent' => 'primary',
                        'operating' => 'info',
                        'investing' => 'warning',
                        'financing' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('account_name')
                    ->label('Nama Akun')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('cash_amount')
                    ->label('Jumlah')
                    ->money('IDR', decimalPlaces: 0)
                    ->alignEnd()
                    ->color(fn($state): string => $state < 0 ? 'danger' : 'success')
                    ->summarize([
                        Sum::make()
                            ->money('IDR', decimalPlaces: 0)
                            ->label('Total'),
                    ]),
            ])
            ->defaultGroup('category')
            ->groups([
                Group::make('category')
                    ->label('Kategori')
                    ->collapsible()
                    ->titlePrefixedWithLabel(false),
            ])
            ->filters([
                Filter::make('date_range')
                    ->form([
                        DatePicker::make('start_date')
                            ->label('Tanggal Mulai')
                            ->default(Carbon::now()->startOfMonth())
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                        DatePicker::make('end_date')
                            ->label('Tanggal Akhir')
                            ->default(Carbon::now())
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                    ])
                    ->indicateUsing(function (array $data): ?string {
                        if (!$data['start_date'] && !$data['end_date']) {
                            return null;
                        }

                        $start = $data['start_date'] ? Carbon::parse($data['start_date'])->format('d/m/Y') : '-';
                        $end = $data['end_date'] ? Carbon::parse($data['end_date'])->format('d/m/Y') : '-';

                        return "Periode: {$start} - {$end}";
                    })
                    ->columnSpan(2),
            ])
            ->filtersFormColumns(2)
            ->defaultSort(null)
            ->paginated(false);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCashFlowReports::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canViewAny(): bool
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();

        if (!$user) {
            return false;
        }

        // Super admin selalu bisa akses
        if (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
            return true;
        }

        // Cek custom permission untuk CashFlowReport
        // Shield menyimpan custom permission sebagai snake_case di database
        // Cek beberapa kemungkinan format untuk kompatibilitas
        return $user->can('view_any:_cash_flow_report')
            || $user->can('ViewAny:CashFlowReport')
            || $user->hasPermissionTo('view_any:_cash_flow_report');
    }
}
