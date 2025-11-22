<?php

namespace App\Filament\Resources\CourierBankAccounts\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class CourierBankAccountForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('courier_id')
                    ->relationship('courier', 'name')
                    ->required(),
                TextInput::make('bank_name')
                    ->required(),
                TextInput::make('account_number')
                    ->required(),
                TextInput::make('account_holder_name')
                    ->required(),
                Toggle::make('is_primary')
                    ->required(),
            ]);
    }
}
