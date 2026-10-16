<?php

namespace App\Filament\Resources\Cooperatives\Resources\Monitorings\Schemas;

use App\Enums\FollowUpDisplayStatus;
use App\Enums\MonitoringAspect;
use App\Enums\MonitoringStatus;
use App\Models\CooperativeMonitoring;
use App\Models\CooperativeMonitoringFinding;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Tampilan read-only BA LHP — mengikuti urutan bagian di MonitoringForm.
 */
class MonitoringInfolist
{
    /**
     * @param  bool  $withFindings  false = bagian temuan ditampilkan terpisah (mis. tabel dengan aksi unggah bukti di panel koperasi)
     */
    public static function configure(Schema $schema, bool $withFindings = true): Schema
    {
        return $schema->components([
            Section::make('Berita Acara')
                ->icon('heroicon-o-clipboard-document-check')
                ->schema([
                    TextEntry::make('reportingPeriod')
                        ->label('Periode')
                        ->formatStateUsing(fn (CooperativeMonitoring $record): string => $record->reportingPeriod?->label() ?? '-'),
                    TextEntry::make('status')
                        ->label('Status Kunjungan')
                        ->badge()
                        ->formatStateUsing(fn (MonitoringStatus $state): string => $state->label())
                        ->color(fn (MonitoringStatus $state): string => $state->color()),
                    TextEntry::make('visit_date')
                        ->label('Tanggal Kunjungan')
                        ->date('d M Y')
                        ->placeholder('-'),
                    TextEntry::make('assignment_letter_number')
                        ->label('No. Surat Perintah')
                        ->placeholder('-'),
                    TextEntry::make('lhp_date')
                        ->label('Tanggal LHP')
                        ->date('d M Y')
                        ->placeholder('-'),
                    TextEntry::make('follow_up_due_at')
                        ->label('Batas Tindak Lanjut')
                        ->date('d M Y')
                        ->placeholder('-'),
                    RepeatableEntry::make('attendees')
                        ->label('Pengurus/Pengawas Hadir')
                        ->schema([
                            TextEntry::make('name')->label('Nama'),
                            TextEntry::make('role')->label('Jabatan'),
                        ])
                        ->columns(2)
                        ->placeholder('Tidak ada data')
                        ->columnSpanFull(),
                    TextEntry::make('monev_team_label')
                        ->label('Tim Monev')
                        ->state(fn (CooperativeMonitoring $record): ?string => $record->monevTeamLabel())
                        ->placeholder('-')
                        ->columnSpanFull(),
                    TextEntry::make('notes')
                        ->label('Catatan Umum')
                        ->placeholder('-')
                        ->columnSpanFull(),
                    TextEntry::make('createdBy.name')
                        ->label('Dicatat Oleh')
                        ->placeholder('-'),
                    TextEntry::make('updated_at')
                        ->label('Terakhir Diperbarui')
                        ->dateTime('d M Y H:i'),
                ])
                ->columns(2)
                ->columnSpanFull(),

            Section::make('Lampiran & Dokumentasi')
                ->icon('heroicon-o-paper-clip')
                ->schema([
                    ViewEntry::make('attachment_paths')
                        ->label('Lampiran (Berita Acara/LHP)')
                        ->view('filament.infolists.monitoring-attachments')
                        ->columnSpanFull(),
                    ViewEntry::make('photo_paths')
                        ->label('Dokumentasi Foto Kegiatan')
                        ->view('filament.infolists.monitoring-photos')
                        ->columnSpanFull(),
                ])
                ->columnSpanFull(),

            Section::make('Identitas & Data Umum (hasil kunjungan)')
                ->icon('heroicon-o-identification')
                ->schema([
                    TextEntry::make('pad_number')
                        ->label('Nomor Badan Hukum')
                        ->placeholder('-'),
                    TextEntry::make('business_license_number')
                        ->label('Izin Usaha / NIB')
                        ->placeholder('-'),
                    TextEntry::make('npwp')
                        ->label('NPWP')
                        ->placeholder('-'),
                    TextEntry::make('members_male')
                        ->label('Anggota Pria')
                        ->numeric(locale: 'id')
                        ->placeholder('-'),
                    TextEntry::make('members_female')
                        ->label('Anggota Wanita')
                        ->numeric(locale: 'id')
                        ->placeholder('-'),
                    TextEntry::make('members_total')
                        ->label('Total Anggota')
                        ->state(fn (CooperativeMonitoring $record): int => (int) $record->members_male + (int) $record->members_female)
                        ->numeric(locale: 'id'),
                    TextEntry::make('bank_name')
                        ->label('Nama Bank')
                        ->placeholder('-'),
                    TextEntry::make('bank_account_number')
                        ->label('Nomor Rekening')
                        ->placeholder('-'),
                    TextEntry::make('bank_account_holder_name')
                        ->label('Nama Pemilik Rekening')
                        ->placeholder('-'),
                ])
                ->columns(3)
                ->columnSpanFull(),

            Section::make('Angka Hasil Kunjungan')
                ->icon('heroicon-o-banknotes')
                ->schema([
                    TextEntry::make('business_volume_override')
                        ->label('Omset')
                        ->money('IDR', locale: 'id')
                        ->placeholder('-'),
                    TextEntry::make('assets_override')
                        ->label('Aset')
                        ->money('IDR', locale: 'id')
                        ->placeholder('-'),
                    TextEntry::make('capital_override')
                        ->label('Modal Sendiri')
                        ->money('IDR', locale: 'id')
                        ->placeholder('-'),
                    TextEntry::make('shu_override')
                        ->label('SHU')
                        ->money('IDR', locale: 'id')
                        ->placeholder('-'),
                ])
                ->columns(4)
                ->columnSpanFull(),

            ...$withFindings ? [self::findingsSection()] : [],
        ]);
    }

    private static function findingsSection(): Section
    {
        return Section::make('Pokok Temuan & Rekomendasi')
            ->icon('heroicon-o-exclamation-circle')
            ->schema([
                RepeatableEntry::make('findings')
                    ->hiddenLabel()
                    ->schema([
                        TextEntry::make('aspect')
                            ->label('Aspek')
                            ->badge()
                            ->color('gray')
                            ->formatStateUsing(fn (MonitoringAspect $state): string => $state->label()),
                        TextEntry::make('display_status')
                            ->label('Status Tindak Lanjut')
                            ->badge()
                            ->state(fn (CooperativeMonitoringFinding $record): FollowUpDisplayStatus => $record->displayStatus($record->monitoring?->follow_up_due_at))
                            ->formatStateUsing(fn (FollowUpDisplayStatus $state): string => $state->label())
                            ->color(fn (FollowUpDisplayStatus $state): string => $state->color()),
                        TextEntry::make('completed_at')
                            ->label('Tanggal Selesai')
                            ->date('d M Y')
                            ->placeholder('-'),
                        TextEntry::make('finding')
                            ->label('Temuan')
                            ->columnSpanFull(),
                        TextEntry::make('recommendation')
                            ->label('Saran / Rekomendasi')
                            ->columnSpanFull(),
                        TextEntry::make('evidence_original_name')
                            ->label('Bukti Tindak Lanjut')
                            ->state(fn (CooperativeMonitoringFinding $record): ?string => $record->hasEvidence()
                                ? ($record->evidence_original_name ?: 'Lihat bukti (PDF)')
                                : null)
                            ->url(fn (CooperativeMonitoringFinding $record): ?string => $record->evidence_url, shouldOpenInNewTab: true)
                            ->icon('heroicon-o-document-arrow-down')
                            ->color('primary')
                            ->placeholder('Belum ada bukti'),
                        TextEntry::make('evidence_notes')
                            ->label('Catatan Bukti')
                            ->placeholder('-')
                            ->columnSpan(2),
                    ])
                    ->columns(3)
                    ->placeholder('Tidak ada temuan.')
                    ->columnSpanFull(),
            ])
            ->columnSpanFull();
    }
}
