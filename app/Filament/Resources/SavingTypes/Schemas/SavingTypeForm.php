<?php

namespace App\Filament\Resources\SavingTypes\Schemas;

use Filament\Schemas\Schema;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Support\RawJs;

class SavingTypeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Jenis Simpanan')
                    ->schema([
                        TextInput::make('name')
                            ->label('Jenis Simpanan')
                            ->placeholder('Contoh: Simpanan Pokok')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('code')
                            ->label('Kode Jenis Simpanan')
                            ->placeholder('Contoh: SPK')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('minimum_amount')
                            ->label('Jumlah Minimum')
                            ->placeholder('Contoh: 10.000')
                            ->prefix('Rp')
                            ->mask(RawJs::make('$money($input)'))
                            ->stripCharacters(',')
                            ->required()
                            ->numeric(),
                        Toggle::make('is_mandatory')
                            ->label('Wajib')
                            ->required(),
                        Toggle::make('is_withdrawable')
                            ->label('Bisa Ditarik')
                            ->required(),
                        Toggle::make('is_auto_generate_monthly')
                            ->label('Auto Generate Bulanan')
                            ->live()
                            ->required(),
                        TextInput::make('monthly_due_date')
                            ->label('Tanggal Jatuh Tempo Bulanan')
                            ->placeholder('Contoh: 30')
                            ->hidden(fn($get) => ! $get('is_auto_generate_monthly'))
                            ->numeric(),
                        Textarea::make('description')
                            ->label('Keterangan')
                            ->placeholder('Contoh: Simpanan untuk pembelian barang, pencairan pinjaman, dll.')
                            ->maxLength(500),
                    ]),
            ])->columns(1);
    }
}
