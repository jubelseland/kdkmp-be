<?php

namespace App\Filament\Resources\LoanPayments\Schemas;

use App\Support\MediaUrl;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;

class LoanPaymentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Data Pembayaran Pinjaman')
                    ->tabs([
                        // Tab 1: Informasi Pembayaran
                        Tab::make('Informasi Pembayaran')
                            ->icon('heroicon-o-banknotes')
                            ->schema([
                                Section::make('Detail Pembayaran')
                                    ->description('Informasi utama pembayaran pinjaman')
                                    ->icon('heroicon-o-document-text')
                                    ->schema([
                                        Grid::make(3)
                                            ->schema([
                                                TextEntry::make('reference_number')
                                                    ->label('Nomor Referensi')
                                                    ->size('lg')
                                                    ->weight('bold')
                                                    ->color('primary')
                                                    ->copyable()
                                                    ->copyMessage('Nomor referensi disalin!')
                                                    ->icon('heroicon-o-clipboard-document'),

                                                TextEntry::make('amount')
                                                    ->label('Jumlah Pembayaran')
                                                    ->money('IDR', decimalPlaces: 0)
                                                    ->weight('bold')
                                                    ->color('success')
                                                    ->icon('heroicon-o-banknotes'),

                                                TextEntry::make('status')
                                                    ->label('Status Pembayaran')
                                                    ->badge()
                                                    ->color(fn (string $state): string => match ($state) {
                                                        'pending' => 'warning',
                                                        'confirmed' => 'success',
                                                        'rejected' => 'danger',
                                                        'cancelled' => 'gray',
                                                        default => 'gray',
                                                    })
                                                    ->icon(fn (string $state): string => match ($state) {
                                                        'pending' => 'heroicon-o-clock',
                                                        'confirmed' => 'heroicon-o-check-badge',
                                                        'rejected' => 'heroicon-o-x-circle',
                                                        'cancelled' => 'heroicon-o-arrow-uturn-left',
                                                        default => 'heroicon-o-question-mark-circle',
                                                    })
                                                    ->formatStateUsing(fn (string $state): string => match ($state) {
                                                        'pending' => 'Menunggu Konfirmasi',
                                                        'confirmed' => 'Dikonfirmasi',
                                                        'rejected' => 'Ditolak',
                                                        'cancelled' => 'Dibatalkan',
                                                        default => $state,
                                                    }),
                                            ]),
                                        Grid::make(3)
                                            ->schema([
                                            TextEntry::make('paymentMethod.name')
                                                    ->label('Metode Pembayaran')
                                                    ->badge()
                                                    ->color('info')
                                                    ->icon('heroicon-o-credit-card'),

                                            TextEntry::make('payment_date')
                                                    ->label('Tanggal Pembayaran')
                                                    ->date('d F Y')
                                                    ->icon('heroicon-o-calendar-days'),
                                        ]),
                                    ])
                                    ->collapsible(),

                                Section::make('Rincian Pembayaran')
                                    ->description('Breakdown detail pembayaran')
                                    ->icon('heroicon-o-calculator')
                                    ->schema([
                                    Grid::make(3)
                                        ->schema([
                                            TextEntry::make('principal_payment')
                                                    ->label('Pembayaran Pokok')
                                                    ->money('IDR', decimalPlaces: 0)
                                                    ->color('primary')
                                                    ->icon('heroicon-o-banknotes'),
                                            TextEntry::make('interest_payment')
                                                    ->label('Pembayaran Bunga')
                                                    ->money('IDR', decimalPlaces: 0)
                                                    ->color('warning')
                                                    ->icon('heroicon-o-calculator'),
                                            TextEntry::make('late_fee_payment')
                                                    ->label('Pembayaran Denda')
                                                    ->money('IDR', decimalPlaces: 0)
                                                    ->color('danger')
                                                    ->icon('heroicon-o-exclamation-circle'),
                                        ]),
                                ])
                                    ->collapsible(),
                            ]),

                        // Tab 2: Informasi Pinjaman
                        Tab::make('Informasi Pinjaman')
                            ->icon('heroicon-o-document-text')
                            ->schema([
                            Section::make('Data Pinjaman')
                                ->description('Informasi pinjaman terkait')
                                ->icon('heroicon-o-banknotes')
                                ->schema([
                                    Grid::make(2)
                                        ->schema([
                                            TextEntry::make('loan.loan_number')
                                                    ->label('Nomor Pinjaman')
                                                    ->copyable()
                                                    ->copyMessage('Nomor pinjaman disalin!')
                                                    ->icon('heroicon-o-clipboard-document')
                                                    ->badge()
                                                    ->color('primary'),

                                            TextEntry::make('loan.status')
                                                    ->label('Status Pinjaman')
                                                    ->badge()
                                                    ->color(fn (string $state): string => match ($state) {
                                                        'pending' => 'warning',
                                                        'approved' => 'info',
                                                        'rejected' => 'danger',
                                                        'active' => 'info',
                                                        'completed' => 'success',
                                                        'cancelled' => 'gray',
                                                        default => 'gray',
                                                    })
                                                    ->formatStateUsing(fn (string $state): string => match ($state) {
                                                        'pending' => 'Menunggu Persetujuan',
                                                        'approved' => 'Disetujui',
                                                        'rejected' => 'Ditolak',
                                                        'active' => 'Berjalan',
                                                        'completed' => 'Lunas',
                                                        'cancelled' => 'Dibatalkan',
                                                        default => $state,
                                                    })
                                                    ->icon(fn (string $state): string => match ($state) {
                                                        'pending' => 'heroicon-o-clock',
                                                        'approved' => 'heroicon-o-check-circle',
                                                        'rejected' => 'heroicon-o-x-circle',
                                                        'active' => 'heroicon-o-banknotes',
                                                        'completed' => 'heroicon-o-check-circle',
                                                        'cancelled' => 'heroicon-o-x-circle',
                                                        default => 'heroicon-o-question-mark-circle',
                                                    }),
                                        ]),

                                    Grid::make(2)
                                        ->schema([
                                            TextEntry::make('loan.amount')
                                                    ->label('Jumlah Pinjaman')
                                                    ->money('IDR', decimalPlaces: 0)
                                                    ->weight('bold')
                                                    ->color('success'),

                                            TextEntry::make('loan.term_months')
                                                    ->label('Tenor')
                                                    ->formatStateUsing(fn ($state) => $state ? "{$state} Bulan" : 'Tidak ada jadwal')
                                                    ->weight('bold')
                                                    ->color('primary'),
                                        ]),
                                ])
                                ->collapsible(),

                            Section::make('Jadwal Angsuran')
                                ->description('Informasi jadwal angsuran terkait')
                                ->icon('heroicon-o-calendar-days')
                                ->schema([
                                    Grid::make(2)
                                        ->schema([
                                            TextEntry::make('loanSchedule.installment_number')
                                                    ->label('Angsuran Ke')
                                                    ->formatStateUsing(fn ($state) => $state ? "Angsuran ke-{$state}" : 'Tidak ada jadwal')
                                                    ->badge()
                                                    ->color('info'),
                                            TextEntry::make('loanSchedule.due_date')
                                                    ->label('Tanggal Jatuh Tempo')
                                                    ->date('d F Y')
                                                    ->icon('heroicon-o-calendar-days')
                                                    ->placeholder('Tidak ada jadwal'),
                                        ]),
                                ])
                                ->collapsible(),
                        ]),

                        // Tab 3: Informasi Anggota
                        Tab::make('Informasi Anggota')
                            ->icon('heroicon-o-user')
                            ->schema([
                            Section::make('Data Anggota')
                                ->description('Informasi anggota peminjam')
                                ->icon('heroicon-o-user')
                                ->schema([
                                    Grid::make(2)
                                        ->schema([
                                            TextEntry::make('loan.member.full_name')
                                                    ->label('Nama Anggota')
                                                    ->weight('bold')
                                                    ->color('primary')
                                                    ->copyable()
                                                    ->copyMessage('Nama anggota disalin!'),

                                            TextEntry::make('loan.member.member_number')
                                                    ->label('Nomor Anggota')
                                                    ->copyable()
                                                    ->copyMessage('Nomor anggota disalin!')
                                                    ->icon('heroicon-o-clipboard-document')
                                                    ->badge()
                                                    ->color('info'),
                                        ]),

                                    Grid::make(2)
                                        ->schema([
                                            TextEntry::make('loan.member.phone')
                                                    ->label('No. Telepon')
                                                    ->copyable()
                                                    ->copyMessage('Nomor telepon disalin!')
                                                    ->icon('heroicon-o-phone'),

                                            TextEntry::make('cooperative.name')
                                                    ->label('Koperasi')
                                                    ->badge()
                                                    ->color('success')
                                                    ->icon('heroicon-o-building-office-2'),
                                        ]),
                                ])
                                ->collapsible(),
                        ]),

                        // Tab 4: Verifikasi & Proses
                        Tab::make('Verifikasi & Proses')
                            ->icon('heroicon-o-shield-check')
                            ->schema([
                            Section::make('Proses Verifikasi')
                                ->description('Informasi proses verifikasi pembayaran')
                                ->icon('heroicon-o-check-circle')
                                ->schema([
                                    Grid::make(2)
                                        ->schema([
                                            TextEntry::make('processedBy.name')
                                                    ->label('Diproses Oleh')
                                                    ->placeholder('Belum diproses')
                                                    ->icon('heroicon-o-user'),
                                            TextEntry::make('processed_at')
                                                    ->label('Tanggal Diproses')
                                                    ->dateTime('d F Y H:i')
                                                    ->placeholder('Belum diproses')
                                                    ->icon('heroicon-o-calendar-days'),
                                        ]),
                                ])
                                ->collapsible(),

                            Section::make('Dokumen & Catatan')
                                ->description('Dokumen pendukung dan catatan')
                                ->icon('heroicon-o-document')
                                ->schema([
                                    TextEntry::make('transfer_proof')
                                        ->label('Bukti Transfer')
                                        ->url(fn ($state) => MediaUrl::fromKey($state))
                                        ->openUrlInNewTab()
                                        ->icon('heroicon-o-arrow-top-right-on-square')
                                        ->formatStateUsing(fn ($state) => $state ? 'Lihat Bukti Transfer' : 'Tidak ada bukti transfer')
                                        ->placeholder('Tidak ada bukti transfer'),
                                ])
                                ->collapsible(),

                            Section::make('Informasi Sistem')
                                ->description('Data sistem dan audit trail')
                                ->icon('heroicon-o-cog')
                                ->schema([
                                    Grid::make(2)
                                        ->schema([
                                            TextEntry::make('created_at')
                                                    ->label('Dibuat')
                                                    ->dateTime('d F Y H:i')
                                                    ->icon('heroicon-o-calendar-days'),
                                            TextEntry::make('updated_at')
                                                    ->label('Diperbarui')
                                                    ->dateTime('d F Y H:i')
                                                    ->icon('heroicon-o-pencil'),
                                        ]),
                                ])
                                ->collapsible()
                                ->collapsed(),
                        ]),
                    ])
                    ->columnSpanFull(),
            ]);
    }
}
