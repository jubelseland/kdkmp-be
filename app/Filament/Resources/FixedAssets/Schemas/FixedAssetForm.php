<?php

namespace App\Filament\Resources\FixedAssets\Schemas;

use App\Models\ChartOfAccount;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Support\RawJs;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;

class FixedAssetForm
{
    /**
     * Get account mapping based on asset type
     */
    private static function getAccountMappingByAssetType(string $assetType): array
    {
        return match ($assetType) {
            'peralatan' => [
                'chart_of_account' => '1201', // Peralatan dan Inventaris
                'depreciation_account' => '5216', // Beban Penyusutan Peralatan
                'accumulation_account' => '1202', // Akumulasi Penyusutan Peralatan
            ],
            'mesin' => [
                'chart_of_account' => '1203', // Mesin
                'depreciation_account' => '5217', // Beban Penyusutan Mesin
                'accumulation_account' => '1204', // Akumulasi Penyusutan Mesin
            ],
            'kendaraan' => [
                'chart_of_account' => '1205', // Kendaraan
                'depreciation_account' => '5218', // Beban Penyusutan Kendaraan
                'accumulation_account' => '1206', // Akumulasi Penyusutan Kendaraan
            ],
            'bangunan' => [
                'chart_of_account' => '1207', // Bangunan
                'depreciation_account' => '5219', // Beban Penyusutan Bangunan
                'accumulation_account' => '1208', // Akumulasi Penyusutan Bangunan
            ],
            default => [
                'chart_of_account' => '1210', // Aset Tetap Lainnya
                'depreciation_account' => '5220', // Beban Penyusutan Aset Tetap Lainnya
                'accumulation_account' => '1211', // Akumulasi Penyusutan Aset Tetap Lainnya
            ],
        };
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Dasar Aset')
                    ->description('Data dasar aset tetap')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                TextInput::make('asset_name')
                                    ->label('Nama Aset')
                                    ->placeholder('Contoh: Mobil Kijang, Mesin Produksi')
                                    ->required()
                                    ->maxLength(255)
                                    ->columnSpan(2),

                                ToggleButtons::make('asset_type')
                                    ->label('Jenis Aset')
                                    ->options([
                                        'peralatan' => 'Peralatan',
                                        'mesin' => 'Mesin',
                                        'kendaraan' => 'Kendaraan',
                                        'bangunan' => 'Bangunan',
                                        'tanah' => 'Tanah',
                                        'lainnya' => 'Lainnya',
                                    ])
                                    ->default('lainnya')
                                    ->required()
                                    ->inline()
                                    ->live()
                                    ->afterStateUpdated(function (callable $set, $state) {
                                        // Auto-map akun berdasarkan jenis aset
                                        if ($state) {
                                            $mapping = self::getAccountMappingByAssetType($state);

                                            // Set akun aset
                                            $assetAccount = ChartOfAccount::where('code', $mapping['chart_of_account'])
                                                ->where('is_active', true)
                                                ->first();
                                            if ($assetAccount) {
                                                $set('chart_of_account_id', $assetAccount->id);
                                            }

                                            // Set akun beban penyusutan
                                            $depreciationAccount = ChartOfAccount::where('code', $mapping['depreciation_account'])
                                                ->where('is_active', true)
                                                ->first();
                                            if ($depreciationAccount) {
                                                $set('depreciation_account_id', $depreciationAccount->id);
                                            }

                                            // Set akun akumulasi penyusutan
                                            $accumulationAccount = ChartOfAccount::where('code', $mapping['accumulation_account'])
                                                ->where('is_active', true)
                                                ->first();
                                            if ($accumulationAccount) {
                                                $set('accumulation_account_id', $accumulationAccount->id);
                                            }
                                        }
                                    }),

                                DatePicker::make('purchase_date')
                                    ->label('Tanggal Perolehan')
                                    ->required()
                                    ->default(now())
                                    ->displayFormat('d/m/Y')
                                    ->native(false),

                                TextInput::make('purchase_price')
                                    ->label('Harga Beli')
                                    ->placeholder('0')
                                    ->required()
                                    ->numeric()
                                    ->prefix('Rp')
                                    ->mask(RawJs::make('$money($input)'))
                                    ->stripCharacters(',')
                                    ->step(0.01),

                                ToggleButtons::make('payment_method_type')
                                    ->label('Metode Pembayaran')
                                    ->options([
                                        'cash' => 'Tunai',
                                        'bank' => 'Bank Transfer',
                                        'utang' => 'Utang/Kredit',
                                    ])
                                    ->default('cash')
                                    ->required()
                                    ->inline()
                                    ->helperText('Metode pembayaran untuk pembelian aset. Akan digunakan untuk jurnal pembelian.'),
                            ]),
                    ]),

                Section::make('Pengaturan Penyusutan')
                    ->description('Konfigurasi metode dan periode penyusutan aset')
                    ->schema([
                        Grid::make(3)
                            ->schema([
                                TextInput::make('useful_life_value')
                                    ->label('Umur Ekonomis')
                                    ->placeholder('5')
                                    ->required()
                                    ->numeric()
                                    ->minValue(1)
                                    ->helperText('Masukkan nilai umur ekonomis'),

                                ToggleButtons::make('useful_life_unit')
                                    ->label('Unit')
                                    ->options([
                                        'years' => 'Tahun',
                                        'months' => 'Bulan',
                                    ])
                                    ->default('years')
                                    ->required()
                                    ->inline()
                                    ->helperText('Pilih unit: Tahun atau Bulan'),

                                TextInput::make('residual_value')
                                    ->label('Nilai Residu')
                                    ->placeholder('0')
                                    ->required()
                                    ->numeric()
                                    ->prefix('Rp')
                                    ->mask(RawJs::make('$money($input)'))
                                    ->stripCharacters(',')
                                    ->step(0.01)
                                    ->default(0)
                                    ->helperText('Nilai sisa setelah habis disusutkan (bisa 0)'),
                            ]),
                    ]),

                Section::make('Mapping Akun')
                    ->description('Akun akan otomatis terisi berdasarkan jenis aset. Bisa diubah jika diperlukan.')
                    ->collapsible()
                    ->schema([
                        Grid::make(3)
                            ->schema([
                                Select::make('chart_of_account_id')
                                    ->label('Akun Aset')
                                    ->options(function () {
                                        return ChartOfAccount::query()
                                            ->where('is_active', true)
                                            ->whereIn('code', ['1201', '1203', '1205', '1207', '1209', '1210'])
                                            ->orderBy('code')
                                            ->get()
                                            ->mapWithKeys(function ($account) {
                                                return [$account->id => "{$account->code} - {$account->name}"];
                                            });
                                    })
                                    ->searchable()
                                    ->preload()
                                    ->required(),

                                Select::make('depreciation_account_id')
                                    ->label('Akun Beban Penyusutan')
                                    ->options(function () {
                                        return ChartOfAccount::query()
                                            ->where('is_active', true)
                                            ->whereIn('code', ['5216', '5217', '5218', '5219', '5220'])
                                            ->orderBy('code')
                                            ->get()
                                            ->mapWithKeys(function ($account) {
                                                return [$account->id => "{$account->code} - {$account->name}"];
                                            });
                                    })
                                    ->searchable()
                                    ->preload()
                                    ->required(),

                                Select::make('accumulation_account_id')
                                    ->label('Akun Akumulasi Penyusutan')
                                    ->options(function () {
                                        return ChartOfAccount::query()
                                            ->where('is_active', true)
                                            ->whereIn('code', ['1202', '1204', '1206', '1208', '1211'])
                                            ->orderBy('code')
                                            ->get()
                                            ->mapWithKeys(function ($account) {
                                                return [$account->id => "{$account->code} - {$account->name}"];
                                            });
                                    })
                                    ->searchable()
                                    ->preload()
                                    ->required(),
                            ]),
                    ]),

                Section::make('Catatan')
                    ->collapsible()
                    ->schema([
                        Textarea::make('notes')
                            ->label('Catatan')
                            ->placeholder('Catatan tambahan tentang aset ini...')
                            ->rows(3)
                            ->maxLength(1000)
                            ->columnSpanFull(),
                    ]),
            ])->columns(1);
    }
}
