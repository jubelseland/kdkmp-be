<?php

namespace App\Filament\Pages;

use App\Exports\SavingReportExport;
use App\Filament\Resources\SavingAccounts\Widgets\SavingAccounts;
use App\Models\Member;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;

class SavingReport extends Page implements HasActions, HasTable
{
    use HasPageShield, InteractsWithActions, InteractsWithTable;

    protected string $view = 'filament.pages.saving-report';

    protected static ?string $title = 'Rekap Simpanan';

    protected static ?string $navigationLabel = 'Rekap Simpanan';

    protected static ?int $navigationSort = 9;

    public const STATUS_LABELS = [
        'active' => 'Aktif',
        'pending' => 'Menunggu',
        'inactive' => 'Tidak Aktif',
        'suspended' => 'Ditangguhkan',
        'resigned' => 'Keluar',
    ];

    public static function getNavigationIcon(): ?string
    {
        return 'heroicon-o-chart-bar';
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Simpanan';
    }

    protected function getHeaderWidgets(): array
    {
        return [
            SavingAccounts::class,
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->getSavingReportQuery())
            ->columns([
                TextColumn::make('full_name')
                    ->label('Nama Anggota')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('member_number')
                    ->label('No. Anggota')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('membership_status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::STATUS_LABELS[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'pending' => 'warning',
                        'suspended' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('nik')
                    ->label('NIK')
                    ->searchable()
                    ->formatStateUsing(function ($state) {
                        if ($state === null) {
                            return null;
                        }
                        $raw = (string) $state;
                        if (preg_match('/^([0-9])\.([0-9]+)E\+([0-9]+)$/i', $raw, $m)) {
                            $intPart = $m[1];
                            $fraction = $m[2];
                            $exp = (int) $m[3];
                            $digits = $intPart.$fraction;
                            $zerosToAdd = max(0, $exp - strlen($fraction));
                            $raw = $digits.str_repeat('0', $zerosToAdd);
                        }
                        $digitsOnly = preg_replace('/\D+/', '', $raw);
                        if (strlen($digitsOnly) < 6) {
                            return $digitsOnly;
                        }
                        $start = substr($digitsOnly, 0, 3);
                        $end = substr($digitsOnly, -4);
                        $masked = str_repeat('*', strlen($digitsOnly) - 7);

                        return $start.$masked.$end;
                    }),
                TextColumn::make('simpanan_pokok')
                    ->label('Simpanan Pokok')
                    ->formatStateUsing(fn ($state) => $state === null ? null : 'Rp '.number_format((float) $state, 0, ',', '.'))
                    ->sortable(),
                TextColumn::make('simpanan_wajib')
                    ->label('Simpanan Wajib')
                    ->formatStateUsing(fn ($state) => $state === null ? null : 'Rp '.number_format((float) $state, 0, ',', '.'))
                    ->sortable(),
                TextColumn::make('simpanan_sukarela')
                    ->label('Simpanan Sukarela')
                    ->formatStateUsing(fn ($state) => $state === null ? null : 'Rp '.number_format((float) $state, 0, ',', '.'))
                    ->sortable(),
                TextColumn::make('total_simpanan')
                    ->label('Total Simpanan')
                    ->formatStateUsing(fn ($state) => $state === null ? null : 'Rp '.number_format((float) $state, 0, ',', '.'))
                    ->sortable()
                    ->weight('bold')
                    ->color('success'),
            ])
            ->filters([
                SelectFilter::make('member_status')
                    ->label('Status Anggota')
                    ->placeholder('Semua anggota')
                    ->options(['relevant' => 'Aktif atau masih bersaldo', ...self::STATUS_LABELS])
                    ->default('relevant')
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        null, '' => $query,
                        // Anggota non-aktif yang masih bersaldo adalah kewajiban koperasi, jadi tetap tampil.
                        'relevant' => $query->where(fn (Builder $query) => $query
                            ->where('members.membership_status', 'active')
                            ->orWhereHas('savingAccounts', fn (Builder $query) => $query->where('balance', '!=', 0))),
                        default => $query->where('members.membership_status', $data['value']),
                    }),
            ])
            ->defaultSort('total_simpanan', 'desc')
            ->paginated([10, 25, 50, 100]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('success')
                ->action(function () {
                    $fileName = 'Laporan_Simpanan_Anggota_'.now()->format('Y-m-d_His').'.xlsx';

                    return Excel::download(
                        new SavingReportExport($this->getFilteredSortedTableQuery()),
                        $fileName
                    );
                }),
        ];
    }

    protected function getSavingReportQuery(): Builder
    {
        return Member::query()
            ->with(['savingAccounts.savingType'])
            ->selectRaw('
          members.id,
          members.full_name,
          members.member_number,
          members.nik,
          members.membership_status,
          COALESCE(SUM(CASE WHEN saving_types.name = "Simpanan Pokok" THEN saving_accounts.balance ELSE 0 END), 0) as simpanan_pokok,
          COALESCE(SUM(CASE WHEN saving_types.name = "Simpanan Wajib" THEN saving_accounts.balance ELSE 0 END), 0) as simpanan_wajib,
          COALESCE(SUM(CASE WHEN saving_types.name = "Simpanan Sukarela" THEN saving_accounts.balance ELSE 0 END), 0) as simpanan_sukarela,
          COALESCE(SUM(saving_accounts.balance), 0) as total_simpanan
      ')
            ->leftJoin('saving_accounts', 'members.id', '=', 'saving_accounts.member_id')
            ->leftJoin('saving_types', 'saving_accounts.saving_type_id', '=', 'saving_types.id')
            ->groupBy('members.id', 'members.full_name', 'members.member_number', 'members.nik', 'members.membership_status')
            ->when(Auth::check() && Auth::user()->cooperative_id, function (Builder $query) {
                $query->where('members.cooperative_id', Auth::user()->cooperative_id);
            })
            ->orderByDesc('total_simpanan');
    }
}
