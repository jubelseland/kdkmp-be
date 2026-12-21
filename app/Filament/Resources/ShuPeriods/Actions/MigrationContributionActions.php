<?php

namespace App\Filament\Resources\ShuPeriods\Actions;

use App\Exports\ShuMigrationContributionTemplateExport;
use App\Filament\Actions\DownloadTemplateAction;
use App\Imports\ShuMigrationContributionImport;
use App\Models\ShuPeriod;
use App\Services\ShuMigrationContributionService;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Maatwebsite\Excel\Facades\Excel;

class MigrationContributionActions
{
    public static function import(): Action
    {
        return Action::make('import-jasa-usaha')
            ->label('Impor Jasa Usaha')
            ->icon('heroicon-o-arrow-up-tray')
            ->color('gray')
            ->visible(fn (ShuPeriod $record): bool => self::isAllowed($record))
            ->modalHeading(fn (ShuPeriod $record): string => "Impor Jasa Usaha {$record->period_year}")
            ->modalDescription('Untuk transaksi anggota yang dicatat di luar aplikasi. Angkanya ditambahkan ke transaksi yang sudah ada di aplikasi, jadi jangan masukkan yang sudah tercatat di sini. Tidak membuat transaksi atau jurnal.')
            ->modalWidth('4xl')
            ->modalSubmitActionLabel('Impor')
            ->schema([
                FileUpload::make('file')
                    ->label('File Excel')
                    ->acceptedFileTypes([
                        'application/vnd.ms-excel',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ])
                    ->maxSize(5120)
                    ->storeFiles(false)
                    ->live()
                    ->required()
                    ->hintAction(DownloadTemplateAction::make(fn (ShuPeriod $record) => Excel::download(
                        new ShuMigrationContributionTemplateExport($record),
                        "Templat_Jasa_Usaha_{$record->period_year}.xlsx"
                    ))),
                Placeholder::make('preview')
                    ->label('Pratinjau')
                    ->visible(fn (Get $get): bool => filled($get('file')))
                    ->content(fn (Get $get, ShuPeriod $record): View => self::preview($record, $get('file'))),
            ])
            ->action(function (ShuPeriod $record, array $data): void {
                try {
                    $result = self::read($record, $data['file'], dryRun: false);
                } catch (\Exception $exception) {
                    Notification::make()->title('Impor jasa usaha gagal')->body($exception->getMessage())->danger()->persistent()->send();

                    return;
                }

                $body = "{$result['members']} anggota diisi.";

                if ($result['errors'] !== []) {
                    $body .= ' '.count($result['errors']).' baris ditolak. '.implode(' ', array_slice($result['errors'], 0, 5));
                }

                Notification::make()
                    ->title($result['errors'] === [] ? 'Impor jasa usaha berhasil' : 'Impor selesai dengan baris ditolak')
                    ->body($body)
                    ->status($result['errors'] === [] ? 'success' : 'warning')
                    ->persistent()
                    ->send();
            });
    }

    private static function isAllowed(ShuPeriod $record): bool
    {
        return ! app(ShuMigrationContributionService::class)->isLocked($record)
            && (Auth::user()?->can('update', $record) ?? false);
    }

    private static function preview(ShuPeriod $record, mixed $state): View
    {
        $result = null;
        $failure = null;
        $file = collect(Arr::wrap($state))->first();

        if ($file instanceof TemporaryUploadedFile) {
            try {
                $result = self::read($record, $file, dryRun: true);
            } catch (\Exception $exception) {
                $failure = $exception->getMessage();
            }
        }

        return view('filament.resources.shu-periods.components.jasa-usaha-preview', [
            'result' => $result,
            'failure' => $failure,
            'booked' => $result ? app(ShuMigrationContributionService::class)->bookedMemberRevenue($record) : null,
        ]);
    }

    /**
     * @return array{members: int, trade: float, loan_interest: float, errors: list<string>, rows: list<array<string, mixed>>}
     */
    private static function read(ShuPeriod $record, mixed $state, bool $dryRun): array
    {
        /** @var TemporaryUploadedFile $file */
        $file = collect(Arr::wrap($state))->first();
        $importer = new ShuMigrationContributionImport($record, $dryRun);

        // Disalin ke berkas lokal: disk unggahan sementara bisa berupa S3.
        $path = tempnam(sys_get_temp_dir(), 'jasa').'.'.($file->getClientOriginalExtension() ?: 'xlsx');

        try {
            file_put_contents($path, $file->get());
            Excel::import($importer, $path);
        } finally {
            @unlink($path);
        }

        return $importer->result;
    }
}
