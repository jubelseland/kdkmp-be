<?php

namespace App\Filament\Resources\ShuDistributions\Schemas;

use App\Models\ShuDistribution;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Grid;

class ShuDistributionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Pembagian')
                    ->schema([
                        Grid::make(2)->schema([
                            TextEntry::make('shuPeriod.period_year')
                                ->label('Periode SHU')
                                ->badge(),
                            TextEntry::make('member.full_name')
                                ->label('Nama Anggota'),
                            TextEntry::make('member.member_number')
                                ->label('No. Anggota'),
                            TextEntry::make('status')
                                ->label('Status')
                                ->badge()
                                ->color(fn($state) => match ($state) {
                                    'pending' => 'gray',
                                    'approved' => 'info',
                                    'paid' => 'success',
                                    'cancelled' => 'danger',
                                    default => 'gray',
                                })
                                ->formatStateUsing(fn($state) => match ($state) {
                                    'pending' => 'Pending',
                                    'approved' => 'Disetujui',
                                    'paid' => 'Dibayar',
                                    'cancelled' => 'Dibatalkan',
                                    default => ucwords(str_replace('_', ' ', $state)),
                                })
                        ]),
                    ]),
                Section::make('Rincian Pembagian')
                    ->schema([
                        Grid::make(3)->schema([
                            TextEntry::make('jasa_modal_amount')
                                ->label('Jasa Modal')
                                ->money('IDR', decimalPlaces: 0),
                            TextEntry::make('jasa_usaha_amount')
                                ->label('Jasa Usaha')
                                ->money('IDR', decimalPlaces: 0),
                            TextEntry::make('total_amount')
                                ->label('Total')
                                ->money('IDR', decimalPlaces: 0)
                                ->color('success')
                                ->weight('bold'),
                        ]),
                    ]),
                Section::make('Persetujuan & Pembayaran')
                    ->schema([
                        Grid::make(2)->schema([
                            TextEntry::make('approved_at')
                                ->label('Tanggal Disetujui')
                                ->dateTime('d/m/Y H:i')
                                ->placeholder('-'),
                            TextEntry::make('approvedByUser.name')
                                ->label('Disetujui Oleh')
                                ->placeholder('-'),
                            TextEntry::make('paid_at')
                                ->label('Tanggal Dibayar')
                                ->dateTime('d/m/Y H:i')
                                ->placeholder('-'),
                            TextEntry::make('paidByUser.name')
                                ->label('Dibayar Oleh')
                                ->placeholder('-'),
                        ]),
                    ])
                    ->visible(fn(ShuDistribution $record) => $record->approved_at || $record->paid_at),
                Section::make('Catatan')
                    ->schema([
                        TextEntry::make('notes')
                            ->placeholder('Tidak ada catatan')
                            ->columnSpanFull(),
                    ])
                    ->visible(fn(ShuDistribution $record) => $record->notes),
            ]);
    }
}
