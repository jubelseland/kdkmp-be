<?php

namespace App\Filament\Resources\SavingWithdrawals\Schemas;

use App\Models\MemberBankAccount;
use App\Models\SavingAccount;
use App\Support\CurrencyInputHelper;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SavingWithdrawalForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Penarikan Simpanan')
                    ->schema([
                        Select::make('member_id')
                            ->label('Anggota')
                            ->relationship('member', 'full_name')
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (callable $set) => $set('saving_account_id', null))
                            ->afterStateUpdated(fn (callable $set) => $set('member_bank_account_id', null)),
                        Select::make('saving_account_id')
                            ->label('Rekening Simpanan')
                            ->options(function ($get) {
                                $memberId = $get('member_id');
                                if (! $memberId) {
                                    return [];
                                }

                                return SavingAccount::where('member_id', $memberId)
                                    ->with('savingType')
                                    ->whereRelation('savingType', 'is_withdrawable', true)
                                    ->get()
                                    ->mapWithKeys(function ($account) {
                                        return [$account->id => $account->savingType->name.' - '.$account->account_number];
                                    });
                            })
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live(),
                        Select::make('member_bank_account_id')
                            ->label('Rekening Penarikan')
                            ->options(function ($get) {
                                $memberId = $get('member_id');
                                if (! $memberId) {
                                    return [];
                                }

                                return MemberBankAccount::where('member_id', $memberId)
                                    ->get()
                                    ->where('is_active', true)
                                    ->mapWithKeys(function ($account) {
                                        return [$account->id => $account->bank_name.' - '.$account->account_number.' ('.$account->account_holder_name.')'];
                                    });
                            })
                            ->searchable()
                            ->preload()
                            ->helperText('Kosongkan bila uangnya diberikan tunai.'),
                        TextInput::make('amount')
                            ->label('Jumlah Penarikan')
                            ->placeholder('Contoh: 100.000')
                            ->prefix('Rp')
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                            ->minValue(10000)
                            ->required()
                            ->numeric()
                            ->live()
                            ->rules([
                                function ($get) {
                                    return function (string $attribute, $value, \Closure $fail) use ($get) {
                                        $savingAccountId = $get('saving_account_id');
                                        if (! $savingAccountId) {
                                            return;
                                        }

                                        $savingAccount = SavingAccount::find($savingAccountId);
                                        if (! $savingAccount) {
                                            return;
                                        }

                                        $amount = CurrencyInputHelper::parseRupiah($value);
                                        $available = $savingAccount->availableForWithdrawal();
                                        if ($amount > $available) {
                                            $fail('Jumlah penarikan tidak boleh melebihi saldo yang tersedia (Rp '.number_format($available, 0, ',', '.').').');
                                        }
                                    };
                                },
                            ])
                            ->helperText(function ($get) {
                                $savingAccountId = $get('saving_account_id');
                                if (! $savingAccountId) {
                                    return 'Pilih rekening simpanan terlebih dahulu untuk melihat saldo tersedia.';
                                }

                                $savingAccount = SavingAccount::find($savingAccountId);
                                if (! $savingAccount) {
                                    return 'Rekening simpanan tidak ditemukan.';
                                }

                                return 'Saldo tersedia: Rp '.number_format($savingAccount->availableForWithdrawal(), 0, ',', '.');
                            }),
                        DatePicker::make('request_date')
                            ->label('Tanggal Permintaan')
                            ->default(now())
                            ->required(),
                        Textarea::make('reason')
                            ->label('Alasan Penarikan (Opsional)')
                            ->placeholder('Masukkan alasan penarikan')
                            ->rows(3)
                            ->maxLength(255),
                    ]),
            ])->columns(1);
    }
}
