<?php

namespace App\Filament\Resources\SavingAccounts\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use App\Models\Member;
use App\Models\SavingType;
use Filament\Schemas\Components\Section;

class SavingAccountForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Rekening Simpanan')
                    ->schema([
                        Select::make('member_id')
                            ->label('Anggota')
                            ->options(
                                Member::query()
                                    ->where('membership_status', 'active')
                                    ->orderBy('full_name')
                                    ->get()
                                    ->mapWithKeys(function ($member) {
                                        return [
                                            $member->id => "{$member->full_name} - {$member->member_number}"
                                        ];
                                    })
                            )
                            ->searchable()
                            ->preload()
                            ->required()
                            ->disabledOn('edit'),
                        Select::make('saving_type_id')
                            ->label('Jenis Simpanan')
                            ->options(SavingType::query()
                                ->orderBy('name')
                                ->pluck('name', 'id'))
                            ->searchable()
                            ->disabledOn('edit')
                            ->preload()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (callable $set, $state) {
                                if ($state) {
                                    $savingType = SavingType::find($state);
                                    if ($savingType) {
                                        $accountNumber = self::generateAccountNumber($savingType);
                                        $set('account_number', $accountNumber);
                                    }
                                }
                            }),
                        TextInput::make('account_number')
                            ->label('Nomor Rekening')
                            ->placeholder('Auto-generate saat memilih jenis simpanan')
                            ->maxLength(50)
                            ->disabled()
                            ->dehydrated()
                            ->afterStateHydrated(function (callable $set, callable $get, ?string $state) {
                                // Jika sedang edit dan sudah ada nomor rekening, gunakan itu
                                if ($state) {
                                    return;
                                }
                                // Jika tidak ada state (misal: create mode) dan saving_type_id sudah dipilih
                                $savingTypeId = $get('saving_type_id');
                                if ($savingTypeId) {
                                    $savingType = SavingType::find($savingTypeId);
                                    if ($savingType) {
                                        $set('account_number', self::generateAccountNumber($savingType));
                                    }
                                }
                            })
                            ->afterStateUpdated(function (callable $set, callable $get) {
                                // Update nomor rekening saat jenis simpanan berubah
                                $savingTypeId = $get('saving_type_id');
                                if ($savingTypeId) {
                                    $savingType = SavingType::find($savingTypeId);
                                    if ($savingType) {
                                        $set('account_number', self::generateAccountNumber($savingType));
                                    }
                                } else {
                                    $set('account_number', null);
                                }
                            })
                            ->live(onBlur: true),
                    ]),
            ])->columns(1);
    }

    /**
     * Generate nomor rekening simpanan
     * Format: [TAHUN][JENIS][URUT]
     * Contoh: 2025001001 (Tahun 2025, Simpanan Pokok urut 1)
     */
    public static function generateAccountNumber(SavingType $savingType): string
    {
        // Tahun saat ini (4 digit)
        $currentYear = date('Y');

        // Kode jenis simpanan berdasarkan nama
        $typeCode = match (strtolower($savingType->name)) {
            'simpanan pokok' => '001',
            'simpanan wajib' => '002',
            'simpanan sukarela' => '003',
            'simpanan berjangka' => '004',
            'simpanan hari tua' => '005',
            default => '999', // Default untuk jenis lain
        };

        // Cari nomor urut terakhir untuk jenis simpanan ini di tahun ini
        $lastAccount = \App\Models\SavingAccount::where('account_number', 'like', $currentYear . $typeCode . '%')
            ->orderBy('account_number', 'desc')
            ->first();

        if ($lastAccount) {
            // Ambil 3 digit terakhir dan tambah 1
            $lastNumber = (int) substr($lastAccount->account_number, -3);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }

        // Format dengan padding 3 digit
        $sequenceNumber = str_pad($nextNumber, 3, '0', STR_PAD_LEFT);

        return $currentYear . $typeCode . $sequenceNumber;
    }
}
