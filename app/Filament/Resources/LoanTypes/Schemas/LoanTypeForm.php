<?php

namespace App\Filament\Resources\LoanTypes\Schemas;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Support\RawJs;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\KeyValue;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;

class LoanTypeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                // Card 1: Nama & Kode
                Section::make('Informasi Dasar')
                    ->icon('heroicon-o-identification')
                    ->description('Informasi dasar jenis pinjaman')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama Jenis Pinjaman')
                            ->placeholder('Contoh: Pinjaman Usaha')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('code')
                            ->label('Kode Jenis Pinjaman')
                            ->placeholder('Contoh: PJ')
                            ->rules([
                                'required',
                                // Custom unique rule for code per cooperative
                                fn($context, $record) => function ($attribute, $value, $fail) use ($context, $record) {
                                    $cooperativeId = Filament::getTenant()?->id ?? Auth::user()?->cooperative_id;

                                    // Get record ID saat edit
                                    $recordId = ($context === 'edit' && $record?->id) ? $record->id : null;

                                    $query = \App\Models\LoanType::query()
                                        ->where('cooperative_id', $cooperativeId)
                                        ->where('code', $value);

                                    // Exclude current record saat edit
                                    if ($recordId) {
                                        $query->where('id', '!=', $recordId);
                                    }

                                    if ($query->exists()) {
                                        $fail('Kode Jenis Pinjaman sudah digunakan di koperasi ini.');
                                    }
                                },
                            ])
                            ->required()
                            ->maxLength(255),
                    ])->columnSpanFull(),

                // Card 2: Jumlah & Tarif
                Section::make('Jumlah & Tarif')
                    ->icon('heroicon-o-currency-dollar')
                    ->description('Jumlah pinjaman dan tarif yang berlaku')
                    ->schema([
                        TextInput::make('min_amount')
                            ->label('Jumlah Minimum')
                            ->placeholder('Contoh: 100.000')
                            ->prefix('Rp')
                            ->mask(RawJs::make('$money($input)'))
                            ->stripCharacters(',')
                            ->required()
                            ->numeric(),
                        TextInput::make('max_amount')
                            ->label('Jumlah Maksimum')
                            ->placeholder('Contoh: 5.000.000')
                            ->prefix('Rp')
                            ->mask(RawJs::make('$money($input)'))
                            ->stripCharacters(',')
                            ->required()
                            ->numeric(),
                        TextInput::make('interest_rate')
                            ->label('Bunga Per Bulan')
                            ->placeholder('Contoh: 10')
                            ->suffix('%')
                            ->required()
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(100),
                        TextInput::make('admin_fee')
                            ->label('Biaya Administrasi')
                            ->placeholder('Contoh: 10.000')
                            ->prefix('Rp')
                            ->mask(RawJs::make('$money($input)'))
                            ->stripCharacters(',')
                            ->required()
                            ->numeric(),
                        TextInput::make('penalty_rate')
                            ->label('Denda Keterlambatan')
                            ->placeholder('Contoh: 5')
                            ->suffix('%')
                            ->required()
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(100),
                    ]),

                // Card 3: Dokumen & Keterangan
                Section::make('Dokumen & Keterangan')
                    ->icon('heroicon-o-document-text')
                    ->description('Dokumen yang diperlukan dan keterangan tambahan')
                    ->schema([
                        KeyValue::make('required_documents')
                            ->label('Dokumen yang Diperlukan')
                            ->keyLabel('Nama Dokumen')
                            ->valueLabel('Deskripsi')
                            ->addActionLabel('Tambah Dokumen')
                            ->required(),
                        Textarea::make('description')
                            ->label('Keterangan')
                            ->placeholder('Contoh: Pinjaman untuk pembelian barang, pencairan pinjaman, dll.')
                            ->maxLength(500)
                            ->rows(3),
                    ]),
            ]);
    }
}
