<?php

namespace App\Filament\Resources\CourierWallets\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class CourierWalletForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('courier_id')
                    ->relationship('courier', 'name')
                    ->required(),
                TextInput::make('balance')
                    ->required()
                    ->numeric()
                    ->default(0.0),
                TextInput::make('total_earned')
                    ->required()
                    ->numeric()
                    ->default(0.0),
                TextInput::make('total_withdrawn')
                    ->required()
                    ->numeric()
                    ->default(0.0),
            ]);
    }
}
