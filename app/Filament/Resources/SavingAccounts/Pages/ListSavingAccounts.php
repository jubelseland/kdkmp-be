<?php

namespace App\Filament\Resources\SavingAccounts\Pages;

use App\Exports\SavingOpeningBalanceTemplateExport;
use App\Filament\Resources\SavingAccounts\SavingAccountResource;
use App\Filament\Resources\SavingAccounts\Widgets\SavingAccounts;
use App\Imports\SavingOpeningBalanceImport;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Services\SavingOpeningBalanceService;
use App\Support\SavingAccountAvailability;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class ListSavingAccounts extends ListRecords
{
    protected static string $resource = SavingAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                $this->importOpeningBalanceAction(),
                $this->downloadOpeningTemplateAction(),
                $this->openingSummaryAction(),
            ])
                ->label('Saldo Awal Migrasi')
                ->icon('heroicon-m-arrow-down-on-square')
                ->button()
                ->color('gray'),
            CreateAction::make()
                ->label('Tambah Rekening Simpanan')
                ->icon(Heroicon::OutlinedPlusCircle)
                ->modalHeading('Tambah Rekening Simpanan')
                ->using(function (array $data): SavingAccount {
                    $member = Member::query()->findOrFail($data['member_id']);
                    $savingType = SavingType::query()->findOrFail($data['saving_type_id']);

                    if (! $savingType->is_active) {
                        throw ValidationException::withMessages([
                            'saving_type_id' => 'Jenis simpanan tidak aktif.',
                        ]);
                    }

                    if ($member->cooperative_id !== $savingType->cooperative_id) {
                        throw ValidationException::withMessages([
                            'saving_type_id' => 'Jenis simpanan tidak termasuk koperasi anggota ini.',
                        ]);
                    }

                    if (SavingAccountAvailability::memberHasAccount($member->id, $savingType->id)) {
                        throw ValidationException::withMessages([
                            'saving_type_id' => 'Anggota sudah memiliki rekening untuk jenis simpanan ini.',
                        ]);
                    }

                    return $member->createSavingAccount($savingType);
                }),
        ];
    }

    private function importOpeningBalanceAction(): Action
    {
        return Action::make('importOpeningBalance')
            ->label('Impor Saldo Awal')
            ->icon('heroicon-o-arrow-up-tray')
            ->authorize(fn (): bool => Auth::user()?->can('Create:SavingTransaction') ?? false)
            ->modalHeading('Impor Saldo Awal Simpanan')
            ->modalDescription('Saldo per tanggal cut-off diisikan ke rekening tanpa membuat transaksi, jurnal, atau notifikasi. Catat nilainya juga pada jurnal Saldo Awal di Jurnal Umum.')
            ->modalSubmitActionLabel('Impor')
            ->fillForm(fn (): array => ['cutoff_date' => $this->cooperative()->migration_cutoff_date?->toDateString()])
            ->schema([
                DatePicker::make('cutoff_date')
                    ->label('Tanggal Cut-off')
                    ->helperText('Saldo yang diimpor adalah posisi pada akhir tanggal ini. Tidak dapat diganti setelah ada saldo yang diimpor.')
                    ->maxDate(now())
                    ->disabled(fn (): bool => app(SavingOpeningBalanceService::class)->hasImported($this->cooperative()))
                    ->dehydrated()
                    ->required(),
                FileUpload::make('file')
                    ->label('File Excel')
                    ->acceptedFileTypes([
                        'application/vnd.ms-excel',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ])
                    ->maxSize(5120)
                    ->disk('local')
                    ->directory('temp-imports')
                    ->visibility('private')
                    ->required(),
            ])
            ->action(function (array $data): void {
                $cooperative = $this->cooperative();
                $importer = new SavingOpeningBalanceImport($cooperative);

                try {
                    app(SavingOpeningBalanceService::class)->setCutoffDate($cooperative, Carbon::parse($data['cutoff_date']));
                    Excel::import($importer, Storage::disk('local')->path($data['file']));
                } catch (\Exception $exception) {
                    Notification::make()->title('Impor saldo awal gagal')->body($exception->getMessage())->danger()->persistent()->send();

                    return;
                } finally {
                    Storage::disk('local')->delete($data['file']);
                }

                $body = "{$importer->accountCount} rekening dari {$importer->memberCount} anggota diisi.";

                if ($importer->errors !== []) {
                    $body .= ' '.count($importer->errors).' baris ditolak. '.implode(' ', array_slice($importer->errors, 0, 5));
                }

                Notification::make()
                    ->title($importer->errors === [] ? 'Impor saldo awal berhasil' : 'Impor selesai dengan baris ditolak')
                    ->body($body)
                    ->status($importer->errors === [] ? 'success' : 'warning')
                    ->persistent()
                    ->send();
            });
    }

    private function downloadOpeningTemplateAction(): Action
    {
        return Action::make('downloadOpeningTemplate')
            ->label('Unduh Templat')
            ->icon('heroicon-o-arrow-down-tray')
            ->authorize(fn (): bool => Auth::user()?->can('Create:SavingTransaction') ?? false)
            ->action(fn () => Excel::download(new SavingOpeningBalanceTemplateExport($this->cooperative()), 'Templat_Saldo_Awal_Simpanan.xlsx'));
    }

    private function openingSummaryAction(): Action
    {
        return Action::make('openingSummary')
            ->label('Ringkasan Saldo Awal')
            ->icon('heroicon-o-calculator')
            ->authorize(fn (): bool => Auth::user()?->can('ViewAny:SavingAccount') ?? false)
            ->modalHeading('Ringkasan Saldo Awal Simpanan')
            ->modalDescription(function (): string {
                $cooperative = $this->cooperative();
                $summary = app(SavingOpeningBalanceService::class)->summary($cooperative);

                if ($summary->isEmpty()) {
                    return 'Belum ada saldo awal yang diimpor.';
                }

                $rupiah = fn (float $value): string => 'Rp '.number_format($value, 0, ',', '.');
                $lines = $summary->map(fn (array $row): string => "{$row['name']}: {$rupiah($row['total'])} ({$row['accounts']} rekening)")->implode('; ');

                return "Cut-off {$cooperative->migration_cutoff_date?->format('d/m/Y')}. {$lines}. Total {$rupiah($summary->sum('total'))}. Cocokkan dengan akun simpanan pada jurnal Saldo Awal.";
            })
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup');
    }

    private function cooperative(): Cooperative
    {
        return Filament::getTenant();
    }

    protected function getHeaderWidgets(): array
    {
        return [
            SavingAccounts::class,
        ];
    }

    public function getTabs(): array
    {
        // Satu query GROUP BY untuk badge semua tab (sebelumnya satu COUNT per jenis simpanan).
        $counts = SavingAccount::query()
            ->selectRaw('saving_type_id, COUNT(*) as total')
            ->groupBy('saving_type_id')
            ->pluck('total', 'saving_type_id');

        $tabs = [
            'all' => Tab::make('Semua Rekening')
                ->icon('heroicon-m-rectangle-stack')
                ->badge((int) $counts->sum())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $query),
        ];

        // Jenis nonaktif hanya diberi tab bila masih punya rekening.
        $types = SavingType::query()->orderBy('name')->get(['id', 'name', 'is_active'])
            ->filter(fn (SavingType $type): bool => $type->is_active || (int) ($counts[$type->id] ?? 0) > 0);

        foreach ($types as $type) {
            $tabs['type_'.$type->id] = Tab::make($type->is_active ? $type->name : "{$type->name} (nonaktif)")
                ->badge((int) ($counts[$type->id] ?? 0))
                ->badgeColor('primary')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('saving_type_id', $type->id));
        }

        return $tabs;
    }
}
