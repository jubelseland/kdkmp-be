<?php

namespace App\Filament\Resources\ProgramAccounts\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;

class ProgramAccountInfolist
{
  public static function configure(Schema $schema): Schema
  {
    return $schema
      ->components([
        Tabs::make('Detail Rekening Tabungan')
          ->tabs([
            Tab::make('Informasi Rekening')
              ->icon('heroicon-o-rectangle-stack')
              ->schema([
                Section::make('Detail Rekening')
                  ->description('Informasi utama rekening tabungan program')
                  ->icon('heroicon-o-banknotes')
                  ->schema([
                    Grid::make(3)
                      ->schema([
                        TextEntry::make('account_number')
                          ->label('Nomor Rekening')
                          ->size('lg')
                          ->weight('bold')
                          ->color('primary')
                          ->copyable()
                          ->copyMessage('Nomor rekening disalin!')
                          ->icon('heroicon-o-clipboard-document'),

                        TextEntry::make('status')
                          ->label('Status')
                          ->badge()
                          ->formatStateUsing(fn($state) => match ($state) {
                            'saving' => 'Sedang Menabung',
                            'target_reached' => 'Target Tercapai',
                            'booking_requested' => 'Booking Diajukan',
                            'booking_processed' => 'Booking Diproses',
                            'booking_completed' => 'Booking Selesai',
                            'cancelled' => 'Dibatalkan',
                            default => $state,
                          })
                          ->color(fn($state) => match ($state) {
                            'saving' => 'info',
                            'target_reached' => 'success',
                            'booking_requested' => 'warning',
                            'booking_processed' => 'warning',
                            'booking_completed' => 'success',
                            'cancelled' => 'danger',
                            default => 'gray',
                          })
                          ->icon(fn($state) => match ($state) {
                            'saving' => 'heroicon-o-clock',
                            'target_reached' => 'heroicon-o-check-circle',
                            'booking_requested' => 'heroicon-o-paper-airplane',
                            'booking_processed' => 'heroicon-o-cog-6-tooth',
                            'booking_completed' => 'heroicon-o-check-badge',
                            'cancelled' => 'heroicon-o-x-circle',
                            default => 'heroicon-o-question-mark-circle',
                          }),

                        TextEntry::make('created_at')
                          ->label('Tanggal Dibuat')
                          ->dateTime('d M Y H:i'),
                      ]),

                    Section::make('Informasi Anggota')
                      ->description('Data anggota pemilik rekening')
                      ->icon('heroicon-o-user')
                      ->schema([
                        Grid::make(2)
                          ->schema([
                            TextEntry::make('member.full_name')
                              ->label('Nama Anggota')
                              ->weight('bold')
                              ->color('primary')
                              ->copyable()
                              ->copyMessage('Nama anggota disalin!')
                              ->icon('heroicon-o-user-circle'),

                            TextEntry::make('member.member_number')
                              ->label('Nomor Anggota')
                              ->badge()
                              ->color('info')
                              ->copyable()
                              ->copyMessage('Nomor anggota disalin!')
                              ->icon('heroicon-o-identification'),
                          ]),

                        Grid::make(2)
                          ->schema([
                            TextEntry::make('member.phone')
                              ->label('No. Telepon')
                              ->icon('heroicon-o-phone')
                              ->copyable()
                              ->copyMessage('Nomor telepon disalin!')
                              ->placeholder('-'),

                            TextEntry::make('member.user.email')
                              ->label('Email')
                              ->icon('heroicon-o-envelope')
                              ->copyable()
                              ->copyMessage('Email disalin!')
                              ->url(fn($record) => $record->member && $record->member->user ? "mailto:" . $record->member->user->email : null)
                              ->placeholder('-'),
                          ]),
                      ])
                      ->collapsible(),

                    Section::make('Informasi Paket Program')
                      ->description('Detail paket program yang dipilih')
                      ->icon('heroicon-o-gift')
                      ->schema([
                        Grid::make(3)
                          ->schema([
                            TextEntry::make('programPackage.programType.name')
                              ->label('Jenis Program')
                              ->badge()
                              ->color('primary')
                              ->icon('heroicon-o-tag'),

                            TextEntry::make('programPackage.name')
                              ->label('Nama Paket')
                              ->weight('bold')
                              ->icon('heroicon-o-cube'),

                            TextEntry::make('programPackageVariant.name')
                              ->label('Varian')
                              ->badge()
                              ->color('info')
                              ->placeholder('-')
                              ->icon('heroicon-o-squares-2x2'),
                          ]),
                      ])
                      ->collapsible(),

                    Section::make('Informasi Tabungan')
                      ->description('Detail target, saldo, dan progress tabungan')
                      ->icon('heroicon-o-chart-bar')
                      ->schema([
                        Grid::make(4)
                          ->schema([
                            TextEntry::make('target_amount')
                              ->label('Target Nominal')
                              ->money('IDR')
                              ->weight('bold')
                              ->color('primary')
                              ->icon('heroicon-o-flag'),

                            TextEntry::make('balance')
                              ->label('Saldo Saat Ini')
                              ->money('IDR')
                              ->weight('bold')
                              ->color('success')
                              ->icon('heroicon-o-banknotes'),

                            TextEntry::make('remaining_amount')
                              ->label('Sisa Target')
                              ->money('IDR')
                              ->weight('medium')
                              ->color('warning')
                              ->icon('heroicon-o-arrow-down-circle'),

                            TextEntry::make('progress_percentage')
                              ->label('Progress')
                              ->suffix('%')
                              ->numeric()
                              ->formatStateUsing(fn($state) => number_format((float) $state, 2, ',', '.'))
                              ->weight('bold')
                              ->color(fn($state) => $state >= 100 ? 'success' : 'info')
                              ->icon('heroicon-o-chart-pie'),
                          ]),
                      ]),

                    Section::make('Informasi Tenor & Jadwal')
                      ->description('Detail tenor dan jadwal pembayaran')
                      ->icon('heroicon-o-calendar')
                      ->schema([
                        Grid::make(4)
                          ->schema([
                            TextEntry::make('tenor_months')
                              ->label('Tenor')
                              ->suffix(' bulan')
                              ->numeric()
                              ->icon('heroicon-o-clock'),

                            TextEntry::make('monthly_deposit')
                              ->label('Setoran per Bulan')
                              ->money('IDR')
                              ->weight('medium')
                              ->icon('heroicon-o-currency-dollar'),

                            TextEntry::make('start_date')
                              ->label('Tanggal Mulai')
                              ->date('d M Y')
                              ->icon('heroicon-o-calendar-days'),

                            TextEntry::make('end_date')
                              ->label('Tanggal Selesai')
                              ->date('d M Y')
                              ->icon('heroicon-o-check-circle'),
                          ]),
                      ])
                      ->collapsible(),

                    Section::make('Ringkasan Tagihan')
                      ->description('Ringkasan status tagihan bulanan')
                      ->icon('heroicon-o-document-text')
                      ->schema([
                        Grid::make(4)
                          ->schema([
                            TextEntry::make('total_obligations_count')
                              ->label('Total Tagihan')
                              ->numeric()
                              ->suffix(' bulan')
                              ->icon('heroicon-o-document-duplicate'),

                            TextEntry::make('paid_obligations_count')
                              ->label('Sudah Dibayar')
                              ->numeric()
                              ->suffix(' bulan')
                              ->color('success')
                              ->icon('heroicon-o-check-circle'),

                            TextEntry::make('pending_obligations')
                              ->label('Belum Dibayar')
                              ->numeric()
                              ->suffix(' bulan')
                              ->color('warning')
                              ->state(fn($record) => $record->programObligations()->where('status', 'pending')->count())
                              ->icon('heroicon-o-clock'),

                            TextEntry::make('overdue_obligations')
                              ->label('Terlambat')
                              ->numeric()
                              ->suffix(' bulan')
                              ->color('danger')
                              ->state(fn($record) => $record->programObligations()->where('status', 'overdue')->count())
                              ->icon('heroicon-o-exclamation-triangle'),
                          ]),
                      ])
                      ->collapsible(),
                  ]),
              ]),

            Tab::make('Informasi Booking')
              ->icon('heroicon-o-ticket')
              ->schema([
                Section::make('Detail Booking')
                  ->description('Informasi booking program (jika sudah diajukan)')
                  ->icon('heroicon-o-ticket')
                  ->schema([
                    Grid::make(2)
                      ->schema([
                        TextEntry::make('booking_number')
                          ->label('Nomor Booking')
                          ->badge()
                          ->color('primary')
                          ->copyable()
                          ->copyMessage('Nomor booking disalin!')
                          ->placeholder('Belum ada booking')
                          ->icon('heroicon-o-ticket'),

                        TextEntry::make('booking_date')
                          ->label('Tanggal Booking')
                          ->date('d M Y')
                          ->placeholder('-')
                          ->icon('heroicon-o-calendar'),
                      ]),

                    TextEntry::make('booking_notes')
                      ->label('Catatan Booking')
                      ->placeholder('Tidak ada catatan')
                      ->columnSpanFull()
                      ->markdown()
                      ->prose(),
                  ])
                  ->visible(fn($record) => in_array($record->status, ['booking_requested', 'booking_processed', 'booking_completed']))
                  ->collapsible(),
              ]),
          ])->columnSpanFull(),
      ]);
  }
}
