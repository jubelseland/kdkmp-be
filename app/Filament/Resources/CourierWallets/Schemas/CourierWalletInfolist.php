<?php

namespace App\Filament\Resources\CourierWallets\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;

class CourierWalletInfolist
{
  public static function configure(Schema $schema): Schema
  {
    return $schema
      ->components([
        Section::make('Informasi Kurir')
          ->icon('heroicon-o-user')
          ->schema([
            TextEntry::make('courier.code')
              ->label('ID Kurir')
              ->badge(),
            TextEntry::make('courier.name')
              ->label('Nama Kurir')
              ->weight('bold'),
            TextEntry::make('courier.phone')
              ->label('No. HP')
              ->icon('heroicon-o-phone'),
          ])->collapsible()
          ->columns(3),

        Section::make('Saldo Wallet')
          ->icon('heroicon-o-credit-card')
          ->schema([
            TextEntry::make('balance')
              ->label('Saldo Saat Ini')
              ->money('IDR', decimalPlaces: 0)
              ->weight('bold')
              ->size('lg')
              ->color('success'),
            TextEntry::make('total_earned')
              ->label('Total Pendapatan')
              ->money('IDR', decimalPlaces: 0)
              ->icon('heroicon-o-arrow-down-circle')
              ->color('info'),
            TextEntry::make('total_withdrawn')
              ->label('Total Penarikan')
              ->money('IDR', decimalPlaces: 0)
              ->icon('heroicon-o-arrow-up-circle')
              ->color('warning'),
          ])->collapsible()
          ->columns(3),
      ]);
  }
}
