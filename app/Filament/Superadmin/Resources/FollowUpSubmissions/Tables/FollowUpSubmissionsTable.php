<?php

namespace App\Filament\Superadmin\Resources\FollowUpSubmissions\Tables;

use App\Enums\FollowUpSubmissionStatus;
use App\Enums\MonitoringAspect;
use App\Filament\Resources\Cooperatives\Resources\Monitorings\MonitoringResource;
use App\Models\CooperativeMonitoringFindingSubmission;
use App\Models\User;
use App\Services\Pimpinan\FollowUpSubmissionService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class FollowUpSubmissionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('submitted_at')
                    ->label('Dikirim')
                    ->dateTime('d M Y H:i')
                    ->description(fn (CooperativeMonitoringFindingSubmission $record): ?string => $record->isPending()
                        ? 'Menunggu '.$record->submitted_at->diffForHumans(syntax: true)
                        : null)
                    ->sortable(),
                TextColumn::make('finding.monitoring.cooperative.name')
                    ->label('KDKMP')
                    ->description(fn (CooperativeMonitoringFindingSubmission $record): ?string => $record->finding?->monitoring?->cooperative?->village?->district?->name)
                    ->searchable()
                    ->weight('medium'),
                TextColumn::make('period_label')
                    ->label('Periode')
                    ->state(fn (CooperativeMonitoringFindingSubmission $record): ?string => $record->finding?->monitoring?->reportingPeriod?->label())
                    ->toggleable(),
                TextColumn::make('finding.aspect')
                    ->label('Aspek')
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (?MonitoringAspect $state): ?string => $state?->label())
                    ->toggleable(),
                TextColumn::make('finding.recommendation')
                    ->label('Rekomendasi')
                    ->wrap()
                    ->limit(120),
                TextColumn::make('notes')
                    ->label('Keterangan Koperasi')
                    ->wrap()
                    ->limit(160),
                TextColumn::make('files')
                    ->label('Bukti')
                    ->state(fn (CooperativeMonitoringFindingSubmission $record): array => array_map(
                        fn (array $file): string => '<a href="'.e($file['url']).'" target="_blank" rel="noopener" class="text-primary-600 hover:underline dark:text-primary-400">'.e($file['name']).'</a>',
                        $record->files(),
                    ))
                    ->html()
                    ->listWithLineBreaks(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (FollowUpSubmissionStatus $state): string => $state->label())
                    ->color(fn (FollowUpSubmissionStatus $state): string => $state->color())
                    ->description(fn (CooperativeMonitoringFindingSubmission $record): ?string => $record->reviewedBy?->name),
                TextColumn::make('review_notes')
                    ->label('Catatan Verifikasi')
                    ->wrap()
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('cooperative')
                    ->label('KDKMP')
                    ->relationship('finding.monitoring.cooperative', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('aspect')
                    ->label('Aspek')
                    ->options(MonitoringAspect::options())
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null)
                        ? $query
                        : $query->whereHas('finding', fn (Builder $findingQuery): Builder => $findingQuery->where('aspect', $data['value']))),
            ])
            ->recordActions([
                Action::make('accept')
                    ->label('Terima')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->visible(fn (CooperativeMonitoringFindingSubmission $record): bool => $record->isPending())
                    ->modalHeading('Terima bukti tindak lanjut')
                    ->modalDescription('Rekomendasi akan ditandai Selesai dengan tanggal selesai = tanggal koperasi mengirim bukti.')
                    ->modalSubmitActionLabel('Terima')
                    ->schema([
                        Textarea::make('review_notes')
                            ->label('Catatan (opsional)')
                            ->rows(3)
                            ->maxLength(2000),
                    ])
                    ->action(fn (CooperativeMonitoringFindingSubmission $record, array $data) => self::review(
                        fn (FollowUpSubmissionService $service, User $reviewer) => $service->accept($reviewer, $record, $data['review_notes'] ?? null),
                        'Bukti diterima',
                        'Rekomendasi ditandai selesai.',
                    )),
                Action::make('reject')
                    ->label('Tolak')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->visible(fn (CooperativeMonitoringFindingSubmission $record): bool => $record->isPending())
                    ->modalHeading('Tolak bukti tindak lanjut')
                    ->modalDescription('Koperasi akan melihat catatan ini dan bisa mengunggah ulang bukti.')
                    ->modalSubmitActionLabel('Tolak')
                    ->schema([
                        Textarea::make('review_notes')
                            ->label('Alasan penolakan')
                            ->placeholder('Jelaskan apa yang perlu diperbaiki atau dilengkapi koperasi.')
                            ->required()
                            ->rows(3)
                            ->maxLength(2000),
                    ])
                    ->action(fn (CooperativeMonitoringFindingSubmission $record, array $data) => self::review(
                        fn (FollowUpSubmissionService $service, User $reviewer) => $service->reject($reviewer, $record, (string) $data['review_notes']),
                        'Bukti ditolak',
                        'Koperasi dapat mengunggah ulang bukti.',
                    )),
                Action::make('viewMonitoring')
                    ->label('Monitoring')
                    ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->color('gray')
                    ->url(fn (CooperativeMonitoringFindingSubmission $record): ?string => $record->finding?->monitoring === null
                        ? null
                        : MonitoringResource::getUrl('view', [
                            'cooperative' => $record->finding->monitoring->cooperative_id,
                            'record' => $record->finding->monitoring,
                        ])),
            ])
            ->defaultSort('submitted_at', 'asc')
            ->emptyStateHeading('Tidak ada bukti yang perlu diverifikasi')
            ->emptyStateIcon(Heroicon::OutlinedInboxArrowDown);
    }

    /**
     * @param  callable(FollowUpSubmissionService, User): mixed  $operation
     */
    private static function review(callable $operation, string $successTitle, string $successBody): void
    {
        $reviewer = Auth::user();

        try {
            if (! $reviewer instanceof User) {
                throw new InvalidArgumentException('Sesi tidak valid.');
            }

            $operation(app(FollowUpSubmissionService::class), $reviewer);
        } catch (InvalidArgumentException $exception) {
            Notification::make()
                ->title('Verifikasi gagal')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return;
        }

        Notification::make()
            ->title($successTitle)
            ->body($successBody)
            ->success()
            ->send();
    }
}
