<?php

namespace App\Filament\Resources\SavingTypes\Schemas;

use App\Enums\SavingInterestBasis;
use App\Enums\SavingInterestPayout;
use App\Models\SavingType;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class SavingTypeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Data Dasar')
                    ->columns(2)
                    ->schema([
                        Select::make('name')
                            ->label('Jenis Simpanan')
                            ->options([
                                'Simpanan Pokok' => 'Simpanan Pokok',
                                'Simpanan Wajib' => 'Simpanan Wajib',
                                'Simpanan Sukarela' => 'Simpanan Sukarela',
                            ])
                            ->live()
                            ->afterStateUpdated(function ($state, $set) {
                                $codeMap = [
                                    'Simpanan Pokok' => 'simpanan-pokok',
                                    'Simpanan Wajib' => 'simpanan-wajib',
                                    'Simpanan Sukarela' => 'simpanan-sukarela',
                                ];
                                $set('code', $codeMap[$state] ?? '');
                            })
                            ->required(),
                        TextInput::make('code')
                            ->label('Kode Jenis Simpanan')
                            ->readonly()
                            ->rules([
                                'required',
                                // Cek unik hanya pada record aktif; soft-deleted di-restore di CreateSavingType.
                                fn ($context, $record) => function ($attribute, $value, $fail) use ($context, $record) {
                                    $cooperativeId = Filament::getTenant()?->id ?? Auth::user()?->cooperative_id;

                                    $recordId = ($context === 'edit' && $record?->id) ? $record->id : null;

                                    $query = SavingType::query()
                                        ->where('cooperative_id', $cooperativeId)
                                        ->where('code', $value);

                                    if ($recordId) {
                                        $query->where('id', '!=', $recordId);
                                    }

                                    if ($query->exists()) {
                                        $fail('Kode Jenis Simpanan sudah digunakan di koperasi ini.');
                                    }
                                },
                            ])
                            ->placeholder('Kode otomatis')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('minimum_amount')
                            ->label('Jumlah Minimum')
                            ->placeholder('Contoh: 10.000')
                            ->prefix('Rp')
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                            ->minValue(0)
                            ->required()
                            ->numeric(),
                        Textarea::make('description')
                            ->label('Keterangan')
                            ->placeholder('Contoh: Simpanan untuk pembelian barang, pencairan pinjaman, dll.')
                            ->maxLength(500)
                            ->columnSpanFull(),
                    ]),
                Section::make('Aturan Setoran dan Penarikan')
                    ->columns(2)
                    ->schema([
                        Toggle::make('is_mandatory')
                            ->label('Wajib')
                            ->required(),
                        Toggle::make('is_withdrawable')
                            ->label('Bisa Ditarik')
                            ->required(),
                        Toggle::make('is_auto_generate_monthly')
                            ->label('Tagihan Otomatis Bulanan')
                            ->helperText('Tiap tanggal 1, tagihan sebesar jumlah minimum dibuat dan dikirim ke anggota yang punya rekening jenis ini.')
                            ->live()
                            ->required(),
                        TextInput::make('monthly_due_date')
                            ->label('Tanggal Jatuh Tempo Bulanan')
                            ->helperText('Hanya keterangan; belum memengaruhi status tagihan.')
                            ->placeholder('Contoh: 30')
                            ->hidden(fn ($get) => ! $get('is_auto_generate_monthly'))
                            ->numeric(),
                    ]),
                Section::make('Sisa Hasil Usaha (SHU)')
                    ->columns(2)
                    ->schema([
                        Toggle::make('counts_for_shu_capital')
                            ->label('Dihitung dalam Jasa Modal')
                            ->helperText('Saldo jenis ini ikut menentukan bagian Jasa Modal anggota saat SHU dibagikan. Sesuaikan dengan AD/ART atau keputusan RAT.')
                            ->default(true)
                            ->columnSpanFull(),
                    ]),
                Section::make('Jasa Simpanan')
                    ->description('Bunga atas saldo anggota. Biarkan 0 bila jenis simpanan ini tidak diberi jasa. Sesuaikan dengan AD/ART atau keputusan RAT.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('interest_rate')
                            ->label('Tarif per Tahun')
                            ->suffix('%')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(100)
                            ->step(0.01)
                            ->default(0)
                            ->live(onBlur: true)
                            ->required(),
                        Select::make('interest_basis')
                            ->label('Dihitung dari')
                            ->options(SavingInterestBasis::class)
                            ->default(SavingInterestBasis::DailyAverage->value)
                            ->selectablePlaceholder(false)
                            ->visible(fn (Get $get): bool => (float) $get('interest_rate') > 0)
                            ->required(),
                        Select::make('interest_payout')
                            ->label('Cara Bayar')
                            ->options(SavingInterestPayout::class)
                            ->default(SavingInterestPayout::ToBalance->value)
                            ->selectablePlaceholder(false)
                            ->visible(fn (Get $get): bool => (float) $get('interest_rate') > 0)
                            ->required(),
                    ]),
            ])->columns(1);
    }
}
