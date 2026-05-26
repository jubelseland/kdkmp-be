<?php

namespace App\Filament\Resources\Cooperatives\Pages;

use App\Enums\CooperativeType;
use App\Exports\CooperativeExport;
use App\Exports\CooperativeTemplateExport;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Imports\CooperativeImport;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Maatwebsite\Excel\Facades\Excel;

class ListCooperatives extends ListRecords
{
    protected static string $resource = CooperativeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import_excel')
                ->label('Import Excel')
                ->icon('heroicon-o-document-arrow-down')
                ->color('success')
                ->visible(function (): bool {
                    /** @var User|null $user */
                    $user = Auth::user();

                    if (! $user) {
                        return false;
                    }

                    return (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin())
                        || (method_exists($user, 'hasRole') && $user->hasRole('super_admin'));
                })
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
                ->modalHeading('Import Data Koperasi')
                ->modalSubmitActionLabel('Import')
                ->modalWidth('md')
                ->action(function (array $data) {
                    try {
                        $filePath = Storage::disk('local')->path($data['file']);

                        $panelId = Filament::getCurrentPanel()?->getId();
                        $cooperativeType = match ($panelId) {
                            'superadmin-umum', 'koperasi' => CooperativeType::Umum->value,
                            'superadmin', 'admin' => CooperativeType::KDKMP->value,
                            default => CooperativeType::KDKMP->value,
                        };

                        $importer = new CooperativeImport($cooperativeType);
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
                                ->body("Berhasil import {$successCount} data koperasi.")
                                ->success()
                                ->duration(5000)
                                ->send();
                        }

                        $this->dispatch('$refresh');
                    } catch (\Throwable $e) {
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
                }),

            Action::make('export_excel')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('success')
                ->action(function () {
                    // Query dasar mengikuti scope panel (KDKMP vs umum) seperti tabel
                    $query = CooperativeResource::getEloquentQuery()->with('village');

                    /** @var User|null $user */
                    $user = Auth::user();

                    if ($user) {
                        // Superadmin (cooperative_id = null) atau user dengan role super_admin bisa melihat semua koperasi
                        $isSuperAdmin = (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin())
                            || (method_exists($user, 'hasRole') && $user->hasRole('super_admin'));

                        // Admin koperasi hanya bisa melihat koperasinya sendiri
                        if (! $isSuperAdmin && $user->cooperative_id) {
                            $query->where('id', $user->cooperative_id);
                        }
                    }

                    // Apply table filters jika ada
                    $tableFilters = $this->tableFilters ?? [];

                    // Apply trashed filter jika ada
                    if (isset($tableFilters['trashed']) && $tableFilters['trashed']) {
                        if ($tableFilters['trashed'] === 'with') {
                            $query->withTrashed();
                        } elseif ($tableFilters['trashed'] === 'only') {
                            $query->onlyTrashed();
                        }
                    }

                    $query->orderBy('name');

                    $typeLabel = match (Filament::getCurrentPanel()?->getId()) {
                        'superadmin', 'admin' => 'KDKMP',
                        'superadmin-umum', 'koperasi' => 'Umum',
                        default => 'Semua',
                    };

                    $fileName = 'Data_Koperasi_'.$typeLabel.'_'.now()->format('Y-m-d_His').'.xlsx';

                    return Excel::download(
                        new CooperativeExport($query),
                        $fileName
                    );
                }),

            CreateAction::make()
                ->label('Tambah Koperasi')
                ->icon(Heroicon::OutlinedPlus)
                ->modalHeading('Tambah Koperasi'),
        ];
    }

    public function downloadTemplate()
    {
        return Excel::download(
            new CooperativeTemplateExport,
            'Template_Import_Koperasi.xlsx'
        );
    }
}
