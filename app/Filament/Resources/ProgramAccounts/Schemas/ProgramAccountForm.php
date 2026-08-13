<?php

namespace App\Filament\Resources\ProgramAccounts\Schemas;

use App\Helpers\NumberGenerator;
use App\Models\Member;
use App\Models\ProgramPackage;
use App\Models\ProgramPackageVariant;
use App\Support\CurrencyInputHelper;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ProgramAccountForm
{
    /**
     * Helper function untuk update end_date
     */
    private static function updateEndDate(callable $set, callable $get): void
    {
        $startDate = $get('start_date');
        $tenorMonths = $get('tenor_months');

        if ($startDate && $tenorMonths) {
            try {
                $endDate = Carbon::parse($startDate)->addMonths($tenorMonths);
                $set('end_date', $endDate->format('Y-m-d'));
            } catch (\Exception $e) {
                // Ignore error
            }
        }
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Anggota & Paket')
                    ->description('Pilih anggota dan paket tabungan')
                    ->icon(Heroicon::User)
                    ->collapsible()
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
                                            $member->id => "{$member->full_name} - {$member->member_number}",
                                        ];
                                    })
                            )
                            ->searchable()
                            ->preload()
                            ->required()
                            ->disabledOn('edit'),
                        Select::make('program_package_id')
                            ->label('Paket Tabungan')
                            ->options(ProgramPackage::where('is_active', true)->pluck('name', 'id'))
                            ->searchable()
                            ->preload()
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(function ($set, $state) {
                                $set('program_package_variant_id', null);
                                $set('target_amount', null);
                                if ($state) {
                                    $package = ProgramPackage::find($state);
                                    if ($package) {
                                        $set('target_amount', $package->price);
                                    }
                                }
                            })
                            ->disabledOn('edit'),
                        Select::make('program_package_variant_id')
                            ->label('Varian Paket')
                            ->options(function ($get) {
                                $packageId = $get('program_package_id');
                                if (! $packageId) {
                                    return [];
                                }

                                return ProgramPackageVariant::where('program_package_id', $packageId)
                                    ->pluck('name', 'id');
                            })
                            ->searchable()
                            ->placeholder('Pilih varian (opsional)')
                            ->helperText('Pilih varian jika paket memiliki varian')
                            ->reactive()
                            ->afterStateUpdated(function ($set, $state) {
                                if ($state) {
                                    $variant = ProgramPackageVariant::find($state);
                                    if ($variant) {
                                        $set('target_amount', $variant->price);
                                    }
                                }
                            })
                            ->disabledOn('edit'),
                    ])
                    ->columns(1),

                Section::make('Informasi Rekening')
                    ->description('Detail rekening tabungan')
                    ->icon(Heroicon::RectangleStack)
                    ->collapsible()
                    ->schema([
                        TextInput::make('account_number')
                            ->label('Nomor Rekening')
                            ->placeholder('Auto-generate saat membuat rekening')
                            ->maxLength(50)
                            ->disabled()
                            ->dehydrated()
                            ->helperText('Nomor rekening akan di-generate otomatis'),
                        TextInput::make('target_amount')
                            ->label('Target Nominal')
                            ->prefix('Rp')
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                            ->numeric()
                            ->minValue(0)
                            ->required()
                            ->disabledOn('edit')
                            ->helperText('Target nominal yang harus dicapai'),
                        Select::make('tenor_months')
                            ->label('Tenor (Bulan)')
                            ->options([
                                6 => '6 Bulan',
                                12 => '12 Bulan',
                                18 => '18 Bulan',
                                24 => '24 Bulan',
                                36 => '36 Bulan',
                                48 => '48 Bulan',
                                60 => '60 Bulan',
                            ])
                            ->required()
                            ->reactive()
                            ->afterStateUpdated(function ($set, $get, $state) {
                                $targetAmount = CurrencyInputHelper::parseRupiah($get('target_amount'));
                                if ($targetAmount > 0 && $state) {
                                    // Hitung setoran per bulan dengan bulatkan ke atas (seperti loan_schedule)
                                    $monthlyDeposit = ceil($targetAmount / $state);
                                    $set('monthly_deposit', $monthlyDeposit);
                                }

                                // Update end_date saat tenor_months berubah
                                self::updateEndDate($set, $get);
                            })
                            ->disabledOn('edit'),
                        TextInput::make('monthly_deposit')
                            ->label('Setoran per Bulan')
                            ->prefix('Rp')
                            ->currencyMask(thousandSeparator: '.', decimalSeparator: ',', precision: 0)
                            ->numeric()
                            ->minValue(0)
                            ->required()
                            ->disabled()
                            ->dehydrated()
                            ->helperText('Dihitung otomatis: Target / Tenor'),
                        DatePicker::make('start_date')
                            ->label('Tanggal Mulai')
                            ->required()
                            ->default(now())
                            ->reactive()
                            ->afterStateUpdated(function ($set, $get, $state) {
                                // Update end_date saat start_date berubah
                                self::updateEndDate($set, $get);
                            })
                            ->disabledOn('edit'),
                        DatePicker::make('end_date')
                            ->label('Tanggal Selesai')
                            ->required()
                            ->disabled()
                            ->dehydrated()
                            ->helperText('Dihitung otomatis berdasarkan tenor')
                            ->reactive()
                            ->afterStateHydrated(function ($set, $get) {
                                // Update end_date saat form pertama kali di-load
                                if (! $get('end_date')) {
                                    self::updateEndDate($set, $get);
                                }
                            }),
                        Select::make('status')
                            ->label('Status')
                            ->options([
                                'saving' => 'Sedang Menabung',
                                'target_reached' => 'Target Tercapai',
                                'booking_requested' => 'Booking Dipesan',
                                'booking_processed' => 'Booking Diproses',
                                'booking_completed' => 'Booking Selesai',
                                'cancelled' => 'Dibatalkan',
                            ])
                            ->required()
                            ->default('saving'),
                    ])
                    ->columns(2),

                Section::make('Informasi Booking')
                    ->description('Detail booking jika sudah diproses')
                    ->icon(Heroicon::Calendar)
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        TextInput::make('booking_number')
                            ->label('Nomor Booking')
                            ->maxLength(255)
                            ->placeholder('Nomor booking dari partner'),
                        DatePicker::make('booking_date')
                            ->label('Tanggal Booking'),
                        Textarea::make('booking_notes')
                            ->label('Catatan Booking')
                            ->rows(3)
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->visible(fn ($get) => in_array($get('status'), ['booking_requested', 'booking_processed', 'booking_completed'])),
            ])
            ->columns(1);
    }

    /**
     * Generate nomor rekening tabungan
     * Format: {PROGRAM_TYPE}-{YEAR}-{NUMBER}
     * Contoh: UMRAH-2025-001
     */
    public static function generateAccountNumber($programPackageId): string
    {
        return NumberGenerator::generateProgramAccountNumber((int) $programPackageId);
    }
}
