<?php

namespace App\Filament\Resources\SavingTransactions\Schemas;

use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Schema;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\ToggleButtons;
use Filament\Support\RawJs;
use Illuminate\Support\Facades\Auth;

class SavingTransactionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Wizard::make([
                    Step::make('transaction_info')
                        ->label('Informasi Transaksi')
                        ->icon('heroicon-o-document-text')
                        ->completedIcon('heroicon-o-check-circle')
                        ->description('Pilih jenis transaksi')
                        ->schema([
                            TextInput::make('reference_number')
                                ->label('Nomor Referensi')
                                ->maxLength(100)
                                ->disabled()
                                ->dehydrated()
                                ->default(fn() => self::generateReferenceNumber()),

                            ToggleButtons::make('transaction_type')
                                ->label('Jenis Transaksi')
                                ->options([
                                    'pokok' => 'Simpanan Pokok',
                                    'wajib' => 'Simpanan Wajib',
                                    'sukarela' => 'Simpanan Sukarela',
                                    'penarikan' => 'Penarikan',
                                ])
                                ->colors([
                                    'pokok' => 'primary',
                                    'wajib' => 'info',
                                    'sukarela' => 'success',
                                    'penarikan' => 'danger',
                                ])
                                ->icons([
                                    'pokok' => 'heroicon-o-banknotes',
                                    'wajib' => 'heroicon-o-check-circle',
                                    'sukarela' => 'heroicon-o-plus-circle',
                                    'penarikan' => 'heroicon-o-minus-circle',
                                ])
                                ->inline()
                                ->required()
                                ->live(),

                            Select::make('saving_account_id')
                                ->label('Rekening Simpanan')
                                ->options(function () {
                                    return SavingAccount::with(['member', 'savingType'])
                                        ->where('cooperative_id', Auth::user()->cooperative_id)
                                        ->get()
                                        ->mapWithKeys(function ($account) {
                                            return [
                                                $account->id => $account->member->full_name . ' - ' . $account->savingType->name . ' - ' . $account->account_number
                                            ];
                                        });
                                })
                                ->searchable()
                                ->preload()
                                ->required(),

                            DatePicker::make('transaction_date')
                                ->label('Tanggal Transaksi')
                                ->default(now())
                                ->required(),

                            Textarea::make('description')
                                ->label('Keterangan')
                                ->placeholder('Catatan transaksi (opsional)')
                                ->rows(3),
                        ]),

                    Step::make('amount')
                        ->label('Jumlah Transaksi')
                        ->icon('heroicon-o-banknotes')
                        ->completedIcon('heroicon-o-check-circle')
                        ->description('Masukkan jumlah transaksi')
                        ->schema([
                            TextInput::make('amount')
                                ->label('Jumlah Transaksi')
                                ->numeric()
                                ->prefix('Rp')
                                ->required()
                                ->placeholder('10,000')
                                ->mask(RawJs::make('$money($input)'))
                                ->stripCharacters(',')
                                ->minValue(10000),
                        ]),

                    Step::make('payment_method')
                        ->label('Metode Pembayaran')
                        ->icon('heroicon-o-credit-card')
                        ->completedIcon('heroicon-o-check-circle')
                        ->description('Pilih metode pembayaran')
                        ->schema([
                            Select::make('payment_method_id')
                                ->label('Metode Pembayaran')
                                ->options(PaymentMethod::all()->pluck('name', 'id'))
                                ->searchable()
                                ->preload()
                                ->required(),

                            FileUpload::make('transfer_proof')
                                ->label('Bukti Transfer')
                                ->image()
                                ->maxSize(2048)
                                ->directory('transfer-proofs')
                                ->visibility('private')
                        ]),
                ])
            ])->columns(1);
    }

    /**
     * Generate reference number untuk transaksi
     * Format: TRX[TANGGAL][BULAN][TAHUN][RANDOM]
     * Contoh: TRX10102025ECFG
     */
    public static function generateReferenceNumber(): string
    {
        // Prefix TRX
        $prefix = 'TRX';

        // Tanggal saat ini
        $date = now();
        $day = $date->format('d');      // 2 digit tanggal
        $month = $date->format('m');    // 2 digit bulan
        $year = $date->format('Y');     // 4 digit tahun

        // Generate random string 4 karakter
        $random = strtoupper(substr(str_shuffle('ABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, 4));

        return $prefix . $day . $month . $year . $random;
    }
}
