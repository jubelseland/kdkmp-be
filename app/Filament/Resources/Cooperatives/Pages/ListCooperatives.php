<?php

namespace App\Filament\Resources\Cooperatives\Pages;

use App\Enums\CooperativeType;
use App\Exports\CooperativeExport;
use App\Exports\CooperativeTemplateExport;
use App\Filament\Actions\DownloadTemplateAction;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Imports\CooperativeImport;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class ListCooperatives extends ListRecords
{
    protected static string $resource = CooperativeResource::class;

    /**
     * Menu sudah langsung menuju profil (lihat CooperativeResource::getNavigationUrl); ini untuk
     * pengelola yang membuka URL daftar secara langsung.
     */
    public function mount(): void
    {
        parent::mount();

        $profile = CooperativeResource::ownProfileForCurrentUser();

        if ($profile) {
            $this->redirect(CooperativeResource::getUrl('view', ['record' => $profile]), navigate: true);
        }
    }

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
                    FileUpload::make('file')
                        ->hintAction(DownloadTemplateAction::make(fn () => $this->downloadTemplate()))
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
                    // Mengikuti scope panel, filter, pencarian, dan urutan yang aktif di tabel
                    $query = $this->getFilteredSortedTableQuery();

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
