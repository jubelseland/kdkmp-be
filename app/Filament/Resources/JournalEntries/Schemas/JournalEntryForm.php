<?php

namespace App\Filament\Resources\JournalEntries\Schemas;

use App\Models\ChartOfAccount;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Components\Hidden;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\RawJs;

class JournalEntryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                // Mode Selection
                Section::make('')
                    ->schema([
                        ToggleButtons::make('entry_mode')
                            ->label('Mode Input')
                            ->options([
                                'simple' => 'Transaksi Sederhana',
                                'advanced' => 'Mode Akuntansi',
                            ])
                            ->icons([
                                'simple' => 'heroicon-o-sparkles',
                                'advanced' => 'heroicon-o-calculator',
                            ])
                            ->default('simple')
                            ->inline()
                            ->live()
                            ->helperText('Pilih mode input: Sederhana (untuk pengguna umum) atau Akuntansi (untuk yang paham debit-kredit)')
                            ->columnSpanFull(),
                    ]),

                // Simple Mode Form
                Section::make('Transaksi Sederhana')
                    ->description('Input transaksi dengan cara yang mudah dipahami')
                    ->icon('heroicon-o-currency-dollar')
                    ->schema([
                        Radio::make('transaction_type')
                            ->label('Jenis Transaksi')
                            ->options([
                                'money_in' => 'Terima Uang (Uang Masuk)',
                                'money_out' => 'Keluar Uang (Uang Keluar)',
                            ])
                            ->required()
                            ->live()
                            ->inline()
                            ->descriptions([
                                'money_in' => 'Contoh: Terima pembayaran penjualan, terima pinjaman, dll',
                                'money_out' => 'Contoh: Bayar supplier, bayar gaji, bayar beban, dll',
                            ]),

                        DatePicker::make('journal_date')
                            ->label('Tanggal Transaksi')
                            ->required()
                            ->default(now())
                            ->displayFormat('d/m/Y')
                            ->native(false),

                        TextInput::make('simple_amount')
                            ->label('Jumlah Uang')
                            ->required()
                            ->numeric()
                            ->prefix('Rp')
                            ->mask(RawJs::make('$money($input)'))
                            ->stripCharacters(',')
                            ->minValue(1)
                            ->helperText('Masukkan jumlah uang yang diterima atau dikeluarkan'),

                        ToggleButtons::make('payment_method')
                            ->label('Melalui')
                            ->options([
                                'cash' => 'Kas/Tunai',
                                'bank' => 'Bank/Transfer',
                            ])
                            ->icons([
                                'cash' => 'heroicon-o-banknotes',
                                'bank' => 'heroicon-o-building-library',
                            ])
                            ->default('cash')
                            ->required()
                            ->inline()
                            ->helperText('Pilih apakah transaksi melalui kas atau bank'),

                        Select::make('simple_category')
                            ->label('Kategori Transaksi')
                            ->options(function (callable $get) {
                                $type = $get('transaction_type');

                                if ($type === 'money_in') {
                                    return [
                                        'consignment_income' => 'Pendapatan Konsinyasi',
                                        'rental_income' => 'Pendapatan Sewa',
                                        'interest_income' => 'Pendapatan Bunga',
                                        'investment_income' => 'Pendapatan Hasil Investasi',
                                        'other_comprehensive_income' => 'Pendapatan Komprehensif Lainnya',
                                        'other_income' => 'Pendapatan Lainnya',
                                    ];
                                }

                                if ($type === 'money_out') {
                                    return [
                                        'salary' => 'Gaji dan Upah Karyawan',
                                        'utilities' => 'Listrik, Air dan Telepon',
                                        'maintenance' => 'Pemeliharaan dan Perbaikan',
                                        'supplies' => 'Perlengkapan',
                                        'rental_expense' => 'Sewa Tempat/Kendaraan/Alat',
                                        'admin_expense' => 'Administrasi dan Umum',
                                        'tax_expense' => 'Pajak',
                                        'promotion' => 'Promosi dan Pemasaran',
                                        'transportation' => 'Transportasi',
                                        'accommodation' => 'Akomodasi dan Konsumsi',
                                        'insurance' => 'Asuransi',
                                        'interest_expense' => 'Beban Bunga',
                                        'supervisor_expense' => 'Beban Pengawas dan Pengurus',
                                        'training_expense' => 'Beban Pembinaan',
                                        'meeting_expense' => 'Beban Rapat Anggota',
                                        'operational_other' => 'Beban Operasional Lainnya',
                                        'supplier_payment' => 'Bayar Utang Supplier',
                                        'other_expense' => 'Beban Lainnya',
                                    ];
                                }

                                return [];
                            })
                            ->required()
                            ->live()
                            ->searchable()
                            ->helperText('⚠️ CATATAN: Untuk Penjualan (POS/Online), Pembelian Barang, Simpanan, dan Pinjaman, gunakan menu khusus masing-masing (sudah ada jurnal otomatis)')
                            ->hintIcon('heroicon-o-information-circle')
                            ->hintColor('warning'),

                        Textarea::make('description')
                            ->label('Keterangan')
                            ->required()
                            ->maxLength(500)
                            ->rows(2)
                            ->placeholder('Contoh: Terima pembayaran dari customer, Bayar gaji bulan Desember, dll')
                            ->helperText('Jelaskan transaksi dengan detail'),

                        Hidden::make('journal_type')
                            ->default('general'),
                    ])
                    ->visible(fn(callable $get) => $get('entry_mode') === 'simple')
                    ->columns(2),

                // Advanced Mode Form (existing)
                Section::make('Informasi Jurnal')
                    ->description('Data dasar jurnal umum')
                    ->schema([
                        TextInput::make('journal_number')
                            ->label('Nomor Jurnal')
                            ->disabled()
                            ->dehydrated()
                            ->helperText('Nomor jurnal akan otomatis dibuat saat menyimpan'),

                        DatePicker::make('journal_date')
                            ->label('Tanggal Jurnal')
                            ->required()
                            ->default(now())
                            ->displayFormat('d/m/Y')
                            ->native(false)
                            ->visible(fn(callable $get) => $get('entry_mode') !== 'simple'),

                        ToggleButtons::make('journal_type')
                            ->label('Tipe Jurnal')
                            ->options([
                                'general' => 'Jurnal Umum',
                                'adjusting' => 'Jurnal Penyesuaian',
                                'closing' => 'Jurnal Penutup',
                                'opening_balance' => 'Saldo Awal',
                            ])
                            ->colors([
                                'general' => 'primary',
                                'adjusting' => 'warning',
                                'closing' => 'danger',
                                'opening_balance' => 'success',
                            ])
                            ->icons([
                                'general' => 'heroicon-o-document-text',
                                'adjusting' => 'heroicon-o-adjustments-horizontal',
                                'closing' => 'heroicon-o-lock-closed',
                                'opening_balance' => 'heroicon-o-arrow-down-on-square',
                            ])
                            ->default('general')
                            ->required()
                            ->inline()
                            ->visible(fn(callable $get) => $get('entry_mode') !== 'simple'),

                        Textarea::make('description')
                            ->label('Keterangan')
                            ->required()
                            ->maxLength(500)
                            ->rows(2)
                            ->placeholder('Masukkan keterangan jurnal...')
                            ->visible(fn(callable $get) => $get('entry_mode') !== 'simple'),

                        Textarea::make('notes')
                            ->label('Catatan')
                            ->maxLength(1000)
                            ->rows(3)
                            ->placeholder('Catatan tambahan (opsional)...')
                            ->visible(fn(callable $get) => $get('entry_mode') !== 'simple'),
                    ])
                    ->columns(2)
                    ->visible(fn(callable $get) => $get('entry_mode') === 'advanced'),

                Section::make('Detail Jurnal')
                    ->description('Masukkan detail debit dan kredit. Total debit harus sama dengan total kredit.')
                    ->visible(fn(callable $get) => $get('entry_mode') === 'advanced')
                    ->schema([
                        Repeater::make('details')
                            ->label('Detail Jurnal')
                            ->defaultItems(2)
                            ->minItems(2)
                            ->reorderable()
                            ->addActionLabel('Tambah Baris')
                            ->dehydrated(true)
                            ->columns(12)
                            ->schema([
                                Select::make('chart_of_account_id')
                                    ->label('Akun')
                                    ->options(function () {
                                        return ChartOfAccount::query()
                                            ->where('is_active', true)
                                            ->orderBy('account_type')
                                            ->orderBy('code')
                                            ->get()
                                            ->mapWithKeys(function ($account) {
                                                return [$account->id => "{$account->code} - {$account->name}"];
                                            });
                                    })
                                    ->searchable()
                                    ->preload()
                                    ->required()
                                    ->columnSpan(4),

                                TextInput::make('debit_amount')
                                    ->label('Debit')
                                    ->prefix('Rp')
                                    ->mask(RawJs::make('$money($input)'))
                                    ->stripCharacters(',')
                                    ->numeric()
                                    ->default(0)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (callable $set, callable $get, $state) {
                                        // Jika debit diisi, set credit ke 0
                                        if ($state > 0) {
                                            $set('credit_amount', 0);
                                        }
                                    })
                                    ->columnSpan(2),

                                TextInput::make('credit_amount')
                                    ->label('Kredit')
                                    ->prefix('Rp')
                                    ->mask(RawJs::make('$money($input)'))
                                    ->stripCharacters(',')
                                    ->numeric()
                                    ->default(0)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function (callable $set, callable $get, $state) {
                                        // Jika credit diisi, set debit ke 0
                                        if ($state > 0) {
                                            $set('debit_amount', 0);
                                        }
                                    })
                                    ->columnSpan(2),

                                TextInput::make('description')
                                    ->label('Keterangan')
                                    ->maxLength(255)
                                    ->columnSpan(4),
                            ]),
                    ]),
            ])
            ->columns(1);
    }
}
