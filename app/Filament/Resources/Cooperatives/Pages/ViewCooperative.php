<?php

namespace App\Filament\Resources\Cooperatives\Pages;

use App\Filament\Navigation\CooperativeMenu;
use App\Filament\Resources\Cooperatives\Actions\ResetCooperativeDataAction;
use App\Filament\Resources\Cooperatives\CooperativeResource;
use App\Models\User;
use App\Services\Consignment\ConsignmentAccess;
use App\Services\Employment\EmploymentAccess;
use App\Services\Simkopdes\SimkopdesOutboxService;
use App\Services\Simkopdes\SimkopdesPartnershipService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use RuntimeException;
use Throwable;

class ViewCooperative extends ViewRecord
{
    protected static string $resource = CooperativeResource::class;

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Profil';
    }

    public function getContentTabIcon(): string|\BackedEnum|Htmlable|null
    {
        return Heroicon::OutlinedBuildingOffice2;
    }

    /**
     * Tindakan yang tidak bisa dibatalkan diletakkan paling bawah, bukan di header.
     */
    public function getContentTabComponent(): Tab
    {
        $tab = parent::getContentTabComponent();

        return $tab->schema([
            ...$tab->getDefaultChildComponents(),
            // Satu baris seperti "Danger Zone" GitHub: keterangan di kiri, tombol di kanan.
            Section::make('Reset data koperasi')
                ->key('dangerZone')
                ->description('Menghapus permanen seluruh data operasional koperasi ini.')
                ->visible(fn (): bool => ResetCooperativeDataAction::isAvailable())
                ->headerActions([ResetCooperativeDataAction::make()]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('submitPartnership')
                ->label(fn (): string => $this->record->simkopdes_partnership_verified_at
                    ? 'Kirim ulang ke SIMKOPDES'
                    : 'Verifikasi SIMKOPDES')
                ->icon(Heroicon::OutlinedDocumentCheck)
                ->color('success')
                ->visible(fn (): bool => $this->canUseSimkopdesActions())
                ->modalHeading(fn (): string => $this->record->simkopdes_partnership_verified_at
                    ? 'Kirim ulang ke SIMKOPDES'
                    : 'Verifikasi ke SIMKOPDES')
                ->form([
                    TextInput::make('partnership_code')
                        ->label('Kode Partnership')
                        ->required()
                        ->maxLength(100)
                        ->helperText('Kode dari tim SIMKOPDES untuk koperasi ini.'),
                    FileUpload::make('dokumen_kerjasama')
                        ->label('Dokumen kerjasama (PDF)')
                        ->disk('local')
                        ->directory('simkopdes/partnership')
                        ->acceptedFileTypes(['application/pdf'])
                        ->maxSize(25600)
                        ->required()
                        ->helperText(new HtmlString(
                            'Maksimal 25 MB. Unduh '
                            .'<a href="https://drive.google.com/drive/folders/1O0VRdLUT1o4sFPzpToIR-AxK6iA-ZFsC?usp=drive_link" '
                            .'target="_blank" rel="noopener noreferrer" '
                            .'class="text-primary-600 hover:text-primary-700 font-medium underline">template NDA SIMKOPDES</a>, '
                            .'isi, lalu unggah PDF di sini.'
                        )),
                ])
                ->action(function (array $data, SimkopdesPartnershipService $partnershipService): void {
                    $storedPath = Arr::first(Arr::wrap($data['dokumen_kerjasama'] ?? null));
                    if (! is_string($storedPath) || $storedPath === '') {
                        Notification::make()
                            ->title('PDF wajib diunggah')
                            ->warning()
                            ->send();

                        return;
                    }

                    $disk = Storage::disk('local');
                    $pdfPath = $disk->path($storedPath);

                    try {
                        $result = $partnershipService->submit(
                            $this->record,
                            (string) $data['partnership_code'],
                            $pdfPath,
                        );

                        $message = (string) ($result['json']['message'] ?? 'Berhasil');

                        $this->record->refresh();

                        $verifiedAt = $this->record->simkopdes_partnership_verified_at;
                        $verifiedLabel = $verifiedAt
                            ? Carbon::parse($verifiedAt)->format('d M Y H:i')
                            : now()->format('d M Y H:i');

                        Notification::make()
                            ->title('Partnership terverifikasi')
                            ->body("{$message} Tercatat pada {$verifiedLabel}.")
                            ->success()
                            ->send();
                    } catch (Throwable $e) {
                        Notification::make()
                            ->title('Partnership gagal')
                            ->body($e->getMessage())
                            ->danger()
                            ->persistent()
                            ->send();

                        return;
                    } finally {
                        $disk->delete($storedPath);
                    }
                }),
            Action::make('syncSimkopdes')
                ->label('Sync SIMKOPDES')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('primary')
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->canUseSimkopdesActions())
                ->action(function (SimkopdesOutboxService $outboxService): void {
                    if (! $this->record->nik) {
                        Notification::make()
                            ->title('NIKOP belum diisi')
                            ->warning()
                            ->send();

                        return;
                    }

                    $outboxService->enqueueCooperativeSync($this->record);

                    Notification::make()
                        ->title('Sync diantrekan')
                        ->body('Data koperasi akan diperbarui dari pusat setelah job selesai.')
                        ->success()
                        ->send();
                }),
            $this->consignmentSwitchAction(),
            $this->employeeFeaturesSwitchAction(),
            // Di panel koperasi, perubahan dilakukan lewat ikon pensil di tiap kartu.
            EditAction::make()
                ->visible(fn (): bool => ! CooperativeMenu::isCooperativePanel()),
        ];
    }

    /** Konsinyasi aktif sejak awal; superadmin atau dinas bisa mematikannya per koperasi, pengurus koperasi tidak. */
    private function consignmentSwitchAction(): Action
    {
        return Action::make('toggleConsignment')
            ->label(fn (): string => $this->record->consignment_enabled ? 'Matikan Konsinyasi' : 'Nyalakan Konsinyasi')
            ->icon(Heroicon::OutlinedInboxArrowDown)
            ->color(fn (): string => $this->record->consignment_enabled ? 'danger' : 'gray')
            ->visible(fn (): bool => $this->canSwitchConsignment())
            ->requiresConfirmation()
            ->modalDescription(fn (): string => $this->record->consignment_enabled
                ? 'Menu Konsinyasi hilang dari koperasi ini. Hanya bisa bila tidak ada barang, retur, atau hak penitip yang tersisa.'
                : 'Koperasi ini bisa menjual barang titipan. Pastikan pengurusnya sudah siap memakainya.')
            ->action(function (Action $action): void {
                abort_unless($this->canSwitchConsignment(), 403);
                $enable = ! $this->record->consignment_enabled;

                try {
                    app(ConsignmentAccess::class)->setEnabled($this->record, $enable);
                } catch (RuntimeException $e) {
                    Notification::make()->title('Konsinyasi belum diubah')->body($e->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title($enable ? 'Konsinyasi menyala' : 'Konsinyasi dimatikan')->success()->send();
            });
    }

    private function canSwitchConsignment(): bool
    {
        $user = Auth::user();

        return $user instanceof User && ($user->isSuperAdmin()
            || (! CooperativeMenu::isCooperativePanel() && $user->isDinas() && CooperativeResource::canEdit($this->record)));
    }

    /** Untuk koperasi pegawai; hanya tim ops yang melihat tombolnya. */
    private function employeeFeaturesSwitchAction(): Action
    {
        return Action::make('toggleEmployeeFeatures')
            ->label(fn (): string => $this->record->employee_features_enabled ? 'Matikan Fitur Pegawai' : 'Nyalakan Fitur Pegawai')
            ->icon(Heroicon::OutlinedIdentification)
            ->color(fn (): string => $this->record->employee_features_enabled ? 'danger' : 'gray')
            ->visible(fn (): bool => app(EmploymentAccess::class)->canSwitch(Auth::user(), $this->record))
            ->requiresConfirmation()
            ->modalDescription(fn (): string => $this->record->employee_features_enabled
                ? 'Menu dan isian data pegawai hilang dari koperasi ini. Data yang sudah diisi tetap tersimpan.'
                : 'Koperasi ini bisa mencatat OPD dan data pegawai anggotanya. Nyalakan hanya untuk koperasi pegawai.')
            ->action(function (): void {
                $enable = ! $this->record->employee_features_enabled;

                app(EmploymentAccess::class)->setEnabled(Auth::user(), $this->record, $enable);

                Notification::make()->title($enable ? 'Fitur pegawai menyala' : 'Fitur pegawai dimatikan')->success()->send();
            });
    }

    private function canUseSimkopdesActions(): bool
    {
        if (! (bool) config('simkopdes.enabled')) {
            return false;
        }

        $user = Auth::user();

        return $user instanceof User
            && $user->isSuperAdmin()
            && filled($this->record->nik);
    }
}
