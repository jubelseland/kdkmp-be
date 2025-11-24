<?php

namespace App\Filament\Resources\CourierWallets\Pages;

use App\Filament\Resources\CourierWallets\CourierWalletResource;
use App\Filament\Resources\CourierWallets\Schemas\CourierWalletInfolist;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;

class ViewCourierWallet extends ViewRecord
{
  protected static string $resource = CourierWalletResource::class;

  public function getTitle(): string
  {
    return 'Detail Transaksi Dompet Kurir';
  }

  protected function getHeaderActions(): array
  {
    return [
      // 
    ];
  }

  public function infolist(Schema $schema): Schema
  {
    return CourierWalletInfolist::configure($schema);
  }
}
