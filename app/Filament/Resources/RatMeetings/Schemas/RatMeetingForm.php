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
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class RatMeetingForm
{
    public static function configure(Schema $schema): Schema
    {
        $isFrozen = fn (?RatMeeting $record): bool => $record !== null && ! $record->isDraft();

        return $schema
            ->components([
                Section::make('Rapat')
                    ->description('Jadwal dan tempat rapat anggota.')
                    ->icon(Heroicon::UserGroup)
                    ->columnSpanFull()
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
                    ]),
                Section::make('Dokumen Laporan')
                    ->description('Dibekukan bersama bahan RAT saat rapat diumumkan.')
                    ->icon(Heroicon::DocumentText)
                    ->columnSpanFull()
                    ->visible(fn (Get $get): bool => self::typeOf($get('meeting_type')) === RatMeetingType::Annual)
                    ->schema([
                        Grid::make(3)->schema([
                            self::documentUpload('board_report_path', 'Laporan Pertanggungjawaban Pengurus', $isFrozen),
                            self::documentUpload('supervisor_report_path', 'Laporan Hasil Pengawasan', $isFrozen),
                            self::documentUpload('work_plan_path', 'Rencana Kerja dan RAPB Tahun Berikutnya', $isFrozen),
                        ]),
                    ]),
                Section::make('Kesiapan RAT')
                    ->description('Syarat wajib harus terpenuhi sebelum rapat dapat diumumkan.')
                    ->icon(Heroicon::ClipboardDocumentCheck)
                    ->columnSpanFull()
                    ->visible(fn (?RatMeeting $record): bool => $record?->isDraft() === true && $record->isAnnual())
                    ->schema([
                        View::make('filament.resources.rat-meetings.readiness')
                            ->viewData(fn (?RatMeeting $record): array => [
                                'checks' => $record ? app(RatReadinessService::class)->checks($record) : [],
                            ]),
                    ]),
                Section::make('Bahan RAT yang Dibekukan')
                    ->description('Angka di bawah tidak berubah walau buku besar berubah sesudahnya.')
                    ->icon(Heroicon::LockClosed)
                    ->columnSpanFull()
                    ->visible(fn (?RatMeeting $record): bool => $record !== null && $record->materials()->exists())
                    ->schema([
                        View::make('filament.resources.rat-meetings.materials')
                            ->viewData(fn (?RatMeeting $record): array => [
                                'meeting' => $record,
                                'materials' => $record?->materials()->orderBy('id')->get() ?? collect(),
                            ]),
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
