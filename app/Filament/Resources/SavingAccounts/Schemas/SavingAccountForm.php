<?php

namespace App\Filament\Resources\SavingAccounts\Schemas;

use App\Helpers\NumberGenerator;
use App\Models\SavingType;
use App\Support\SavingAccountAvailability;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class SavingAccountForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Rekening Simpanan')
                    ->description('Hanya menampilkan jenis simpanan aktif yang belum dimiliki anggota.')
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
                            ->options(fn (Get $get): array => SavingAccountAvailability::savingTypeOptionsForMember(
                                filled($get('member_id')) ? (int) $get('member_id') : null,
                            ))
                            ->searchable()
                            ->disabledOn('edit')
                            ->disabled(fn (Get $get): bool => blank($get('member_id')))
                            ->preload()
                            ->required()
                            ->live()
                            ->helperText(fn (Get $get): ?string => self::savingTypeHelperText($get))
                            ->rules([
                                fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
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
                            ->placeholder('Auto-generate saat memilih jenis simpanan')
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
