<?php

namespace App\Filament\Resources\CashLedgers\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class CashLedgerInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('cooperative.name')
                    ->label('Cooperative'),
                TextEntry::make('reference_type'),
                TextEntry::make('reference_id')
                    ->numeric(),
                TextEntry::make('reference_number'),
                TextEntry::make('member.id')
                    ->label('Member')
                    ->placeholder('-'),
                TextEntry::make('paymentMethod.name')
                    ->label('Payment method')
                    ->placeholder('-'),
                TextEntry::make('transaction_date')
                    ->dateTime(),
                TextEntry::make('inflow')
                    ->numeric(),
                TextEntry::make('outflow')
                    ->numeric(),
                TextEntry::make('description')
                    ->placeholder('-')
                    ->columnSpanFull(),
                TextEntry::make('status'),
                TextEntry::make('posted_by')
                    ->numeric()
                    ->placeholder('-'),
                TextEntry::make('posted_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('reversed_by')
                    ->numeric()
                    ->placeholder('-'),
                TextEntry::make('reversed_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('created_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('updated_at')
                    ->dateTime()
                    ->placeholder('-'),
            ]);
    }
}
