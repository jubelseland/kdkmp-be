<?php

namespace App\Filament\Resources\MemberReceivables\Pages;

use App\Exports\MemberCreditSheetExport;
use App\Filament\Resources\MemberReceivables\MemberCreditNavigation;
use App\Filament\Resources\MemberReceivables\MemberReceivableResource;
use App\Imports\MemberCreditPayrollImport;
use App\Models\MemberCreditPayrollBatch;
use App\Models\User;
use App\Services\MemberCreditPayrollService;
use App\Services\MemberCreditService;
use App\Support\SafePermission;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;

/**
 * Potong gaji (fase 3): ekspor daftar tagihan jatuh tempo untuk pemberi kerja, lalu impor hasil potongannya.
 */
class ManagePayrollDeductions extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = MemberReceivableResource::class;

    protected string $view = 'filament.member-credit.table-page';

    protected static ?string $title = 'Potong Gaji';

    public static function canAccess(array $parameters = []): bool
    {
        return self::canManage();
    }

    private static function canManage(): bool
    {
        $user = Auth::user();

        return $user instanceof User && SafePermission::userCanAny($user, [MemberCreditService::PERMISSION_MANAGE_PAYROLL]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createBatch')
                ->label('Buat daftar tagihan')
                ->icon('heroicon-o-plus')
                ->modalHeading('Buat daftar tagihan potong gaji')
                ->modalDescription('Tagihan yang sudah jatuh tempo dikumpulkan per anggota. Anggota yang masih ada di daftar lain yang menunggu hasil tidak dimasukkan lagi.')
                ->fillForm(fn (): array => ['due_until' => now()->toDateString()])
                ->schema([
                    TextInput::make('employer_name')->label('Pemberi kerja')->required()->maxLength(150),
                    DatePicker::make('due_until')->label('Jatuh tempo sampai')->required(),
                    Textarea::make('notes')->label('Catatan')->rows(2)->maxLength(500),
                ])
                ->action(function (array $data): void {
                    $user = Auth::user();
                    abort_unless($user instanceof User && self::canManage(), 403);

                    try {
                        $batch = app(MemberCreditPayrollService::class)->createBatch(
                            (int) Filament::getTenant()?->getKey(),
                            (string) $data['employer_name'],
                            Carbon::parse($data['due_until']),
                            $user,
                            $data['notes'] ?? null,
                        );
                    } catch (RuntimeException $exception) {
                        Notification::make()->title('Daftar tidak dibuat')->body($exception->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()->title("Daftar {$batch->batch_number} dibuat")->body('Unduh daftarnya lalu kirim ke pemberi kerja.')->success()->send();
                }),
            ...MemberCreditNavigation::actions(current: 'payroll'),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => MemberCreditPayrollBatch::query()
                ->where('cooperative_id', Filament::getTenant()?->getKey())
                ->withCount('items'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('batch_number')->label('Nomor daftar')->searchable()->weight('bold'),
                TextColumn::make('employer_name')->label('Pemberi kerja')->searchable(),
                TextColumn::make('due_until')->label('Jatuh tempo sampai')->date('d M Y'),
                TextColumn::make('items_count')->label('Anggota')->alignEnd(),
                TextColumn::make('total_billed')->label('Ditagih')->money('IDR')->alignEnd(),
                TextColumn::make('total_deducted')->label('Terpotong')->money('IDR')->alignEnd()->placeholder('-'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => MemberCreditPayrollBatch::statusLabels()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        MemberCreditPayrollBatch::STATUS_IMPORTED => 'success',
                        MemberCreditPayrollBatch::STATUS_CANCELLED => 'gray',
                        default => 'warning',
                    }),
            ])
            ->recordActions([
                Action::make('download')
                    ->label('Unduh daftar')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('success')
                    ->action(function (MemberCreditPayrollBatch $record) {
                        abort_unless(self::canManage(), 403);

                        return Excel::download(
                            new MemberCreditSheetExport(
                                'Potong Gaji',
                                ['Nomor Anggota', 'Nama', 'Ditagih', 'Dipotong'],
                                app(MemberCreditPayrollService::class)->exportRows($record),
                            ),
                            "Potong_Gaji_{$record->batch_number}.xlsx",
                        );
                    }),
                Action::make('importResults')
                    ->label('Impor hasil potongan')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->visible(fn (MemberCreditPayrollBatch $record): bool => $record->status === MemberCreditPayrollBatch::STATUS_EXPORTED)
                    ->modalHeading('Impor hasil potongan gaji')
                    ->modalDescription('Pakai berkas daftar yang sudah diisi pemberi kerja pada kolom "Dipotong". Jika ada satu baris yang salah, tidak ada yang dicatat.')
                    ->schema([
                        FileUpload::make('file')
                            ->label('Berkas Excel')
                            ->acceptedFileTypes([
                                'application/vnd.ms-excel',
                                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            ])
                            ->maxSize(5120)
                            ->required()
                            ->disk('local')
                            ->directory('temp-imports')
                            ->visibility('private'),
                    ])
                    ->action(function (MemberCreditPayrollBatch $record, array $data): void {
                        $user = Auth::user();
                        abort_unless($user instanceof User && self::canManage(), 403);

                        $path = Storage::disk('local')->path($data['file']);

                        try {
                            $import = new MemberCreditPayrollImport;
                            Excel::import($import, $path);
                            $batch = app(MemberCreditPayrollService::class)->importResults($record, $import->rows, $user);
                        } catch (RuntimeException $exception) {
                            Notification::make()->title('Hasil potongan tidak diimpor')->body(nl2br(e($exception->getMessage())))->danger()->persistent()->send();

                            return;
                        } finally {
                            Storage::disk('local')->delete($data['file']);
                        }

                        Notification::make()
                            ->title('Hasil potongan dicatat')
                            ->body('Terpotong Rp '.number_format((float) $batch->total_deducted, 0, ',', '.').' dari Rp '.number_format((float) $batch->total_billed, 0, ',', '.').' yang ditagih.')
                            ->success()
                            ->send();
                    }),
                Action::make('cancelBatch')
                    ->label('Batalkan')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (MemberCreditPayrollBatch $record): bool => $record->status === MemberCreditPayrollBatch::STATUS_EXPORTED)
                    ->modalHeading('Batalkan daftar potong gaji')
                    ->schema([
                        Textarea::make('reason')->label('Alasan pembatalan')->rows(2)->maxLength(500)->required(),
                    ])
                    ->action(function (MemberCreditPayrollBatch $record, array $data): void {
                        $user = Auth::user();
                        abort_unless($user instanceof User && self::canManage(), 403);

                        try {
                            app(MemberCreditPayrollService::class)->cancelBatch($record, $user, (string) $data['reason']);
                        } catch (RuntimeException $exception) {
                            Notification::make()->title('Tidak dibatalkan')->body($exception->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()->title('Daftar dibatalkan')->success()->send();
                    }),
            ])
            ->emptyStateHeading('Belum ada daftar potong gaji')
            ->emptyStateDescription('Buat daftar dari tagihan yang sudah jatuh tempo, kirim ke pemberi kerja, lalu impor hasilnya.');
    }
}
