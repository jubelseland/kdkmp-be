<?php

namespace App\Filament\Resources\CourierWithdrawals\Schemas;

use App\Models\Courier;
use App\Models\CourierBankAccount;
use App\Models\CourierWallet;
use App\Support\CurrencyInputHelper;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;

class CourierWithdrawalForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Penarikan')
                    ->schema([
                        Select::make('courier_id')
                            ->label('Kurir')
                            ->relationship('courier', 'name')
                            ->searchable()
                            ->preload()
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(function ($state, callable $set) {
                                // Reset bank account saat courier berubah
                                $set('courier_bank_id', null);
                            })
                            ->helperText('Pilih kurir yang akan melakukan penarikan saldo'),

                        Placeholder::make('wallet_balance')
                            ->label('Informasi Saldo')
                            ->content(function ($get) {
                                $courierId = $get('courier_id');
                                if (! $courierId) {
                                    return 'Pilih kurir terlebih dahulu';
                                }

                                $wallet = CourierWallet::where('courier_id', $courierId)->first();
                                if (! $wallet) {
                                    return 'Rp 0,00 (Wallet belum dibuat)';
                                }

                                $availableBalance = $wallet->getAvailableBalance();
                                $currentBalance = (float) $wallet->balance;
                                $pendingWithdrawals = $wallet->getPendingWithdrawalsTotal();

                                $html = '<div class="space-y-1">';
                                $html .= '<div class="text-sm"><strong>Saldo Tersedia:</strong> <span class="text-success-600 font-semibold">Rp '.Number::format($availableBalance, locale: 'id').'</span></div>';
                                $html .= '<div class="text-xs text-gray-500">Saldo Saat Ini: Rp '.Number::format($currentBalance, locale: 'id').'</div>';
                                if ($pendingWithdrawals > 0) {
                                    $html .= '<div class="text-xs text-warning-600">Penarikan Pending: Rp '.Number::format($pendingWithdrawals, locale: 'id').'</div>';
                                }
                                $html .= '</div>';

                                return new HtmlString($html);
                            })
                            ->visible(fn ($get) => ! empty($get('courier_id'))),

                        Select::make('courier_bank_id')
                            ->label('Rekening Bank')
                            ->options(function ($get) {
                                $courierId = $get('courier_id');
                                if (! $courierId) {
                                    return [];
                                }

                                return CourierBankAccount::where('courier_id', $courierId)
                                    ->get()
                                    ->mapWithKeys(function ($account) {
                                        $label = $account->bank_name.' - '.$account->account_number;
                                        if ($account->is_primary) {
                                            $label .= ' (Utama)';
                                        }

                                        return [$account->id => $label];
                                    });
                            })
                            ->required()
                            ->reactive()
                            ->visible(fn ($get) => ! empty($get('courier_id')))
                            ->helperText('Pilih rekening bank tujuan penarikan')
                            ->afterStateUpdated(function ($state, callable $set, $get) {
                                // Auto-fill bank info jika perlu (untuk backward compatibility)
                                if ($state) {
                                    $bankAccount = CourierBankAccount::find($state);
                                    if ($bankAccount) {
                                        // Info bank sudah ada di courier_bank_id, tidak perlu set manual
                                    }
                                }
                            }),

                        TextInput::make('amount')
                            ->label('Jumlah Penarikan')
                            ->required()
                            ->prefix('Rp')
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                            ->numeric()
                            ->minValue(10000)
                            ->reactive()
                            ->afterStateUpdated(function ($state, callable $set, $get) {
                                // Validasi tidak boleh melebihi saldo tersedia
                                $courierId = $get('courier_id');
                                if ($courierId && $state) {
                                    $wallet = CourierWallet::where('courier_id', $courierId)->first();
                                    if ($wallet) {
                                        $availableBalance = $wallet->getAvailableBalance();
                                        $amount = CurrencyInputHelper::parseRupiah($state);
                                        if ($amount > $availableBalance) {
                                            $set('amount', $availableBalance);
                                        }
                                    }
                                }
                            })
                            ->rules([
                                function ($get) {
                                    return function (string $attribute, $value, \Closure $fail) use ($get) {
                                        $courierId = $get('courier_id');
                                        if (! $courierId) {
                                            return;
                                        }

                                        $wallet = CourierWallet::where('courier_id', $courierId)->first();
                                        if (! $wallet) {
                                            $fail('Wallet kurir belum dibuat');

                                            return;
                                        }

                                        $amount = CurrencyInputHelper::parseRupiah($value);
                                        $availableBalance = $wallet->getAvailableBalance();
                                        if ($amount > $availableBalance) {
                                            $fail('Jumlah penarikan tidak boleh melebihi saldo tersedia (Rp '.Number::format($availableBalance, locale: 'id').')');
                                        }

                                        if ($amount < 10000) {
                                            $fail('Jumlah penarikan minimum Rp 10.000');
                                        }
                                    };
                                },
                            ])
                            ->helperText(function ($get) {
                                $courierId = $get('courier_id');
                                if (! $courierId) {
                                    return 'Pilih kurir terlebih dahulu';
                                }

                                $wallet = CourierWallet::where('courier_id', $courierId)->first();
                                if (! $wallet) {
                                    return 'Wallet kurir belum dibuat';
                                }

                                $availableBalance = $wallet->getAvailableBalance();

                                return 'Maksimal: Rp '.Number::format($availableBalance, locale: 'id');
                            }),

                        DatePicker::make('request_date')
                            ->label('Tanggal Permintaan')
                            ->required()
                            ->default(now())
                            ->displayFormat('d/m/Y')
                            ->native(false),

                        Textarea::make('notes')
                            ->label('Catatan')
                            ->placeholder('Catatan tambahan (opsional)')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ])->columns(1);
    }
}
