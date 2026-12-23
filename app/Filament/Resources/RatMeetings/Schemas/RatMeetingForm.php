<?php

namespace App\Filament\Resources\RatMeetings\Schemas;

use App\Enums\RatMeetingMode;
use App\Enums\RatMeetingType;
use App\Models\RatMeeting;
use App\Services\RatReadinessService;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;

/**
 * Form rapat anggota dalam bentuk wizard: Rapat → Dokumen → Kuorum → Kesiapan dan Bahan.
 * Saat menyunting, langkah dapat dilompati agar pengurus langsung ke bagian yang perlu diubah.
 */
class RatMeetingForm
{
    public static function configure(Schema $schema): Schema
    {
        $isFrozen = fn (?RatMeeting $record): bool => $record !== null && ! $record->isDraft();

        return $schema
            ->components([
                Wizard::make([
                    self::meetingStep($isFrozen),
                    self::documentsStep($isFrozen),
                    self::quorumStep($isFrozen),
                    self::readinessStep(),
                ])
                    ->skippable(fn (?RatMeeting $record): bool => $record !== null)
                    ->persistStepInQueryString()
                    ->columnSpanFull(),
            ]);
    }

    protected static function meetingStep(\Closure $isFrozen): Step
    {
        return Step::make('meeting')
            ->label('Rapat')
            ->description('Jenis, jadwal, dan tempat')
            ->icon('heroicon-o-user-group')
            ->completedIcon('heroicon-o-check-circle')
            ->schema([
                Grid::make(3)->schema([
                    Select::make('meeting_type')
                        ->label('Jenis Rapat')
                        ->options(RatMeetingType::class)
                        ->default(RatMeetingType::Annual)
                        ->required()
                        ->live()
                        ->disabled($isFrozen),
                    TextInput::make('fiscal_year')
                        ->label('Tahun Buku')
                        ->numeric()
                        ->rules(['digits:4'])
                        ->default(fn (): int => now()->year - 1)
                        ->required()
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn ($state, $set, Get $get) => blank($get('title')) || str_starts_with((string) $get('title'), 'RAT Tahun Buku')
                            ? $set('title', "RAT Tahun Buku {$state}")
                            : null)
                        ->disabled($isFrozen),
                    Select::make('mode')
                        ->label('Pelaksanaan')
                        ->options(RatMeetingMode::class)
                        ->default(RatMeetingMode::InPerson)
                        ->required()
                        ->live(),
                ]),
                TextInput::make('title')
                    ->label('Nama Rapat')
                    ->default(fn (): string => 'RAT Tahun Buku '.(now()->year - 1))
                    ->required()
                    ->maxLength(255),
                Grid::make(2)->schema([
                    DateTimePicker::make('scheduled_at')
                        ->label('Waktu Rapat')
                        ->seconds(false)
                        ->native(false)
                        ->required(),
                    TextInput::make('location')
                        ->label('Tempat')
                        ->maxLength(255)
                        ->hidden(fn (Get $get): bool => self::modeOf($get('mode')) === RatMeetingMode::Online),
                ]),
                TextInput::make('online_url')
                    ->label('Tautan Rapat Daring')
                    ->url()
                    ->maxLength(255)
                    ->hidden(fn (Get $get): bool => self::modeOf($get('mode')) === RatMeetingMode::InPerson),
                Textarea::make('notes')
                    ->label('Catatan')
                    ->rows(3),
            ]);
    }

    protected static function documentsStep(\Closure $isFrozen): Step
    {
        $isAnnual = fn (Get $get): bool => self::typeOf($get('meeting_type')) === RatMeetingType::Annual;

        return Step::make('documents')
            ->label('Dokumen')
            ->description('Laporan pengurus dan pengawas')
            ->icon('heroicon-o-document-text')
            ->completedIcon('heroicon-o-check-circle')
            ->schema([
                Text::make('Rapat anggota luar biasa tidak memerlukan dokumen laporan tahunan.')
                    ->visible(fn (Get $get): bool => ! $isAnnual($get)),
                Text::make('Dokumen dibekukan bersama bahan RAT saat rapat diumumkan. Format PDF, maksimal 25 MB.')
                    ->visible($isAnnual),
                Grid::make(3)
                    ->visible($isAnnual)
                    ->schema([
                        self::documentUpload('board_report_path', 'Laporan Pertanggungjawaban Pengurus', $isFrozen),
                        self::documentUpload('supervisor_report_path', 'Laporan Hasil Pengawasan', $isFrozen),
                        self::documentUpload('work_plan_path', 'Rencana Kerja dan RAPB Tahun Berikutnya', $isFrozen),
                    ]),
            ]);
    }

    protected static function quorumStep(\Closure $isFrozen): Step
    {
        return Step::make('quorum')
            ->label('Kuorum')
            ->description('Syarat sah rapat')
            ->icon('heroicon-o-scale')
            ->completedIcon('heroicon-o-check-circle')
            ->schema([
                Text::make('Sesuaikan dengan AD/ART koperasi. Kehadiran daring dihitung sama dengan kehadiran tatap muka.'),
                Grid::make(2)->schema([
                    TextInput::make('quorum_percentage')
                        ->label('Kuorum Rapat (%)')
                        ->helperText('Rapat sah bila yang hadir lebih dari persentase ini dari anggota yang berhak. Umumnya 50%.')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(100)
                        ->default(50)
                        ->suffix('%')
                        ->required()
                        ->disabled($isFrozen),
                    TextInput::make('adjourned_quorum_percentage')
                        ->label('Kuorum Rapat Lanjutan (%)')
                        ->helperText('Berlaku bila rapat ditunda karena kuorum tidak tercapai. Kosongkan bila rapat lanjutan sah berapa pun yang hadir.')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(100)
                        ->suffix('%')
                        ->disabled($isFrozen),
                ]),
            ]);
    }

    protected static function readinessStep(): Step
    {
        return Step::make('readiness')
            ->label('Kesiapan dan Bahan')
            ->description('Syarat sebelum diumumkan')
            ->icon('heroicon-o-clipboard-document-check')
            ->completedIcon('heroicon-o-check-circle')
            ->schema([
                Text::make('Simpan rapat terlebih dahulu; daftar periksa kesiapan akan tampil di sini.')
                    ->visible(fn (?RatMeeting $record): bool => $record === null),
                Text::make('Rapat anggota luar biasa tidak memerlukan syarat laporan keuangan dan dapat langsung diumumkan.')
                    ->visible(fn (?RatMeeting $record): bool => $record?->isDraft() === true && ! $record->isAnnual()),
                View::make('filament.resources.rat-meetings.readiness')
                    ->visible(fn (?RatMeeting $record): bool => $record?->isDraft() === true && $record->isAnnual())
                    ->viewData(fn (?RatMeeting $record): array => [
                        'checks' => $record ? app(RatReadinessService::class)->checks($record) : [],
                    ]),
                View::make('filament.resources.rat-meetings.materials')
                    ->visible(fn (?RatMeeting $record): bool => $record !== null && $record->materials()->exists())
                    ->viewData(fn (?RatMeeting $record): array => [
                        'meeting' => $record,
                        'materials' => $record?->materials()->orderBy('id')->get() ?? collect(),
                    ]),
            ]);
    }

    protected static function documentUpload(string $name, string $label, \Closure $isFrozen): FileUpload
    {
        return FileUpload::make($name)
            ->label($label)
            ->disk('s3-proxy')
            ->directory('cooperatives/rat')
            ->visibility('public')
            ->acceptedFileTypes(['application/pdf'])
            ->maxSize(25600)
            ->openable()
            ->downloadable()
            ->disabled($isFrozen);
    }

    protected static function modeOf(mixed $state): ?RatMeetingMode
    {
        return $state instanceof RatMeetingMode ? $state : RatMeetingMode::tryFrom((string) $state);
    }

    protected static function typeOf(mixed $state): ?RatMeetingType
    {
        return $state instanceof RatMeetingType ? $state : RatMeetingType::tryFrom((string) $state);
    }
}
