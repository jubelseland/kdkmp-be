<?php

namespace App\Filament\Resources\CourierWithdrawals\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema;

class CourierWithdrawalForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('courier_id')
                    ->relationship('courier', 'name')
                    ->required(),
                TextInput::make('withdrawal_number')
                    ->required(),
                TextInput::make('amount')
                    ->required()
                    ->numeric(),
                Textarea::make('notes')
                    ->default(null)
                    ->columnSpanFull(),
                TextInput::make('bank_name')
                    ->required(),
                TextInput::make('account_number')
                    ->required(),
                TextInput::make('account_holder_name')
                    ->required(),
                Select::make('status')
                    ->options([
            'requested' => 'Requested',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
            'disbursed' => 'Disbursed',
            'cancelled' => 'Cancelled',
        ])
                    ->default('requested')
                    ->required(),
                DatePicker::make('request_date')
                    ->required(),
                DatePicker::make('approval_date'),
                TextInput::make('approved_by')
                    ->numeric()
                    ->default(null),
                Textarea::make('approval_notes')
                    ->default(null)
                    ->columnSpanFull(),
                DatePicker::make('disbursement_date'),
                TextInput::make('disbursed_by')
                    ->numeric()
                    ->default(null),
                TextInput::make('bank_reference_number')
                    ->default(null),
            ]);
    }
}
