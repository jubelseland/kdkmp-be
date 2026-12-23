<?php

namespace App\Filament\Resources\RatMeetings\RelationManagers;

use App\Enums\RatMeetingStatus;
use App\Models\RatAgendaItem;
use App\Models\RatMeeting;
use App\Services\RatAgendaService;
use App\Services\RatAttendanceService;
use App\Services\RatVotingService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

/**
 * Mata acara rapat anggota: disusun selama draf, lalu keputusan dan notulennya dicatat saat rapat berlangsung.
 */
class AgendaItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'agendaItems';

    protected static ?string $title = 'Mata Acara';

    protected static ?string $modelLabel = 'mata acara';

    protected static ?string $pluralModelLabel = 'mata acara';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')
                ->label('Mata Acara')
                ->required()
                ->maxLength(255)
                ->columnSpanFull(),
            Textarea::make('description')
                ->label('Keterangan')
                ->rows(2)
                ->columnSpanFull(),
            Toggle::make('requires_decision')
                ->label('Memerlukan keputusan')
                ->live(),
            Toggle::make('is_special_decision')
                ->label('Keputusan khusus (mis. perubahan AD/ART)')
                ->helperText('Disetujui bila suara setuju mencapai ambang dari anggota yang hadir.')
                ->visible(fn (Get $get): bool => (bool) $get('requires_decision'))
                ->live(),
            TextInput::make('special_threshold_percentage')
                ->label('Ambang Persetujuan (%)')
                ->numeric()
                ->minValue(50)
                ->maxValue(100)
                ->default(RatAgendaItem::DEFAULT_SPECIAL_THRESHOLD)
                ->suffix('%')
                ->visible(fn (Get $get): bool => (bool) $get('requires_decision') && (bool) $get('is_special_decision'))
                ->required(fn (Get $get): bool => (bool) $get('requires_decision') && (bool) $get('is_special_decision')),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            ->heading('Mata Acara')
            ->description(fn (): ?string => $this->summary())
            ->defaultSort('order')
            ->reorderable('order', fn (): bool => $this->meeting()->isDraft())
            ->poll(fn (): ?string => $this->meeting()->agendaItems()->where('voting_status', RatAgendaItem::VOTING_OPEN)->exists() ? '10s' : null)
            ->paginated(false)
            ->columns([
                TextColumn::make('order')
                    ->label('No.')
                    ->width('1%'),
                TextColumn::make('title')
                    ->label('Mata Acara')
                    ->description(fn (RatAgendaItem $record): ?string => $record->is_special_decision
                        ? 'Keputusan khusus: setuju minimal '.rtrim(rtrim(number_format((float) $record->special_threshold_percentage, 2, ',', '.'), '0'), ',').'% dari yang hadir'
                        : null)
                    ->wrap(),
                IconColumn::make('requires_decision')
                    ->label('Keputusan')
                    ->boolean(),
                TextColumn::make('result')
                    ->label('Hasil')
                    ->badge()
                    ->formatStateUsing(fn (RatAgendaItem $record): ?string => $record->resultLabel())
                    ->color(fn (?string $state): string => $state === RatAgendaItem::RESULT_APPROVED ? 'success' : 'danger')
                    ->placeholder(fn (RatAgendaItem $record): string => $record->requires_decision ? 'Belum diputuskan' : '-'),
                TextColumn::make('decision_method')
                    ->label('Cara')
                    ->formatStateUsing(fn (RatAgendaItem $record): string => $record->decision_method === RatAgendaItem::METHOD_VOTING
                        ? "Suara: setuju {$record->votes_for}, tidak {$record->votes_against}, abstain {$record->votes_abstain} (hadir {$record->present_count})"
                        : 'Musyawarah mufakat')
                    ->placeholder('-')
                    ->wrap(),
                TextColumn::make('minutes')
                    ->label('Notulen')
                    ->limit(60)
                    ->placeholder('-')
                    ->toggleable(),
            ])
            ->headerActions([
                Action::make('fillDefaultAgenda')
                    ->label('Isi Mata Acara Bawaan RAT')
                    ->icon('heroicon-o-list-bullet')
                    ->color('gray')
                    ->visible(fn (): bool => $this->meeting()->isDraft() && $this->meeting()->isAnnual() && ! $this->meeting()->agendaItems()->exists())
                    ->action(function (): void {
                        $count = app(RatAgendaService::class)->createDefaultAgenda($this->meeting());
                        Notification::make()->title("{$count} mata acara bawaan ditambahkan")->success()->send();
                    }),
                CreateAction::make()
                    ->label('Tambah Mata Acara')
                    ->visible(fn (): bool => $this->meeting()->isDraft())
                    ->mutateDataUsing(fn (array $data): array => [
                        ...$data,
                        'order' => (int) $this->meeting()->agendaItems()->max('order') + 1,
                    ]),
            ])
            ->recordActions([
                Action::make('decide')
                    ->label(fn (RatAgendaItem $record): string => $record->isDecided() ? 'Ubah Keputusan' : 'Catat Keputusan')
                    ->icon('heroicon-o-check-badge')
                    ->color('primary')
                    ->visible(fn (RatAgendaItem $record): bool => $this->inProgress() && $record->requires_decision && ! $record->isVotingOpen())
                    ->modalHeading(fn (RatAgendaItem $record): string => "Keputusan: {$record->title}")
                    ->fillForm(fn (RatAgendaItem $record): array => [
                        'method' => $record->decision_method ?? RatAgendaItem::METHOD_CONSENSUS,
                        'result' => $record->result,
                        'votes_for' => $record->votes_for,
                        'votes_against' => $record->votes_against,
                        'votes_abstain' => $record->votes_abstain,
                        'minutes' => $record->minutes,
                    ])
                    ->schema(fn (RatAgendaItem $record): array => $this->decisionFields($record))
                    ->action(function (RatAgendaItem $record, array $data): void {
                        try {
                            $decided = app(RatAgendaService::class)->recordDecision($record, $data, Auth::id());
                        } catch (\Throwable $exception) {
                            Notification::make()->title('Keputusan gagal dicatat')->body($exception->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()->title("Mata acara {$decided->resultLabel()}")->success()->send();
                    }),
                Action::make('openVoting')
                    ->label('Buka Voting')
                    ->icon('heroicon-o-hand-raised')
                    ->color('success')
                    ->visible(fn (RatAgendaItem $record): bool => $this->inProgress() && $record->requires_decision && ! $record->isDecided() && ! $record->isVotingOpen())
                    ->requiresConfirmation()
                    ->modalHeading('Buka voting elektronik?')
                    ->modalDescription('Anggota yang sudah hadir dapat memberikan suara rahasia lewat aplikasi. Hanya satu mata acara yang dapat dibuka dalam satu waktu.')
                    ->action(fn (RatAgendaItem $record) => $this->runVotingAction('Voting dibuka', fn () => app(RatVotingService::class)->open($record))),
                Action::make('closeVoting')
                    ->label('Tutup Voting')
                    ->icon('heroicon-o-lock-closed')
                    ->color('warning')
                    ->visible(fn (RatAgendaItem $record): bool => $this->inProgress() && $record->isVotingOpen())
                    ->requiresConfirmation()
                    ->modalHeading('Tutup voting dan catat keputusan?')
                    ->modalDescription(function (RatAgendaItem $record): string {
                        $turnout = app(RatVotingService::class)->turnout($record);

                        return "{$turnout['voted']} dari {$turnout['present']} anggota hadir sudah memberikan suara. Keputusan dicatat otomatis dari suara yang masuk.";
                    })
                    ->action(fn (RatAgendaItem $record) => $this->runVotingAction('Voting ditutup dan keputusan dicatat', fn () => app(RatVotingService::class)->close($record, Auth::id()))),
                Action::make('cancelVoting')
                    ->label('Batalkan Voting')
                    ->icon('heroicon-o-x-circle')
                    ->color('gray')
                    ->visible(fn (RatAgendaItem $record): bool => $this->inProgress() && $record->isVotingOpen())
                    ->requiresConfirmation()
                    ->modalHeading('Batalkan voting?')
                    ->modalDescription('Semua suara yang sudah masuk dibuang dan anggota dapat memilih ulang bila voting dibuka kembali.')
                    ->action(fn (RatAgendaItem $record) => $this->runVotingAction('Voting dibatalkan', fn () => app(RatVotingService::class)->cancel($record))),
                Action::make('minutes')
                    ->label('Notulen')
                    ->icon('heroicon-o-pencil-square')
                    ->color('gray')
                    ->visible(fn (RatAgendaItem $record): bool => $this->inProgress() && ! $record->requires_decision)
                    ->fillForm(fn (RatAgendaItem $record): array => ['minutes' => $record->minutes])
                    ->schema([
                        Textarea::make('minutes')->label('Notulen')->rows(5),
                    ])
                    ->action(function (RatAgendaItem $record, array $data): void {
                        app(RatAgendaService::class)->recordMinutes($record, $data['minutes'] ?? null);
                        Notification::make()->title('Notulen disimpan')->success()->send();
                    }),
                EditAction::make()
                    ->visible(fn (): bool => $this->meeting()->isDraft()),
                DeleteAction::make()
                    ->visible(fn (): bool => $this->meeting()->isDraft()),
            ]);
    }

    /**
     * @return array<int, mixed>
     */
    protected function decisionFields(RatAgendaItem $item): array
    {
        $present = app(RatAttendanceService::class)->quorum($this->meeting())['present'];
        $isVoting = fn (Get $get): bool => $get('method') === RatAgendaItem::METHOD_VOTING;

        $rule = $item->is_special_decision
            ? 'Keputusan khusus: disetujui bila suara setuju minimal '.app(RatAgendaService::class)->requiredSpecialVotes($item, $present)." dari {$present} anggota yang hadir."
            : "Disetujui bila suara setuju lebih banyak dari tidak setuju. Anggota hadir: {$present}.";

        return [
            Radio::make('method')
                ->label('Cara Pengambilan Keputusan')
                ->options([
                    RatAgendaItem::METHOD_CONSENSUS => 'Musyawarah mufakat',
                    RatAgendaItem::METHOD_VOTING => 'Pemungutan suara',
                ])
                ->required()
                ->live(),
            Radio::make('result')
                ->label('Hasil Musyawarah')
                ->options([
                    RatAgendaItem::RESULT_APPROVED => 'Disetujui',
                    RatAgendaItem::RESULT_REJECTED => 'Ditolak',
                ])
                ->visible(fn (Get $get): bool => ! $isVoting($get))
                ->required(fn (Get $get): bool => ! $isVoting($get)),
            Text::make($rule)
                ->visible($isVoting),
            Grid::make(3)
                ->visible($isVoting)
                ->schema([
                    TextInput::make('votes_for')->label('Setuju')->integer()->minValue(0)->required($isVoting),
                    TextInput::make('votes_against')->label('Tidak Setuju')->integer()->minValue(0)->required($isVoting),
                    TextInput::make('votes_abstain')->label('Abstain')->integer()->minValue(0)->default(0),
                ]),
            Textarea::make('minutes')
                ->label('Notulen')
                ->rows(4),
        ];
    }

    protected function summary(): ?string
    {
        $meeting = $this->meeting();

        if ($meeting->isDraft()) {
            return 'Susunan mata acara dapat diubah dan diurutkan selama rapat masih draf.';
        }

        $pending = app(RatAgendaService::class)->pendingDecisions($meeting)->count();

        if ($meeting->status !== RatMeetingStatus::InProgress) {
            return 'Keputusan dapat dicatat setelah rapat dimulai.';
        }

        return $pending > 0 ? "{$pending} mata acara belum diputuskan." : 'Semua mata acara yang memerlukan keputusan sudah diputuskan.';
    }

    protected function runVotingAction(string $successTitle, \Closure $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $exception) {
            Notification::make()->title('Aksi voting gagal')->body($exception->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title($successTitle)->success()->send();
    }

    protected function inProgress(): bool
    {
        return $this->meeting()->status === RatMeetingStatus::InProgress;
    }

    protected function meeting(): RatMeeting
    {
        /** @var RatMeeting */
        return $this->getOwnerRecord();
    }
}
