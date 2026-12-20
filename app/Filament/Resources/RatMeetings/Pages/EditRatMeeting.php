<?php

namespace App\Filament\Resources\RatMeetings\Pages;

use App\Enums\RatMeetingStatus;
use App\Filament\Concerns\HasHubResourceBreadcrumb;
use App\Filament\Resources\RatMeetings\RatMeetingResource;
use App\Models\RatMeeting;
use App\Services\RatAttendanceService;
use App\Services\RatMaterialService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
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

    protected function quorumText(RatMeeting $meeting): string
    {
        $quorum = app(RatAttendanceService::class)->quorum($meeting);

        return "Hadir {$quorum['present']} dari {$quorum['eligible']} anggota berhak; kuorum membutuhkan {$quorum['required']}.";
    }
}
