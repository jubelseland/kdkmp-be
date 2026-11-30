<?php

namespace App\Filament\Resources\Regencies\Schemas;

use App\Models\Province;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class RegencyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->schema([
                        Select::make('province_id')
                            ->label('Provinsi')
                            ->options(fn () => Province::query()->orderBy('name')->pluck('name', 'id'))
                            ->required()
                            ->searchable(),
                        TextInput::make('code')
                            ->label('Kode Kota/Kabupaten')
                            ->placeholder('Contoh: 3603')
                            ->required()
                            ->maxLength(4)
                            ->unique(),
                        TextInput::make('name')
                            ->label('Nama Kota/Kabupaten')
                            ->placeholder('Contoh: Tangerang')
                            ->required()
                            ->maxLength(255),
                    ]),
            ])->columns(1);
    }
}
