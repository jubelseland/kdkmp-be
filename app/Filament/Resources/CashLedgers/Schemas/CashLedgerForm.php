<?php

namespace App\Filament\Resources\CashLedgers\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;

class CashLedgerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('cooperative_id')
                    ->relationship('cooperative', 'name')
                    ->required(),
                TextInput::make('reference_type')
                    ->required(),
                TextInput::make('reference_id')
                    ->required()
                    ->numeric(),
                TextInput::make('reference_number')
                    ->required(),
                Select::make('member_id')
                    ->relationship('member', 'id'),
                Select::make('payment_method_id')
                    ->relationship('paymentMethod', 'name'),
                DateTimePicker::make('transaction_date')
                    ->required(),
                TextInput::make('inflow')
                    ->required()
                    ->numeric()
                    ->default(0.0),
                TextInput::make('outflow')
                    ->required()
                    ->numeric()
                    ->default(0.0),
                Textarea::make('description')
                    ->columnSpanFull(),
                TextInput::make('status')
                    ->required()
                    ->default('posted'),
                TextInput::make('posted_by')
                    ->numeric(),
                DateTimePicker::make('posted_at'),
                TextInput::make('reversed_by')
                    ->numeric(),
                DateTimePicker::make('reversed_at'),
            ]);
    }
}
