<?php

namespace App\Filament\Resources\SavingTransactions\Pages;

use App\Exports\SavingTransactionExport;
use App\Exports\SavingTransactionTemplateExport;
use App\Filament\Resources\SavingTransactions\Actions\ProcessSavingInterestAction;
use App\Filament\Resources\SavingTransactions\SavingTransactionResource;
use App\Filament\Resources\SavingTransactions\Widgets\SavingTransactionWidget;
use App\Imports\SavingTransactionImport;
use App\Models\SavingTransaction;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Maatwebsite\Excel\Facades\Excel;

class ListSavingTransactions extends ListRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = SavingTransactionResource::class;

    /** @var Collection<string, int>|null */
    private ?Collection $statusCounts = null;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                ProcessSavingInterestAction::make(),
                $this->importExcelAction(),
                $this->exportExcelAction(),
            ])
                ->label('Lainnya')
                ->icon('heroicon-m-ellipsis-vertical')
                ->button()
                ->color('gray'),
            CreateAction::make()
                ->label('Tambah Transaksi Simpanan')
                ->icon(Heroicon::OutlinedPlus)
                ->modalHeading('Tambah Transaksi Simpanan'),
        ];
    }

    private function importExcelAction(): Action
    {
        return Action::make('import_excel')
            ->authorize(fn (): bool => Auth::user()?->can('Create:SavingTransaction') ?? false)
            ->label('Import Excel')
            ->icon('heroicon-o-document-arrow-down')
            ->color('success')
            ->form([
                Placeholder::make('download_hint')
                    ->label('Unduh Template')
                    ->content(new HtmlString('
                            <a href="#"
                               wire:click.prevent="downloadTemplate"
                               class="text-danger-600 hover:text-danger-700 font-medium underline inline-flex items-center gap-1 cursor-pointer">
                                <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
                                </svg>
                                Unduh template Excel
                            </a>
                        ')),
                FileUpload::make('file')
                    ->label('File Excel')
                    ->acceptedFileTypes([
                        'application/vnd.ms-excel',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ])
                    ->maxSize(5120)
                    ->required()
                    ->helperText('Format: .xls, .xlsx | Maksimal: 5MB')
                    ->disk('local')
                    ->directory('temp-imports')
                    ->visibility('private'),
            ])
            ->modalHeading('Import Transaksi Simpanan')
            ->modalSubmitActionLabel('Import')
            ->modalWidth('md')
            ->action(function (array $data) {
                try {
                    $filePath = Storage::disk('local')->path($data['file']);

                    $importer = new SavingTransactionImport;

                    Excel::import($importer, $filePath);

                    Storage::disk('local')->delete($data['file']);

                    $successCount = $importer->getSuccessCount();
                    $failureCount = $importer->getFailureCount();
                    $errors = $importer->getErrors();

                    if ($failureCount > 0) {
                        $errorMessage = "Berhasil import {$successCount} data, {$failureCount} data gagal.";

                        if (count($errors) > 0) {
                            $errorMessage .= "\n\nDetail error:";
                            foreach (array_slice($errors, 0, 5) as $error) {
                                $errorMessage .= "\n- Baris {$error['row']}: ".implode(', ', $error['errors']);
                            }

                            if (count($errors) > 5) {
                                $errorMessage .= "\n... dan ".(count($errors) - 5).' error lainnya.';
                            }
                        }

                        Notification::make()
                            ->title('Import Selesai dengan Error')
                            ->body($errorMessage)
                            ->warning()
                            ->duration(10000)
                            ->send();
                    } else {
                        Notification::make()
                            ->title('Import Berhasil!')
                            ->body("Berhasil import {$successCount} transaksi. Semua transaksi sudah dikonfirmasi dan saldo rekening sudah diperbarui.")
                            ->success()
                            ->duration(5000)
                            ->send();
                    }

                    $this->dispatch('$refresh');
                } catch (\Exception $e) {
                    if (isset($data['file'])) {
                        Storage::disk('local')->delete($data['file']);
                    }

                    Notification::make()
                        ->title('Import Gagal')
                        ->body('Terjadi kesalahan: '.$e->getMessage())
                        ->danger()
                        ->duration(10000)
                        ->send();
                }
            })
            ->after(function () {
                $this->dispatch('$refresh');
            });
    }

    private function exportExcelAction(): Action
    {
        return Action::make('export_excel')
            ->label('Export Excel')
            ->icon('heroicon-o-document-arrow-up')
            ->color('success')
            ->form([
                Select::make('confirmation_status')
                    ->label('Filter Status Konfirmasi')
                    ->placeholder('Semua Status')
                    ->helperText('Dikosongkan = semua status, tidak mengikuti tab yang sedang dibuka.')
                    ->options([
                        'pending' => 'Menunggu',
                        'confirmed' => 'Dikonfirmasi',
                        'rejected' => 'Ditolak',
                        'cancelled' => 'Dibatalkan',
                    ])
                    ->native(false),
                Select::make('transaction_type')
                    ->label('Filter Jenis Transaksi')
                    ->placeholder('Semua Jenis')
                    ->options([
                        'pokok' => 'Simpanan Pokok',
                        'wajib' => 'Simpanan Wajib',
                        'sukarela' => 'Simpanan Sukarela',
                        'penarikan' => 'Penarikan',
                        'jasa' => 'Jasa Simpanan',
                    ])
                    ->native(false),
                DatePicker::make('transaction_date_start')
                    ->label('Tanggal Transaksi Mulai')
                    ->maxDate(fn ($get) => $get('transaction_date_end') ?: now())
                    ->reactive(),
                DatePicker::make('transaction_date_end')
                    ->label('Tanggal Transaksi Akhir')
                    ->minDate(fn ($get) => $get('transaction_date_start'))
                    ->maxDate(now())
                    ->reactive(),
            ])
            ->modalHeading('Export Transaksi Simpanan')
            ->modalDescription('Pilih filter untuk export transaksi simpanan')
            ->action(function (array $data) {
                $query = SavingTransaction::query()->with([
                    'cooperative',
                    'savingAccount.member',
                    'savingAccount.savingType',
                    'paymentMethod',
                    'processedBy',
                ]);

                $user = Auth::user();
                if ($user && $user->cooperative_id) {
                    $query->where('cooperative_id', $user->cooperative_id);
                }

                if (! empty($data['confirmation_status'])) {
                    $query->where('confirmation_status', $data['confirmation_status']);
                }

                if (! empty($data['transaction_type'])) {
                    $query->where('transaction_type', $data['transaction_type']);
                }

                if (! empty($data['transaction_date_start'])) {
                    $query->whereDateFrom('transaction_date', Carbon::parse($data['transaction_date_start'])->startOfDay());
                }

                if (! empty($data['transaction_date_end'])) {
                    $query->whereDateUntil('transaction_date', Carbon::parse($data['transaction_date_end'])->endOfDay());
                }

                $query->orderByDesc('transaction_date')->orderByDesc('created_at');

                $fileName = 'Transaksi_Simpanan_'.now()->format('Y-m-d_His').'.xlsx';

                return Excel::download(new SavingTransactionExport($query), $fileName);
            });
    }

    protected function getHeaderWidgets(): array
    {
        return [
            SavingTransactionWidget::class,
        ];
    }

    /** Buka di tab "Menunggu" bila ada transaksi yang perlu diproses. */
    public function getDefaultActiveTab(): string|int|null
    {
        return (int) ($this->statusCounts()['pending'] ?? 0) > 0 ? 'pending' : 'all';
    }

    /**
     * Satu query GROUP BY untuk badge semua tab dan penentuan tab awal.
     *
     * @return Collection<string, int>
     */
    private function statusCounts(): Collection
    {
        return $this->statusCounts ??= SavingTransaction::query()
            ->selectRaw('confirmation_status, COUNT(*) as total')
            ->groupBy('confirmation_status')
            ->pluck('total', 'confirmation_status');
    }

    public function getTabs(): array
    {
        $counts = $this->statusCounts();

        return [
            'all' => Tab::make('Semua transaksi')
                ->icon('heroicon-m-credit-card')
                ->badge((int) $counts->sum())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $query),

            'pending' => Tab::make('Menunggu')
                ->icon('heroicon-m-clock')
                ->badge((int) ($counts['pending'] ?? 0))
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('confirmation_status', 'pending')),

            'confirmed' => Tab::make('Dikonfirmasi')
                ->icon('heroicon-m-check-circle')
                ->badge((int) ($counts['confirmed'] ?? 0))
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('confirmation_status', 'confirmed')),

            'rejected' => Tab::make('Ditolak')
                ->icon('heroicon-m-x-circle')
                ->badge((int) ($counts['rejected'] ?? 0))
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('confirmation_status', 'rejected')),

            'cancelled' => Tab::make('Dibatalkan')
                ->icon('heroicon-m-arrow-uturn-left')
                ->badge((int) ($counts['cancelled'] ?? 0))
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('confirmation_status', 'cancelled')),
        ];
    }

    public function downloadTemplate()
    {
        return Excel::download(
            new SavingTransactionTemplateExport,
            'Template_Import_Transaksi_Simpanan.xlsx'
        );
    }
}
