<?php

namespace App\Filament\Resources\Loans\Schemas;

use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;

class LoanInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Data Pengajuan Pinjaman')
                    ->tabs([
                        // Tab 1: Informasi Pinjaman
                        Tab::make('Informasi Pinjaman')
                            ->icon('heroicon-o-document-text')
                            ->schema([
                                Section::make('Detail Pinjaman')
                                    ->description('Informasi utama pengajuan pinjaman')
                                    ->icon('heroicon-o-banknotes')
                                    ->schema([
                                        Grid::make(3)
                                            ->schema([
                                                TextEntry::make('loan_number')
                                                    ->label('Nomor Pinjaman')
                                                    ->size('lg')
                                                    ->weight('bold')
                                                    ->color('primary')
                                                    ->copyable()
                                                    ->copyMessage('Nomor pinjaman disalin!')
                                                    ->icon('heroicon-o-clipboard-document'),
                                                TextEntry::make('status')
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
                                                        'approved' => 'heroicon-o-check-badge',
                                                        'rejected' => 'heroicon-o-x-circle',
                                                        'active' => 'heroicon-o-banknotes',
                                                        'completed' => 'heroicon-o-check-circle',
                                                        'cancelled' => 'heroicon-o-x-circle',
                                                        default => 'heroicon-o-question-mark-circle',
                                                    }),
                                                TextEntry::make('loanType.name')
                                                    ->label('Jenis Pinjaman')
                                                    ->weight('bold')
                                                    ->badge()
                                                    ->color('info'),
                                            ]),
                                        Grid::make(3)
                                            ->schema([
                                            TextEntry::make('amount')
                                                    ->label('Jumlah Pinjaman')
                                                    ->money('IDR', decimalPlaces: 0)
                                                    ->weight('bold')
                                                    ->color('success')
                                                    ->icon('heroicon-o-banknotes'),
                                            TextEntry::make('interest_rate')
                                                    ->label('Suku Bunga')
                                                    ->numeric()
                                                    ->suffix('% per bulan')
                                                    ->icon('heroicon-o-calculator'),
                                            TextEntry::make('term_months')
                                                    ->label('Jangka Waktu')
                                                    ->suffix(' bulan')
                                                    ->icon('heroicon-o-calendar-days'),
                                        ]),
                                        Grid::make(4)
                                            ->schema([
                                            TextEntry::make('calculated_monthly_installment')
                                                    ->label('Angsuran Bulanan')
                                                    ->state(
                                                        fn ($record) => $record->amount && $record->term_months ?
                                                          round($record->amount / $record->term_months, 2) : 0
                                                    )
                                                    ->money('IDR', decimalPlaces: 0)
                                                    ->weight('bold')
                                                    ->color('primary')
                                                    ->icon('heroicon-o-currency-dollar'),
                                            TextEntry::make('admin_fee')
                                                    ->label('Biaya Admin')
                                                    ->money('IDR', decimalPlaces: 0)
                                                    ->icon('heroicon-o-banknotes'),
                                            TextEntry::make('provision_fee')
                                                    ->label('Biaya Provisi')
                                                    ->money('IDR', decimalPlaces: 0)
                                                    ->icon('heroicon-o-banknotes'),
                                            TextEntry::make('other_fee')
                                                    ->label('Biaya Lain-Lain')
                                                    ->money('IDR', decimalPlaces: 0)
                                                    ->icon('heroicon-o-banknotes'),
                                            TextEntry::make('total_loan_amount')
                                                    ->label('Total Pinjaman')
                                                    ->money('IDR', decimalPlaces: 0)
                                                    ->weight('bold')
                                                    ->color('warning')
                                                    ->icon('heroicon-o-calculator'),
                                        ]),
                                    ])
                                    ->collapsible(),

                                Section::make('Tujuan & Jaminan')
                                    ->description('Tujuan pinjaman dan informasi jaminan')
                                    ->icon('heroicon-o-document')
                                    ->schema([
                                    TextEntry::make('purpose')
                                        ->label('Tujuan Pinjaman')
                                        ->columnSpanFull()
                                        ->placeholder('Tidak ada tujuan yang disebutkan')
                                        ->markdown()
                                        ->prose(),
                                    ImageEntry::make('collateral_file')
                                        ->label('Dokumen Jaminan')
                                        ->disk('s3-proxy')
                                        ->placeholder('Tidak ada dokumen jaminan')
                                        ->imageHeight(222)
                                        ->imageWidth(222),
                                ])
                                    ->collapsible(),
                            ]),

                        // Tab 2: Informasi Anggota
                        Tab::make('Informasi Anggota')
                            ->icon('heroicon-o-user')
                            ->schema([
                            Section::make('Data Anggota')
                                ->description('Informasi anggota peminjam')
                                ->icon('heroicon-o-user-circle')
                                ->schema([
                                    Grid::make(2)
                                        ->schema([
                                            TextEntry::make('member.full_name')
                                                    ->label('Nama Anggota')
                                                    ->weight('bold')
                                                    ->color('primary')
                                                    ->copyable()
                                                    ->copyMessage('Nama anggota disalin!'),
                                            TextEntry::make('member.member_number')
                                                    ->label('Nomor Anggota')
                                                    ->copyable()
                                                    ->copyMessage('Nomor anggota disalin!')
                                                    ->icon('heroicon-o-clipboard-document')
                                                    ->badge()
                                                    ->color('info'),
                                        ]),
                                    Grid::make(2)
                                        ->schema([
                                            TextEntry::make('member.phone')
                                                    ->label('No. Telepon')
                                                    ->copyable()
                                                    ->copyMessage('Nomor telepon disalin!')
                                                    ->icon('heroicon-o-phone'),
                                            TextEntry::make('member.user.email')
                                                    ->label('Email')
                                                    ->copyable()
                                                    ->copyMessage('Email disalin!')
                                                    ->icon('heroicon-o-envelope')
                                                    ->url(fn ($record) => $record->member->user ? "mailto:{$record->member->user->email}" : null)
                                                    ->placeholder('Tidak ada email'),
                                        ]),
                                    TextEntry::make('member.address')
                                        ->label('Alamat')
                                        ->columnSpanFull()
                                        ->placeholder('Tidak ada alamat')
                                        ->markdown()
                                        ->prose(),
                                ])
                                ->collapsible(),

                            Section::make('Rekening Bank')
                                ->description('Rekening bank untuk pencairan')
                                ->icon('heroicon-o-building-library')
                                ->schema([
                                    Grid::make(1)
                                        ->schema([
                                            TextEntry::make('memberBankAccount.bank_name')
                                                    ->label('Nama Bank')
                                                    ->badge()
                                                    ->color('primary'),
                                            TextEntry::make('memberBankAccount.account_holder_name')
                                                    ->label('Nama Pemilik Rekening')
                                                    ->weight('medium'),
                                            TextEntry::make('memberBankAccount.account_number')
                                                    ->label('Nomor Rekening')
                                                    ->copyable()
                                                    ->copyMessage('Nomor rekening disalin!')
                                                    ->icon('heroicon-o-clipboard-document'),
                                        ]),
                                ])
                                ->collapsible(),
                        ]),

                        // Tab 3: Jadwal & Pembayaran
                        Tab::make('Jadwal & Pembayaran')
                            ->icon('heroicon-o-calendar-days')
                            ->schema([
                            Section::make('Ringkasan Pembayaran')
                                ->description('Ringkasan jadwal dan pembayaran')
                                ->icon('heroicon-o-chart-bar')
                                ->schema([
                                    Grid::make(3)
                                        ->schema([
                                            TextEntry::make('loanSchedules_count')
                                                    ->label('Total Angsuran')
                                                    ->state(fn ($record) => $record->loanSchedules()->count())
                                                    ->badge()
                                                    ->color('info')
                                                    ->icon('heroicon-o-calendar-days'),
                                            TextEntry::make('paid_schedules_count')
                                                    ->label('Angsuran Lunas')
                                                    ->state(fn ($record) => $record->loanSchedules()->where('status', 'paid')->count())
                                                    ->badge()
                                                    ->color('success')
                                                    ->icon('heroicon-o-check-circle'),
                                            TextEntry::make('remaining_schedules_count')
                                                    ->label('Sisa Angsuran')
                                                    ->state(fn ($record) => $record->loanSchedules()->where('status', '!=', 'paid')->count())
                                                    ->badge()
                                                    ->color('warning')
                                                    ->icon('heroicon-o-clock'),
                                        ]),
                                    Grid::make(3)
                                        ->schema([
                                            TextEntry::make('total_paid_amount')
                                                    ->label('Total Dibayar')
                                                    ->state(fn ($record) => $record->loanPayments()->where('status', 'confirmed')->sum('amount'))
                                                    ->money('IDR', decimalPlaces: 0)
                                                    ->weight('bold')
                                                    ->color('success')
                                                    ->icon('heroicon-o-banknotes'),
                                            TextEntry::make('remaining_amount')
                                                    ->label('Sisa Tagihan')
                                                    ->state(fn ($record) => $record->total_loan_amount - $record->loanPayments()->where('status', 'confirmed')->sum('amount'))
                                                    ->money('IDR', decimalPlaces: 0)
                                                    ->weight('bold')
                                                    ->color('warning')
                                                    ->icon('heroicon-o-calculator'),
                                            TextEntry::make('progress_percentage')
                                                    ->label('Progress')
                                                    ->state(
                                                        fn ($record) => $record->total_loan_amount > 0 ?
                                                          round(($record->loanPayments()->where('status', 'confirmed')->sum('amount') / $record->total_loan_amount) * 100, 1) : 0
                                                    )
                                                    ->suffix('%')
                                                    ->badge()
                                                    ->color('primary')
                                                    ->icon('heroicon-o-chart-pie'),
                                        ]),
                                ])
                                ->collapsible(),
                        ]),

                        // Tab 4: Tanggal & Proses
                        Tab::make('Tanggal & Proses')
                            ->icon('heroicon-o-calendar')
                            ->schema([
                            Section::make('Timeline Pinjaman')
                                ->description('Timeline proses pengajuan pinjaman')
                                ->icon('heroicon-o-clock')
                                ->schema([
                                    Grid::make(2)
                                        ->schema([
                                            TextEntry::make('application_date')
                                                    ->label('Tanggal Pengajuan')
                                                    ->date('d F Y')
                                                    ->icon('heroicon-o-calendar-days'),
                                            TextEntry::make('approval_date')
                                                    ->label('Tanggal Persetujuan')
                                                    ->date('d F Y')
                                                    ->placeholder('Belum disetujui')
                                                    ->icon('heroicon-o-check-circle'),
                                        ]),
                                    Grid::make(2)
                                        ->schema([
                                            TextEntry::make('disbursement_date')
                                                    ->label('Tanggal Pencairan')
                                                    ->date('d F Y')
                                                    ->placeholder('Belum dicairkan')
                                                    ->icon('heroicon-o-banknotes'),
                                            TextEntry::make('completion_date')
                                                    ->label('Tanggal Lunas')
                                                    ->state(fn ($record) => $record->status === 'completed' ? $record->updated_at : null)
                                                    ->date('d F Y')
                                                    ->placeholder('Belum lunas')
                                                    ->icon('heroicon-o-check-badge'),
                                        ]),
                                ])
                                ->collapsible(),

                            Section::make('Catatan & Dokumen')
                                ->description('Catatan dan dokumen pendukung')
                                ->icon('heroicon-o-document-text')
                                ->schema([
                                    TextEntry::make('notes')
                                        ->label('Catatan Pinjaman')
                                        ->columnSpanFull()
                                        ->placeholder('Tidak ada catatan')
                                        ->markdown()
                                        ->prose(),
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
