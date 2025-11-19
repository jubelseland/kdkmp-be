<?php

namespace App\Filament\Resources\ProgramAccounts\Pages;

use App\Filament\Resources\ProgramAccounts\ProgramAccountResource;
use App\Filament\Resources\ProgramAccounts\Schemas\ProgramAccountInfolist;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;

class ViewProgramAccount extends ViewRecord
{
  protected static string $resource = ProgramAccountResource::class;

  protected function getHeaderActions(): array
  {
    return [
      EditAction::make(),
      DeleteAction::make(),
    ];
  }

  public function infolist(Schema $schema): Schema
  {
    return ProgramAccountInfolist::configure($schema);
  }
}
