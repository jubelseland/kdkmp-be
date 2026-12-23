<?php

namespace App\Filament\Resources\RatMeetings\Pages;

use App\Enums\RatMeetingStatus;
use App\Filament\Concerns\HasHubResourceBreadcrumb;
use App\Filament\Resources\RatMeetings\RatMeetingResource;
use App\Models\RatAgendaItem;
use App\Models\RatMeeting;
use App\Services\RatAttendanceService;
use App\Services\RatMaterialService;
use App\Services\RatRatificationService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class EditRatMeeting extends EditRecord
{
    use HasHubResourceBreadcrumb;

    protected static string $resource = RatMeetingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('announce')
                ->label('Umumkan dan Bekukan Bahan')
                ->icon('heroicon-o-megaphone')
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Umumkan rapat?')
                ->modalDescription('Laporan keuangan dan perhitungan SHU tahun buku akan dibekukan sebagai bahan RAT. Tahun buku, periode SHU, dan dokumen laporan tidak dapat diubah lagi.')
                ->visible(fn (RatMeeting $record): bool => $record->isDraft())
                ->action(function (RatMeeting $record): void {
                    try {
                        app(RatMaterialService::class)->announce($record, Auth::id());
                    } catch (\Throwable $exception) {
                        Notification::make()->title('Rapat belum dapat diumumkan')->body($exception->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()->title('Rapat diumumkan dan bahan RAT dibekukan')->success()->send();
                    $this->redirect($this->getResource()::getUrl('edit', ['record' => $record]));
                }),
            Action::make('start')
                ->label('Mulai Rapat')
                ->icon('heroicon-o-play')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Mulai rapat?')
                ->modalDescription(fn (RatMeeting $record): string => $this->quorumText($record))
                ->visible(fn (RatMeeting $record): bool => $record->status === RatMeetingStatus::Announced)
                ->action(function (RatMeeting $record): void {
                    try {
                        app(RatAttendanceService::class)->start($record, Auth::id());
                    } catch (\Throwable $exception) {
                        Notification::make()->title('Rapat belum dapat dimulai')->body($exception->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()->title('Rapat dimulai')->success()->send();
                    $this->redirect($this->getResource()::getUrl('edit', ['record' => $record]));
                }),
            Action::make('adjourn')
                ->label('Tunda Rapat')
                ->icon('heroicon-o-clock')
                ->color('warning')
                ->modalHeading('Tunda rapat karena kuorum tidak tercapai')
                ->modalDescription(fn (RatMeeting $record): string => $this->quorumText($record).' Kehadiran sesi ini dicatat di berita acara lalu dikosongkan untuk rapat lanjutan.')
                ->visible(fn (RatMeeting $record): bool => $record->status === RatMeetingStatus::Announced && ! app(RatAttendanceService::class)->quorum($record)['reached'])
                ->schema([
                    DateTimePicker::make('rescheduled_at')
                        ->label('Jadwal Rapat Lanjutan')
                        ->seconds(false)
                        ->native(false)
                        ->required(),
                    Textarea::make('reason')
                        ->label('Alasan')
                        ->default('Kuorum tidak tercapai.')
                        ->required()
                        ->rows(2),
                ])
                ->action(function (RatMeeting $record, array $data): void {
                    try {
                        app(RatAttendanceService::class)->adjourn($record, Carbon::parse($data['rescheduled_at']), $data['reason']);
                    } catch (\Throwable $exception) {
                        Notification::make()->title('Rapat tidak dapat ditunda')->body($exception->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()->title('Rapat ditunda')->success()->send();
                    $this->redirect($this->getResource()::getUrl('edit', ['record' => $record]));
                }),
            Action::make('ratify')
                ->label('Sahkan Rapat')
                ->icon('heroicon-o-shield-check')
                ->color('success')
                ->modalHeading('Sahkan rapat?')
                ->modalDescription(fn (RatMeeting $record): string => $this->ratificationDescription($record))
                ->visible(fn (RatMeeting $record): bool => $record->status === RatMeetingStatus::InProgress)
                ->schema([
                    TextInput::make('chairperson_name')->label('Pimpinan Rapat')->required()->maxLength(255),
                    TextInput::make('secretary_name')->label('Notulis')->required()->maxLength(255),
                ])
                ->action(function (RatMeeting $record, array $data): void {
                    try {
                        app(RatRatificationService::class)->ratify($record, $data['chairperson_name'], $data['secretary_name'], Auth::id());
                    } catch (\Throwable $exception) {
                        Notification::make()->title('Rapat belum dapat disahkan')->body($exception->getMessage())->danger()->send();

                        return;
                    }

                    Notification::make()->title('Rapat disahkan')->success()->send();
                    $this->redirect($this->getResource()::getUrl('edit', ['record' => $record]));
                }),
            Action::make('minutes')
                ->label('Berita Acara (PDF)')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->visible(fn (RatMeeting $record): bool => $record->isRatified())
                ->url(fn (RatMeeting $record): string => route('rat-meetings.minutes', $record), shouldOpenInNewTab: true),
            Action::make('cancel')
                ->label('Batalkan Rapat')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (RatMeeting $record): bool => in_array($record->status->value, ['draft', 'announced'], true))
                ->schema([
                    Textarea::make('reason')
                        ->label('Alasan Pembatalan')
                        ->required()
                        ->rows(3),
                ])
                ->action(function (RatMeeting $record, array $data): void {
                    app(RatMaterialService::class)->cancel($record, $data['reason']);

                    Notification::make()->title('Rapat dibatalkan')->success()->send();
                    $this->redirect($this->getResource()::getUrl('index'));
                }),
            DeleteAction::make()
                ->visible(fn (RatMeeting $record): bool => $record->isDraft()),
        ];
    }

    protected function ratificationDescription(RatMeeting $meeting): string
    {
        $blockers = app(RatRatificationService::class)->blockers($meeting);

        if ($blockers !== []) {
            return implode(' ', $blockers);
        }

        $shu = $meeting->agendaItems()->where('code', RatAgendaItem::CODE_SHU)->first();
        $followUp = match (true) {
            ! $meeting->isAnnual() || ! $shu => '',
            $shu->isApproved() => ' SHU akan dibagikan ke anggota dan jurnal pembagiannya dibuat (draft).',
            default => ' Pembagian SHU ditolak sehingga SHU tidak dibagikan.',
        };

        return 'Semua mata acara sudah diputuskan.'.$followUp.' Bila laporan keuangan disetujui, tahun buku dikunci. Pengesahan tidak dapat dibatalkan.';
    }

    protected function quorumText(RatMeeting $meeting): string
    {
        $quorum = app(RatAttendanceService::class)->quorum($meeting);

        return "Hadir {$quorum['present']} dari {$quorum['eligible']} anggota berhak; kuorum membutuhkan {$quorum['required']}.";
    }
}
