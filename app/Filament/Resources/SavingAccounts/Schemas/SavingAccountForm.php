<?php

namespace App\Filament\Resources\SavingAccounts\Schemas;

use App\Helpers\NumberGenerator;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Support\SavingAccountAvailability;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;

class SavingAccountForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Saldo')
                    ->visible(fn (?SavingAccount $record): bool => $record !== null)
                    ->columns(4)
                    ->schema([
                        self::amountEntry('balance', 'Saldo', fn (SavingAccount $record): float => (float) $record->balance),
                        self::amountEntry('available', 'Bisa Ditarik', fn (SavingAccount $record): float => $record->savingType?->is_withdrawable === false ? 0 : $record->availableForWithdrawal()),
                        self::amountEntry('total_deposits', 'Total Setoran', fn (SavingAccount $record): float => (float) $record->total_deposits),
                        self::amountEntry('total_withdrawals', 'Total Penarikan', fn (SavingAccount $record): float => (float) $record->total_withdrawals),
                    ]),
                Section::make('Informasi Rekening Simpanan')
                    ->description(fn (string $operation): ?string => $operation === 'create' ? 'Hanya menampilkan jenis simpanan aktif yang belum dimiliki anggota.' : null)
                    ->schema([
                        Select::make('member_id')
                            ->label('Anggota')
                            ->options(fn (): array => SavingAccountAvailability::memberSelectOptions())
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->disabledOn('edit')
                            ->afterStateUpdated(function (callable $set): void {
                                $set('saving_type_id', null);
                                $set('account_number', null);
                            }),
                        Select::make('saving_type_id')
                            ->label('Jenis Simpanan')
                            // Saat mengubah, jenisnya sudah dimiliki anggota sehingga harus diambil dari rekening.
                            ->options(fn (Get $get, ?SavingAccount $record): array => $record
                                ? [$record->saving_type_id => (string) $record->savingType?->name]
                                : SavingAccountAvailability::savingTypeOptionsForMember(
                                    filled($get('member_id')) ? (int) $get('member_id') : null,
                                ))
                            ->searchable()
                            ->disabledOn('edit')
                            ->disabled(fn (Get $get): bool => blank($get('member_id')))
                            ->preload()
                            ->required()
                            ->live()
                            ->helperText(fn (Get $get, ?SavingAccount $record): ?string => $record ? null : self::savingTypeHelperText($get))
                            ->rules([
                                fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                    $memberId = $get('member_id');

                                    if (! $memberId || ! $value) {
                                        return;
                                    }

                                    if (SavingAccountAvailability::memberHasAccount((int) $memberId, (int) $value)) {
                                        $fail('Anggota sudah memiliki rekening untuk jenis simpanan ini.');
                                    }
                                },
                            ])
                            ->afterStateUpdated(function (callable $set, $state): void {
                                if ($state) {
                                    $savingType = SavingType::find($state);
                                    if ($savingType) {
                                        $set('account_number', NumberGenerator::generateSavingAccountNumber($savingType));
                                    }
                                }
                            }),
                        TextInput::make('account_number')
                            ->label('Nomor Rekening')
                            ->placeholder('Terisi otomatis setelah memilih jenis simpanan')
                            ->maxLength(50)
                            ->disabled()
                            ->dehydrated(false)
                            ->afterStateHydrated(function (callable $set, callable $get, ?string $state): void {
                                if ($state) {
                                    return;
                                }

                                $savingTypeId = $get('saving_type_id');
                                if ($savingTypeId) {
                                    $savingType = SavingType::find($savingTypeId);
                                    if ($savingType) {
                                        $set('account_number', NumberGenerator::generateSavingAccountNumber($savingType));
                                    }
                                }
                            })
                            ->afterStateUpdated(function (callable $set, callable $get): void {
                                $savingTypeId = $get('saving_type_id');
                                if ($savingTypeId) {
                                    $savingType = SavingType::find($savingTypeId);
                                    if ($savingType) {
                                        $set('account_number', NumberGenerator::generateSavingAccountNumber($savingType));
                                    }
                                } else {
                                    $set('account_number', null);
                                }
                            })
                            ->live(onBlur: true),
                    ]),
            ])->columns(1);
    }

    private static function amountEntry(string $name, string $label, Closure $amount): TextEntry
    {
        return TextEntry::make($name)
            ->label($label)
            ->state(fn (SavingAccount $record): string => 'Rp '.number_format($amount($record), 0, ',', '.'))
            ->weight(FontWeight::Bold);
    }

    protected static function savingTypeHelperText(Get $get): ?string
    {
        if (blank($get('member_id'))) {
            return 'Pilih anggota terlebih dahulu.';
        }

        $options = SavingAccountAvailability::savingTypeOptionsForMember((int) $get('member_id'));

        if ($options === []) {
            return 'Anggota ini sudah memiliki rekening untuk semua jenis simpanan aktif.';
        }

        return null;
    }
}
