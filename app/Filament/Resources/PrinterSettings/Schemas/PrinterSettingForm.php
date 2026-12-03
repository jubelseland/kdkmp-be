<?php

namespace App\Filament\Resources\PrinterSettings\Schemas;

use App\Models\PrinterSetting;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class PrinterSettingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Cara cetak struk')
                    ->description('Dipakai kasir sebagai pilihan awal saat mencetak struk.')
                    ->schema([
                        Select::make('default_method')
                            ->label('Cara cetak bawaan')
                            ->options(PrinterSetting::METHODS)
                            ->default(PrinterSetting::METHOD_BLUETOOTH)
                            ->native(false)
                            ->selectablePlaceholder(false)
                            ->required()
                            ->live(),

                        TextInput::make('cable_printer_name')
                            ->label('Nama printer kabel')
                            ->placeholder((string) config('pos.printer_name', 'POS-PRINTER'))
                            ->helperText('Nama printer thermal yang dibagikan (share) di Windows. Kosongkan untuk memakai nilai bawaan.')
                            ->maxLength(255)
                            ->suffixAction(
                                Action::make('testCable')
                                    ->label('Test Cetak')
                                    ->icon(Heroicon::OutlinedPrinter)
                                    ->tooltip('Cetak struk percobaan ke printer ini')
                                    ->action(fn ($livewire) => $livewire->testCable()),
                            )
                            ->visible(fn (Get $get): bool => $get('default_method') === PrinterSetting::METHOD_CABLE),
                    ]),
            ]);
    }
}
