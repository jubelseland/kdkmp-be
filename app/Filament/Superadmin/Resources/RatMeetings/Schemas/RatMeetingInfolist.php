<?php

namespace App\Filament\Superadmin\Resources\RatMeetings\Schemas;

use App\Models\RatAgendaItem;
use App\Models\RatMeeting;
use App\Services\RatAttendanceService;
use App\Services\RatRatificationService;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class RatMeetingInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Rapat')->schema([
                Grid::make(3)->schema([
                    TextEntry::make('cooperative.name')->label('Koperasi'),
                    TextEntry::make('title')->label('Nama Rapat'),
                    TextEntry::make('status')->label('Status')->badge(),
                    TextEntry::make('meeting_type')->label('Jenis')->badge(),
                    TextEntry::make('fiscal_year')->label('Tahun Buku'),
                    TextEntry::make('mode')->label('Pelaksanaan'),
                    TextEntry::make('scheduled_at')->label('Jadwal')->dateTime('d/m/Y H:i'),
                    TextEntry::make('location')->label('Tempat')->placeholder('-'),
                    TextEntry::make('meeting_date')->label('Tanggal Rapat Berlangsung')->date('d/m/Y')->placeholder('-'),
                ]),
            ]),
            Section::make('Kehadiran dan Kuorum')->schema([
                TextEntry::make('attendance_summary')
                    ->hiddenLabel()
                    ->state(function (RatMeeting $record): string {
                        $quorum = app(RatAttendanceService::class)->quorum($record);

                        return "Hadir {$quorum['present']} dari {$quorum['eligible']} anggota berhak (tatap muka {$quorum['in_person']}, daring {$quorum['online']}). "
                            .($quorum['reached'] ? 'Kuorum tercapai.' : 'Kuorum belum tercapai.');
                    }),
            ]),
            Section::make('Pengesahan')
                ->visible(fn (RatMeeting $record): bool => $record->isRatified())
                ->schema([
                    Grid::make(2)->schema([
                        TextEntry::make('chairperson_name')->label('Pimpinan Rapat'),
                        TextEntry::make('secretary_name')->label('Notulis'),
                        TextEntry::make('ratified_at')->label('Disahkan')->dateTime('d/m/Y H:i'),
                        TextEntry::make('shu_outcome')
                            ->label('Pembagian SHU')
                            ->state(fn (RatMeeting $record): string => self::shuOutcomeLabel($record)),
                    ]),
                ]),
            Section::make('Mata Acara dan Keputusan')->schema([
                RepeatableEntry::make('agendaItems')
                    ->hiddenLabel()
                    ->schema([
                        TextEntry::make('title')->label('Mata Acara')->weight('medium'),
                        TextEntry::make('decision')
                            ->label('Keputusan')
                            ->state(fn (RatAgendaItem $record): string => self::decisionLabel($record)),
                        TextEntry::make('minutes')->label('Notulen')->placeholder('-')->columnSpanFull(),
                    ])
                    ->columns(2),
            ]),
        ]);
    }

    private static function decisionLabel(RatAgendaItem $item): string
    {
        if (! $item->requires_decision) {
            return 'Tidak memerlukan keputusan';
        }

        if (! $item->isDecided()) {
            return 'Belum diputuskan';
        }

        $method = $item->decision_method === RatAgendaItem::METHOD_VOTING
            ? "pemungutan suara (setuju {$item->votes_for}, tidak setuju {$item->votes_against}, abstain {$item->votes_abstain}; hadir {$item->present_count})"
            : 'musyawarah mufakat';

        return "{$item->resultLabel()} melalui {$method}";
    }

    private static function shuOutcomeLabel(RatMeeting $meeting): string
    {
        $outcome = $meeting->ratification_outcome['shu'] ?? [];

        return match ($outcome['status'] ?? null) {
            RatRatificationService::SHU_DISTRIBUTED => 'Disetujui dan dibagikan kepada '.($outcome['members_paid'] ?? 0).' anggota',
            RatRatificationService::SHU_ALREADY_DISTRIBUTED => 'Disetujui (sudah dibagikan sebelumnya)',
            RatRatificationService::SHU_REJECTED => 'Ditolak rapat; SHU tidak dibagikan',
            RatRatificationService::SHU_NO_AMOUNT => 'Disetujui; tidak ada SHU untuk dibagikan',
            default => 'Tidak dibahas dalam rapat ini',
        };
    }
}
