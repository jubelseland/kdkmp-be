<?php

namespace App\Filament\Resources\Members\Pages;

use App\Exports\MemberExport;
use App\Exports\MemberTemplateExport;
use App\Filament\Resources\Members\Actions\PullSimkopdesMembersAction;
use App\Filament\Resources\Members\Actions\SyncSimkopdesMembersAction;
use App\Filament\Resources\Members\MemberResource;
use App\Filament\Resources\Members\Widgets\StatsMember;
use App\Imports\MemberImport;
use App\Models\Member;
use App\Services\MemberAdminCreateService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Maatwebsite\Excel\Facades\Excel;

class ListMembers extends ListRecords
{
    protected static string $resource = MemberResource::class;

    protected function getHeaderActions(): array
    {
        return [
            PullSimkopdesMembersAction::make(),
            SyncSimkopdesMembersAction::make(),
            Action::make('import_excel')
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

                    Toggle::make('activate')
                        ->live()
                        ->label('Langsung aktifkan (tanpa persetujuan)')
                        ->helperText('Centang untuk anggota lama. Rekening simpanan dibuat otomatis; simpanan pokok yang sudah dibayar diisi lewat Impor Saldo Awal.')
                        ->visible(fn (): bool => Auth::user()?->can('Update:Member') ?? false),

                    FileUpload::make('file')
                        ->live()
                        ->label('File Excel')
                        ->acceptedFileTypes([
                            'application/vnd.ms-excel',
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        ])
                        ->maxSize(5120) // 5MB
                        ->required()
                        ->helperText('Format: .xls, .xlsx | Maksimal: 5MB. Kolom bertanda * wajib diisi. Lihat sheet Petunjuk di template.')
                        ->disk('local')
                        ->directory('temp-imports')
                        ->visibility('private'),

                    Placeholder::make('preview')
                        ->label('Pratinjau (belum ada yang disimpan)')
                        ->visible(fn (Get $get): bool => filled($get('file')))
                        ->content(fn (Get $get): View => $this->importPreview($get('file'), (bool) $get('activate'))),
                ])
                ->modalHeading('Import Data Anggota')
                ->modalSubmitActionLabel('Import')
                ->modalWidth('4xl')
                ->action(function (array $data) {
                    try {
                        $filePath = Storage::disk('local')->path($data['file']);

                        // Create importer instance
                        $importer = new MemberImport((bool) ($data['activate'] ?? false));

                        // Import the file
                        Excel::import($importer, $filePath);

                        // Clean up temporary file
                        Storage::disk('local')->delete($data['file']);

                        $successCount = $importer->getSuccessCount();
                        $failureCount = $importer->getFailureCount();
                        $errors = $importer->getErrors();

                        // Show notification based on results
                        if ($failureCount > 0) {
                            // Build error message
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
                                ->body("Berhasil import {$successCount} data anggota, {$importer->getActivatedCount()} langsung diaktifkan. Anggota baru lainnya menunggu persetujuan.")
                                ->success()
                                ->duration(5000)
                                ->send();
                        }

                        // Refresh the table
                        $this->dispatch('$refresh');
                    } catch (\Exception $e) {
                        // Clean up temporary file on error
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
                    // Refresh stats widget
                    $this->dispatch('$refresh');
                }),

            Action::make('export_excel')
                ->label('Export Excel')
                ->icon('heroicon-o-document-arrow-up')
                ->color('success')
                ->form([
                    Select::make('membership_status')
                        ->label('Filter Status Keanggotaan')
                        ->placeholder('Semua Status')
                        ->options([
                            'pending' => 'Menunggu Persetujuan',
                            'active' => 'Aktif',
                            'inactive' => 'Tidak Aktif',
                            'suspended' => 'Ditangguhkan',
                            'resigned' => 'Keluar',
                        ])
                        ->native(false)
                        ->helperText('Kosongkan untuk export semua status'),

                    Select::make('join_date_period')
                        ->label('Filter Tanggal Bergabung')
                        ->placeholder('Semua Tanggal')
                        ->options([
                            'all' => 'Semua Data',
                            'this_month' => 'Bulan Ini',
                            'this_year' => 'Tahun Ini',
                            'last_month' => 'Bulan Lalu',
                            'last_year' => 'Tahun Lalu',
                            'custom' => 'Kustom (Pilih Tanggal)',
                        ])
                        ->default('all')
                        ->native(false)
                        ->reactive()
                        ->afterStateUpdated(function ($set, $state) {
                            if ($state !== 'custom') {
                                $set('join_date_start', null);
                                $set('join_date_end', null);
                            }
                        })
                        ->helperText('Pilih periode tanggal bergabung anggota'),

                    DatePicker::make('join_date_start')
                        ->label('Tanggal Bergabung Mulai')
                        ->maxDate(fn (Get $get) => $get('join_date_end') ?: now())
                        ->visible(fn (Get $get) => $get('join_date_period') === 'custom')
                        ->reactive(),

                    DatePicker::make('join_date_end')
                        ->label('Tanggal Bergabung Akhir')
                        ->minDate(fn (Get $get) => $get('join_date_start'))
                        ->maxDate(now())
                        ->visible(fn (Get $get) => $get('join_date_period') === 'custom')
                        ->reactive(),
                ])
                ->modalHeading('Export Data Anggota')
                ->modalDescription('Pilih filter untuk export data anggota')
                ->action(function (array $data) {
                    // Build query dengan filter yang sama seperti di MembersTable
                    $query = Member::with('user');

                    // Apply cooperative filter (multi-tenant)
                    $user = Auth::user();
                    if ($user && $user->cooperative_id) {
                        $query->where('cooperative_id', $user->cooperative_id);
                    }

                    // Apply membership_status filter (prioritas dari form, bukan dari tab)
                    if (! empty($data['membership_status'])) {
                        $query->where('membership_status', $data['membership_status']);
                    } else {
                        // Jika tidak ada filter dari form, gunakan active tab filter
                        $activeTab = $this->activeTab ?? null;
                        if ($activeTab && $activeTab !== 'all') {
                            $query->where('membership_status', $activeTab);
                        }
                    }

                    // Apply join_date filter
                    $joinDatePeriod = $data['join_date_period'] ?? 'all';
                    if ($joinDatePeriod === 'custom') {
                        $startDate = $data['join_date_start'] ?? null;
                        $endDate = $data['join_date_end'] ?? null;

                        if ($startDate) {
                            $query->where('join_date', '>=', Carbon::parse($startDate)->startOfDay());
                        }
                        if ($endDate) {
                            $query->where('join_date', '<=', Carbon::parse($endDate)->endOfDay());
                        }
                    } elseif ($joinDatePeriod !== 'all') {
                        $dateRange = $this->getDateRangeFromPeriod($joinDatePeriod);
                        $query->where('join_date', '>=', Carbon::parse($dateRange['start'])->startOfDay())
                            ->where('join_date', '<=', Carbon::parse($dateRange['end'])->endOfDay());
                    }

                    $query->orderBy('full_name');

                    $fileName = 'Data_Anggota_'.now()->format('Y-m-d_His').'.xlsx';

                    return Excel::download(
                        new MemberExport($query),
                        $fileName
                    );
                }),

            CreateAction::make()
                ->label('Tambah Anggota')
                ->icon(Heroicon::OutlinedPlusCircle)
                ->modalHeading('Tambah Anggota')
                ->modalSubmitActionLabel('Simpan')
                ->createAnother()
                ->createAnotherAction(fn (Action $action): Action => $action->label('Simpan & tambah lagi'))
                ->using(function (array $data): Member {
                    $cooperativeId = Filament::getTenant()?->id
                        ?? Auth::user()?->cooperative_id;

                    // Anggota yang ditambahkan pengelola langsung aktif (nomor anggota dan rekening simpanan dibuat).
                    $result = app(MemberAdminCreateService::class)->createOrRestore($data, (int) $cooperativeId, activate: true, activatedBy: Auth::id());

                    $notification = Notification::make()
                        ->title($result->restored ? 'Anggota dipulihkan' : 'Anggota ditambahkan');

                    match (true) {
                        $result->activated => $notification
                            ->body("Anggota aktif dengan nomor {$result->member->member_number}. Rekening simpanan sudah dibuat otomatis.")
                            ->success(),
                        default => $notification
                            ->body("Belum diaktifkan: {$result->activationIssue} Anggota menunggu persetujuan.")
                            ->warning()
                            ->persistent(),
                    };

                    $notification->send();

                    return $result->member;
                })
                ->successNotification(null),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            StatsMember::class,
        ];
    }

    public function getTabs(): array
    {
        // Satu query GROUP BY untuk semua badge tab (sebelumnya satu COUNT per tab).
        $counts = Member::query()
            ->selectRaw('membership_status, COUNT(*) as total')
            ->groupBy('membership_status')
            ->pluck('total', 'membership_status');

        return [
            'all' => Tab::make('Semua')
                ->icon('heroicon-m-user-group')
                ->badge((int) $counts->sum())
                ->badgeColor('info'),
            'pending' => Tab::make('Menunggu')
                ->icon('heroicon-m-clock')
                ->badge((int) ($counts['pending'] ?? 0))
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('membership_status', 'pending')),
            'active' => Tab::make('Aktif')
                ->icon('heroicon-m-check-badge')
                ->badge((int) ($counts['active'] ?? 0))
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('membership_status', 'active')),
            'inactive' => Tab::make('Tidak aktif')
                ->icon('heroicon-m-minus-circle')
                ->badge((int) ($counts['inactive'] ?? 0))
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('membership_status', 'inactive')),
            'suspended' => Tab::make('Ditangguhkan')
                ->icon('heroicon-m-exclamation-triangle')
                ->badge((int) ($counts['suspended'] ?? 0))
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('membership_status', 'suspended')),
            'resigned' => Tab::make('Keluar')
                ->icon('heroicon-m-arrow-left-on-rectangle')
                ->badge((int) ($counts['resigned'] ?? 0))
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('membership_status', 'resigned')),
        ];
    }

    /**
     * Get date range from period option
     */
    protected function getDateRangeFromPeriod(string $period): array
    {
        return match ($period) {
            'this_month' => [
                'start' => Carbon::now()->startOfMonth()->format('Y-m-d'),
                'end' => Carbon::now()->endOfMonth()->format('Y-m-d'),
            ],
            'this_year' => [
                'start' => Carbon::now()->startOfYear()->format('Y-m-d'),
                'end' => Carbon::now()->endOfYear()->format('Y-m-d'),
            ],
            'last_month' => [
                'start' => Carbon::now()->subMonth()->startOfMonth()->format('Y-m-d'),
                'end' => Carbon::now()->subMonth()->endOfMonth()->format('Y-m-d'),
            ],
            'last_year' => [
                'start' => Carbon::now()->subYear()->startOfYear()->format('Y-m-d'),
                'end' => Carbon::now()->subYear()->endOfYear()->format('Y-m-d'),
            ],
            default => [
                'start' => Carbon::now()->startOfMonth()->format('Y-m-d'),
                'end' => Carbon::now()->endOfMonth()->format('Y-m-d'),
            ],
        };
    }

    /** Jalankan impor tanpa menyimpan, agar pengguna melihat hasilnya lebih dulu. */
    private function importPreview(mixed $state, bool $activate): View
    {
        $file = collect(Arr::wrap($state))->first();
        $importer = new MemberImport($activate, dryRun: true);
        $failure = null;

        if ($file instanceof TemporaryUploadedFile) {
            // Disalin ke berkas lokal: disk unggahan sementara bisa berupa S3.
            $path = tempnam(sys_get_temp_dir(), 'anggota').'.'.($file->getClientOriginalExtension() ?: 'xlsx');

            try {
                file_put_contents($path, $file->get());
                Excel::import($importer, $path);
            } catch (\Exception $exception) {
                $failure = $exception->getMessage();
            } finally {
                @unlink($path);
            }
        }

        return view('filament.members.import-preview', [
            'failure' => $failure,
            'errors' => $importer->getErrors(),
            'rows' => collect($importer->getPreviewRows()),
        ]);
    }

    /**
     * Download template Excel for import
     */
    public function downloadTemplate()
    {
        // Templat berisi data anggota, jadi hanya untuk yang boleh menambah anggota.
        abort_unless(Auth::user()?->can('Create:Member') ?? false, 403);

        return Excel::download(
            new MemberTemplateExport(Filament::getTenant()),
            'Template_Import_Anggota.xlsx'
        );
    }
}
