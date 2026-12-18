<?php

namespace App\Filament\Resources\LoanTypes\Schemas;

use App\Models\LoanType;
use App\Services\LoanTypeService;
use Filament\Facades\Filament;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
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
                            ->live(onBlur: true)
                            ->helperText(function (Get $get, $context, $record): ?string {
                                if ($context === 'edit') {
                                    return null;
                                }

                                $cooperativeId = Filament::getTenant()?->id ?? Auth::user()?->cooperative_id;
                                $code = $get('code');

                                if (! $cooperativeId || ! $code) {
                                    return null;
                                }

                                $trashed = app(LoanTypeService::class)->findTrashedByCode((int) $cooperativeId, $code);

                                if ($trashed) {
                                    return "Kode \"{$code}\" pernah dipakai (\"{$trashed->name}\"). Menyimpan akan memulihkan data tersebut.";
                                }

                                return null;
                            })
                            ->rules([
                                'required',
                                // Custom unique rule for code per cooperative
                                fn ($context, $record) => function ($attribute, $value, $fail) use ($context, $record) {
                                    $cooperativeId = Filament::getTenant()?->id ?? Auth::user()?->cooperative_id;

                                    // Get record ID saat edit
                                    $recordId = ($context === 'edit' && $record?->id) ? $record->id : null;

                                    $query = LoanType::query()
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
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                            ->minValue(0)
                            ->required()
                            ->numeric(),
                        TextInput::make('max_amount')
                            ->label('Jumlah Maksimum')
                            ->placeholder('Contoh: 5.000.000')
                            ->prefix('Rp')
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                            ->minValue(0)
                            ->required()
                            ->numeric(),
                        TextInput::make('min_term_months')
                            ->label('Tenor Minimum (Bulan)')
                            ->placeholder('Kosongkan bila tanpa batas')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(60),
                        TextInput::make('max_term_months')
                            ->label('Tenor Maksimum (Bulan)')
                            ->placeholder('Kosongkan bila tanpa batas')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(60)
                            ->gte('min_term_months'),
                        TextInput::make('max_savings_multiplier')
                            ->label('Plafon Maksimum (Kelipatan Simpanan)')
                            ->placeholder('Contoh: 3 (kosongkan untuk menonaktifkan)')
                            ->suffix('x total simpanan')
                            ->numeric()
                            ->minValue(0.01)
                            ->helperText('Total pinjaman berjalan anggota tidak boleh melebihi kelipatan ini dari total simpanannya.'),
                        TextInput::make('interest_rate')
                            ->label('Bunga Per Bulan')
                            ->placeholder('Contoh: 1,5')
                            ->suffix('%')
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 2)
                            ->required()
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(2)
                            ->helperText('Gunakan koma untuk desimal, contoh: 1,6'),
                        TextInput::make('admin_fee')
                            ->label('Biaya Administrasi')
                            ->placeholder('Contoh: 10.000')
                            ->prefix('Rp')
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                            ->minValue(0)
                            ->required()
                            ->numeric(),

                        ToggleButtons::make('provision_fee_type')
                            ->label('Tipe Biaya Provisi')
                            ->options([
                                'nominal' => 'Nominal',
                                'percentage' => 'Persentase',
                            ])
                            ->inline()
                            ->default('nominal')
                            ->live()
                            ->afterStateUpdated(fn (callable $set) => $set('provision_fee_value', null))
                            ->required(),
                        TextInput::make('provision_fee_value')
                            ->label('Biaya Provisi (Nominal)')
                            ->placeholder('Contoh: 10.000')
                            ->prefix('Rp')
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                            ->minValue(0)
                            ->required(fn (Get $get): bool => ($get('provision_fee_type') ?? 'nominal') === 'nominal')
                            ->numeric()
                            ->visible(fn (Get $get): bool => ($get('provision_fee_type') ?? 'nominal') === 'nominal')
                            ->helperText('Isi nilai dalam Rupiah'),
                        TextInput::make('provision_fee_value')
                            ->label('Biaya Provisi (Persentase)')
                            ->placeholder('Contoh: 2,5')
                            ->suffix('%')
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 2)
                            ->minValue(0)
                            ->maxValue(100)
                            ->required(fn (Get $get): bool => $get('provision_fee_type') === 'percentage')
                            ->numeric()
                            ->visible(fn (Get $get): bool => $get('provision_fee_type') === 'percentage')
                            ->helperText('Gunakan koma untuk desimal, contoh: 1,6'),

                        ToggleButtons::make('other_fee_type')
                            ->label('Tipe Biaya Lain-Lain')
                            ->options([
                                'nominal' => 'Nominal',
                                'percentage' => 'Persentase',
                            ])
                            ->inline()
                            ->default('nominal')
                            ->live()
                            ->afterStateUpdated(fn (callable $set) => $set('other_fee_value', null))
                            ->required(),
                        TextInput::make('other_fee_value')
                            ->label('Biaya Lain-Lain (Nominal)')
                            ->placeholder('Contoh: 5.000')
                            ->prefix('Rp')
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                            ->minValue(0)
                            ->required(fn (Get $get): bool => ($get('other_fee_type') ?? 'nominal') === 'nominal')
                            ->numeric()
                            ->visible(fn (Get $get): bool => ($get('other_fee_type') ?? 'nominal') === 'nominal')
                            ->helperText('Isi nilai dalam Rupiah'),
                        TextInput::make('other_fee_value')
                            ->label('Biaya Lain-Lain (Persentase)')
                            ->placeholder('Contoh: 1,6')
                            ->suffix('%')
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 2)
                            ->minValue(0)
                            ->maxValue(100)
                            ->required(fn (Get $get): bool => $get('other_fee_type') === 'percentage')
                            ->numeric()
                            ->visible(fn (Get $get): bool => $get('other_fee_type') === 'percentage')
                            ->helperText('Gunakan koma untuk desimal, contoh: 1,6'),

                        TextInput::make('penalty_rate')
                            ->label('Denda Keterlambatan')
                            ->placeholder('Contoh: 5 atau 2,5')
                            ->suffix('%')
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 2)
                            ->required()
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(100)
                            ->helperText('Gunakan koma untuk desimal, contoh: 1,6'),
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
                            ->addActionLabel('Tambah Dokumen'),
                        Textarea::make('description')
                            ->label('Keterangan')
                            ->placeholder('Contoh: Pinjaman untuk pembelian barang, pencairan pinjaman, dll.')
                            ->maxLength(500)
                            ->rows(3),
                    ]),
            ]);
    }
}
