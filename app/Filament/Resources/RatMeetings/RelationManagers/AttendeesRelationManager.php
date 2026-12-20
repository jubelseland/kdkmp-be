<?php

namespace App\Filament\Resources\RatMeetings\RelationManagers;

use App\Enums\RatMeetingMode;
use App\Enums\RatMeetingStatus;
use App\Models\RatMeeting;
use App\Models\RatMeetingAttendee;
use App\Services\RatAttendanceService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Daftar hadir rapat anggota: anggota yang berhak, pencatatan kehadiran, dan ringkasan kuorum.
 */
class AttendeesRelationManager extends RelationManager
{
    protected static string $relationship = 'attendees';

    protected static ?string $title = 'Daftar Hadir';

    protected static ?string $modelLabel = 'peserta';

    protected static ?string $pluralModelLabel = 'peserta';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        /** @var RatMeeting $ownerRecord */
        return ! $ownerRecord->isDraft();
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('member_name')
            ->heading('Daftar Hadir')
            ->description(fn (): string => $this->quorumSummary())
            ->defaultSort('member_number')
            ->columns([
                TextColumn::make('member_number')
                    ->label('No. Anggota')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('member_name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Kehadiran')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === RatMeetingAttendee::STATUS_PRESENT ? 'Hadir' : 'Belum hadir')
                    ->color(fn (string $state): string => $state === RatMeetingAttendee::STATUS_PRESENT ? 'success' : 'gray'),
                TextColumn::make('attendance_mode')
                    ->label('Cara Hadir')
                    ->placeholder('-'),
                TextColumn::make('checked_in_at')
                    ->label('Waktu Hadir')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Kehadiran')
                    ->options([
                        RatMeetingAttendee::STATUS_PRESENT => 'Hadir',
                        RatMeetingAttendee::STATUS_INVITED => 'Belum hadir',
                    ]),
            ])
            ->headerActions([
                Action::make('refreshInvitations')
                    ->label('Tambahkan Anggota Aktif Baru')
                    ->icon('heroicon-o-user-plus')
                    ->color('gray')
                    ->visible(fn (): bool => $this->meeting()->status === RatMeetingStatus::Announced)
                    ->requiresConfirmation()
                    ->modalDescription('Anggota aktif yang belum ada di daftar akan ditambahkan. Anggota yang sudah ada tidak berubah.')
                    ->action(function (): void {
                        $added = app(RatAttendanceService::class)->inviteEligibleMembers($this->meeting());

                        Notification::make()->title("{$added} anggota ditambahkan ke daftar hadir")->success()->send();
                    }),
            ])
            ->recordActions([
                Action::make('checkIn')
                    ->label('Hadir')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->visible(fn (RatMeetingAttendee $record): bool => $this->attendanceOpen() && ! $record->isPresent())
                    ->schema(fn (): array => $this->modeField())
                    ->action(fn (RatMeetingAttendee $record, array $data) => $this->checkIn(collect([$record]), $data)),
                Action::make('undoCheckIn')
                    ->label('Batalkan Hadir')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('gray')
                    ->visible(fn (RatMeetingAttendee $record): bool => $this->attendanceOpen() && $record->isPresent())
                    ->requiresConfirmation()
                    ->action(function (RatMeetingAttendee $record): void {
                        app(RatAttendanceService::class)->undoCheckIn($record);
                        Notification::make()->title('Kehadiran dibatalkan')->success()->send();
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('bulkCheckIn')
                    ->label('Tandai Hadir')
                    ->icon('heroicon-o-check')
                    ->visible(fn (): bool => $this->attendanceOpen())
                    ->schema(fn (): array => $this->modeField())
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records, array $data) => $this->checkIn($records, $data)),
            ]);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, RatMeetingAttendee>  $records
     * @param  array<string, mixed>  $data
     */
    protected function checkIn(\Illuminate\Support\Collection $records, array $data): void
    {
        $mode = isset($data['attendance_mode']) ? RatMeetingMode::from($data['attendance_mode'] instanceof RatMeetingMode ? $data['attendance_mode']->value : $data['attendance_mode']) : null;
        $service = app(RatAttendanceService::class);

        try {
            foreach ($records as $record) {
                $service->checkIn($record, $mode, Auth::id());
            }
        } catch (\Throwable $exception) {
            Notification::make()->title('Kehadiran gagal dicatat')->body($exception->getMessage())->danger()->send();

            return;
        }

        Notification::make()->title($records->count().' peserta dicatat hadir')->success()->send();
    }

    /**
     * Pilihan cara hadir hanya untuk rapat hibrida; rapat lain mengikuti cara pelaksanaannya.
     *
     * @return array<int, Select>
     */
    protected function modeField(): array
    {
        if ($this->meeting()->mode !== RatMeetingMode::Hybrid) {
            return [];
        }

        return [
            Select::make('attendance_mode')
                ->label('Cara Hadir')
                ->options([
                    RatMeetingMode::InPerson->value => RatMeetingMode::InPerson->getLabel(),
                    RatMeetingMode::Online->value => RatMeetingMode::Online->getLabel(),
                ])
                ->default(RatMeetingMode::InPerson->value)
                ->required(),
        ];
    }

    protected function quorumSummary(): string
    {
        $quorum = app(RatAttendanceService::class)->quorum($this->meeting());

        $threshold = $quorum['percentage'] === null
            ? 'rapat lanjutan tanpa batas minimum'
            : 'lebih dari '.rtrim(rtrim(number_format($quorum['percentage'], 2, ',', '.'), '0'), ',').'%';

        $session = $quorum['session'] > 1 ? ' Rapat lanjutan ke-'.($quorum['session'] - 1).'.' : '';

        return sprintf(
            'Hadir %d dari %d anggota berhak (tatap muka %d, daring %d). Kuorum %s: dibutuhkan %d. %s%s',
            $quorum['present'],
            $quorum['eligible'],
            $quorum['in_person'],
            $quorum['online'],
            $threshold,
            $quorum['required'],
            $quorum['reached'] ? 'Kuorum tercapai.' : 'Kuorum belum tercapai.',
            $session,
        );
    }

    protected function attendanceOpen(): bool
    {
        return in_array($this->meeting()->status, [RatMeetingStatus::Announced, RatMeetingStatus::InProgress], true);
    }

    protected function meeting(): RatMeeting
    {
        /** @var RatMeeting */
        return $this->getOwnerRecord();
    }
}
