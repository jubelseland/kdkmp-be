<?php

namespace App\Filament\Pages\MemberCredit;

use App\Exports\MemberCreditSheetExport;
use App\Filament\Clusters\PiutangAnggota\PiutangAnggotaCluster;
use App\Filament\Resources\MemberReceivables\MemberReceivableResource;
use App\Filament\Support\RowActions;
use App\Models\Member;
use App\Models\User;
use App\Services\MemberCreditService;
use App\Support\SafePermission;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Laporan umur piutang: sisa tagihan per anggota, dikelompokkan belum jatuh tempo, 1–30, 31–60,
 * dan lebih dari 60 hari lewat jatuh tempo.
 */
class ReceivableAgingReport extends Page implements HasTable
{
    use InteractsWithTable;

    /** Kolom umur: alias => [label, hari terlambat minimum, hari terlambat maksimum]. */
    public const BUCKETS = [
        'not_due' => ['Belum jatuh tempo', null, 0],
        'overdue_1_30' => ['1–30 hari', 1, 30],
        'overdue_31_60' => ['31–60 hari', 31, 60],
        'overdue_60_plus' => ['> 60 hari', 61, null],
    ];

    protected static ?string $cluster = PiutangAnggotaCluster::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $slug = 'umur-piutang';

    protected static ?string $navigationLabel = 'Umur Piutang';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.member-credit.table-page';

    protected static ?string $title = 'Umur Piutang Anggota';

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && SafePermission::userCanAny($user, [MemberCreditService::PERMISSION_VIEW_REPORT]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Ekspor Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->action(fn () => Excel::download(
                    new MemberCreditSheetExport(
                        'Umur Piutang',
                        ['Anggota', 'No. anggota', ...array_column(self::BUCKETS, 0), 'Total'],
                        $this->getFilteredSortedTableQuery()->get()->map(fn (Member $member): array => [
                            $member->full_name,
                            $member->member_number,
                            ...array_map(fn (string $alias): float => (float) $member->{$alias}, array_keys(self::BUCKETS)),
                            (float) $member->total_outstanding,
                        ])->all(),
                    ),
                    'Umur_Piutang_Anggota_'.now()->format('Y-m-d_His').'.xlsx',
                )),
        ];
    }

    public static function agingQuery(?int $cooperativeId): Builder
    {
        $query = Member::query()
            ->where('cooperative_id', $cooperativeId)
            ->whereHas('receivables', fn (Builder $query) => $query->open())
            ->withSum(['receivables as total_outstanding' => fn (Builder $query) => $query->open()], 'outstanding_amount');

        foreach (self::BUCKETS as $alias => [, $minDays, $maxDays]) {
            $query->withSum(["receivables as {$alias}" => fn (Builder $query) => $query->open()
                // Hari terlambat = hari ini - jatuh tempo.
                ->when($minDays !== null, fn (Builder $query) => $query->whereDateUntil('due_date', today()->subDays($minDays)))
                ->when($maxDays !== null, fn (Builder $query) => $query->whereDateFrom('due_date', today()->subDays($maxDays)))], 'outstanding_amount');
        }

        return $query;
    }

    public function table(Table $table): Table
    {
        $columns = [
            TextColumn::make('full_name')
                ->label('Anggota')
                ->description(fn (Member $record): string => (string) $record->member_number)
                ->searchable(['full_name', 'member_number'])
                ->sortable(),
        ];

        foreach (self::BUCKETS as $alias => [$label]) {
            $columns[] = TextColumn::make($alias)
                ->label($label)
                ->money('IDR', decimalPlaces: 0)
                ->default(0)
                ->alignEnd()
                ->color($alias === 'not_due' ? null : 'danger')
                ->summarize(Sum::make()->money('IDR', decimalPlaces: 0)->label(''))
                ->sortable();
        }

        $columns[] = TextColumn::make('total_outstanding')
            ->label('Total')
            ->money('IDR', decimalPlaces: 0)
            ->weight('bold')
            ->alignEnd()
            ->summarize(Sum::make()->money('IDR', decimalPlaces: 0)->label(''))
            ->sortable();

        return $table
            ->query(fn (): Builder => self::agingQuery(Filament::getTenant()?->getKey()))
            ->defaultSort('total_outstanding', 'desc')
            ->columns($columns)
            ->filters([
                SelectFilter::make('bucket')
                    ->label('Umur')
                    ->options([
                        'overdue' => 'Ada yang lewat jatuh tempo',
                        'overdue_60_plus' => 'Ada yang lewat > 60 hari',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'overdue' => $query->whereHas('receivables', fn (Builder $query) => $query->overdue()),
                        'overdue_60_plus' => $query->whereHas('receivables', fn (Builder $query) => $query->open()->whereDateUntil('due_date', today()->subDays(61))),
                        default => $query,
                    }),
            ])
            ->recordActions([
                ...RowActions::make([
                    fn (): Action => Action::make('card')
                        ->label('Kartu piutang')
                        ->icon('heroicon-o-identification')
                        ->url(fn (Member $record): string => MemberReceivableResource::getUrl('card', ['member' => $record->id])),
                ]),
            ])
            // Baris membuka kartu piutang anggota; menunggak ditandai merah.
            ->recordUrl(fn (Member $record): string => MemberReceivableResource::getUrl('card', ['member' => $record->id]))
            ->recordClasses(fn (Member $record): ?string => (float) ($record->overdue_1_30 ?? 0) + (float) ($record->overdue_31_60 ?? 0) + (float) ($record->overdue_60_plus ?? 0) > 0
                ? 'bg-danger-50/60 dark:bg-danger-400/5'
                : null)
            ->searchPlaceholder('Cari nama atau nomor anggota')
            ->emptyStateIcon('heroicon-o-check-circle')
            ->emptyStateHeading('Tidak ada piutang berjalan')
            ->emptyStateDescription('Belum ada anggota dengan tagihan kredit yang belum lunas.');
    }
}
