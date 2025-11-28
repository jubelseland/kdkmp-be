<?php

namespace App\Filament\Resources\ShuAllocationSettings\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ShuAllocationSettingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Pengaturan')
                    ->description('Data pengaturan alokasi SHU')
                    ->icon(Heroicon::Cog6Tooth)
                    ->schema([
                        TextInput::make('description')
                            ->label('Nama Pengaturan')
                            ->placeholder('Contoh: Alokasi SHU 2025')
                            ->required()
                            ->maxLength(255),
                    ]),
            ])->columns(1);
    }
}
