<?php

namespace App\Filament\Resources\ShuAllocationSettings\Schemas;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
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
                    ->description('Pengaturan dasar alokasi SHU')
                    ->icon(Heroicon::Cog6Tooth)
                    ->schema([
                        Toggle::make('is_active')
                            ->label('Aktif')
                            ->helperText('Hanya satu pengaturan yang aktif per koperasi')
                            ->default(true)
                            ->required(),
                        Textarea::make('description')
                            ->label('Keterangan')
                            ->placeholder('Keterangan pengaturan alokasi SHU')
                            ->rows(3)
                            ->columnSpanFull(),
                    ])
                    ->columns(1),

                Section::make('Item Alokasi SHU')
                    ->description('Tambahkan item alokasi SHU. Total persentase harus 100%')
                    ->icon(Heroicon::ListBullet)
                    ->schema([
                        Repeater::make('items')
                            ->label('Item Alokasi')
                            ->relationship('items')
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (callable $set, callable $get) {
                                // Recalculate total percentage whenever items change
                                $items = (array) ($get('items') ?? []);
                                $total = collect($items)->sum(function ($item) {
                                    return (float) ($item['percentage'] ?? 0);
                                });
                                $set('total_percentage', $total);
                            })
                            ->schema([
                                TextInput::make('name')
                                    ->label('Nama Alokasi')
                                    ->placeholder('Contoh: Jasa Modal, Jasa Usaha, Cadangan')
                                    ->required()
                                    ->maxLength(255)
                                    ->columnSpan(4),
                                TextInput::make('code')
                                    ->label('Kode')
                                    ->placeholder('Contoh: jasa_modal, jasa_usaha')
                                    ->helperText('Kode identifikasi (opsional)')
                                    ->maxLength(255)
                                    ->columnSpan(3),
                                TextInput::make('percentage')
                                    ->label('Persentase (%)')
                                    ->numeric()
                                    ->suffix('%')
                                    ->required()
                                    ->minValue(0)
                                    ->maxValue(100)
                                    ->step(0.01)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (callable $set, callable $get) {
                                        // Recalculate total percentage
                                        $items = (array) ($get('../../items') ?? []);
                                        $total = collect($items)->sum(function ($item) {
                                            return (float) ($item['percentage'] ?? 0);
                                        });
                                        $set('../../total_percentage', $total);
                                    })
                                    ->columnSpan(2),
                                TextInput::make('order')
                                    ->label('Urutan')
                                    ->numeric()
                                    ->default(0)
                                    ->required()
                                    ->columnSpan(1),
                                Textarea::make('description')
                                    ->label('Keterangan')
                                    ->placeholder('Keterangan tambahan (opsional)')
                                    ->rows(2)
                                    ->columnSpanFull(),
                            ])
                            ->columns(10)
                            ->addActionLabel('Tambah Item Alokasi')
                            ->reorderable()
                            ->itemLabel(fn(array $state): ?string => ($state['name'] ?? '') . ' (' . number_format((float)($state['percentage'] ?? 0), 2) . '%)')
                            ->collapsible()
                            ->defaultItems(1)
                            ->required()
                            ->minItems(1),
                        TextInput::make('total_percentage')
                            ->label('Total Persentase')
                            ->suffix('%')
                            ->numeric()
                            ->readOnly()
                            ->dehydrated(false)
                            ->default(0)
                            ->live()
                            ->afterStateHydrated(function (callable $set, callable $get) {
                                $items = (array) ($get('items') ?? []);
                                $total = collect($items)->sum(function ($item) {
                                    return (float) ($item['percentage'] ?? 0);
                                });
                                $set('total_percentage', $total);
                            })
                            ->helperText(function (callable $get) {
                                $total = (float) ($get('total_percentage') ?? 0);
                                $diff = abs($total - 100);
                                if ($diff < 0.01) {
                                    return 'Total persentase sudah tepat 100% ✓';
                                }
                                return "Total persentase: " . number_format($total, 2) . "%. Kurang " . number_format(100 - $total, 2) . "% untuk mencapai 100%.";
                            })
                            ->extraAttributes(function (callable $get) {
                                $total = (float) ($get('total_percentage') ?? 0);
                                $diff = abs($total - 100);
                                return [
                                    'class' => 'font-bold text-lg ' . ($diff < 0.01 ? 'text-success-600' : 'text-danger-600'),
                                ];
                            })
                            ->columnSpanFull(),
                    ]),
            ])
            ->columns(1);
    }
}
