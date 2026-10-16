<?php

namespace App\Filament\Resources\MonitoringResults\RelationManagers;

use App\Enums\FollowUpSubmissionStatus;
use App\Enums\MonitoringAspect;
use App\Models\CooperativeMonitoringFinding;
use App\Models\User;
use App\Rules\SecureMixedUpload;
use App\Services\Pimpinan\FollowUpSubmissionService;
use App\Support\UploadHelper;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

/**
 * Rekomendasi hasil monitoring di panel koperasi: koperasi mengunggah bukti tindak lanjut,
 * dinas yang memverifikasi.
 */
class FindingsRelationManager extends RelationManager
{
    protected static string $relationship = 'findings';

    protected static ?string $title = 'Temuan & Rekomendasi';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Auth::user()?->can('view', $ownerRecord) ?? false;
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Temuan & Rekomendasi')
            ->description('Unggah bukti tindak lanjut untuk setiap rekomendasi. Rekomendasi dinyatakan selesai setelah diverifikasi Dinas.')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('latestSubmission'))
            ->columns([
                TextColumn::make('aspect')
                    ->label('Aspek')
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (MonitoringAspect $state): string => $state->label()),
                TextColumn::make('finding')
                    ->label('Temuan')
                    ->wrap(),
                TextColumn::make('recommendation')
                    ->label('Rekomendasi')
                    ->wrap(),
                TextColumn::make('follow_up_status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (CooperativeMonitoringFinding $record): string => self::statusFor($record)['label'])
                    ->color(fn (CooperativeMonitoringFinding $record): string => self::statusFor($record)['color'])
                    ->description(fn (CooperativeMonitoringFinding $record): ?string => ! $record->isDone()
                        && $record->latestSubmission?->status === FollowUpSubmissionStatus::Rejected
                        && filled($record->latestSubmission->review_notes)
                            ? 'Catatan Dinas: '.$record->latestSubmission->review_notes
                            : null)
                    ->wrap(),
                TextColumn::make('latest_submission')
                    ->label('Pengajuan Terakhir')
                    ->state(fn (CooperativeMonitoringFinding $record): ?string => $record->latestSubmission?->submitted_at?->translatedFormat('d M Y H:i'))
                    ->placeholder('Belum ada'),
            ])
            ->recordActions([
                Action::make('submitEvidence')
                    ->label(fn (CooperativeMonitoringFinding $record): string => $record->latestSubmission?->status === FollowUpSubmissionStatus::Rejected
                        ? 'Unggah ulang bukti'
                        : 'Unggah bukti')
                    ->icon(Heroicon::OutlinedArrowUpTray)
                    ->color('primary')
                    ->visible(fn (CooperativeMonitoringFinding $record): bool => $this->currentUserCanSubmit($record))
                    ->modalHeading('Unggah bukti tindak lanjut')
                    ->modalDescription(fn (CooperativeMonitoringFinding $record): string => 'Rekomendasi: '.$record->recommendation)
                    ->modalSubmitActionLabel('Kirim ke Dinas')
                    ->schema([
                        FileUpload::make('file_paths')
                            ->label('File bukti')
                            ->helperText('Boleh lebih dari satu file (maks. 5). Format PDF, JPG, atau PNG, maks. 5MB per file.')
                            ->multiple()
                            ->maxFiles(5)
                            ->required()
                            ->directory('cooperatives/monitoring-findings/submissions')
                            ->disk('s3-proxy')
                            ->visibility('public')
                            ->getUploadedFileUsing(UploadHelper::getUploadedFileUsingMediaRoute())
                            ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])
                            ->rules([new SecureMixedUpload])
                            ->maxSize(5120)
                            ->storeFileNamesIn('file_names'),
                        Textarea::make('notes')
                            ->label('Keterangan tindak lanjut')
                            ->placeholder('Jelaskan tindak lanjut yang sudah dilakukan.')
                            ->required()
                            ->rows(4)
                            ->maxLength(2000),
                    ])
                    ->action(function (CooperativeMonitoringFinding $record, array $data): void {
                        try {
                            app(FollowUpSubmissionService::class)->submit(
                                Auth::user(),
                                $record,
                                array_values((array) ($data['file_paths'] ?? [])),
                                (array) ($data['file_names'] ?? []),
                                (string) ($data['notes'] ?? ''),
                            );
                        } catch (InvalidArgumentException $exception) {
                            Notification::make()
                                ->title('Bukti tidak terkirim')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('Bukti terkirim')
                            ->body('Menunggu verifikasi Dinas.')
                            ->success()
                            ->send();
                    }),
                Action::make('submissionHistory')
                    ->label('Riwayat')
                    ->icon(Heroicon::OutlinedClock)
                    ->color('gray')
                    ->visible(fn (CooperativeMonitoringFinding $record): bool => $record->latestSubmission !== null)
                    ->modalHeading('Riwayat pengajuan bukti')
                    ->modalContent(fn (CooperativeMonitoringFinding $record) => view('filament.monitoring.finding-submissions', [
                        'submissions' => $record->submissions()->with(['submittedBy:id,name', 'reviewedBy:id,name'])->get(),
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup'),
            ])
            ->defaultSort('sort')
            ->paginated(false)
            ->emptyStateHeading('Tidak ada temuan')
            ->emptyStateIcon(Heroicon::OutlinedCheckCircle);
    }

    /**
     * Status dari sisi koperasi: selesai (diverifikasi) > menunggu verifikasi > ditolak > terlambat > belum selesai.
     *
     * @return array{label: string, color: string}
     */
    public static function statusFor(CooperativeMonitoringFinding $finding): array
    {
        if ($finding->isDone()) {
            return ['label' => 'Selesai', 'color' => 'success'];
        }

        $latest = $finding->latestSubmission;

        if ($latest?->status === FollowUpSubmissionStatus::Pending) {
            return ['label' => FollowUpSubmissionStatus::Pending->label(), 'color' => FollowUpSubmissionStatus::Pending->color()];
        }

        if ($latest?->status === FollowUpSubmissionStatus::Rejected) {
            return ['label' => 'Ditolak, unggah ulang', 'color' => 'danger'];
        }

        if ($finding->isOverdue()) {
            return ['label' => 'Terlambat', 'color' => 'danger'];
        }

        return ['label' => 'Belum selesai', 'color' => 'warning'];
    }

    private function currentUserCanSubmit(CooperativeMonitoringFinding $finding): bool
    {
        $user = Auth::user();

        return $user instanceof User && app(FollowUpSubmissionService::class)->canSubmit($user, $finding);
    }
}
