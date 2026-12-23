<?php

namespace App\Filament\Resources\SavingObligations\Schemas;

use App\Helpers\NumberGenerator;
use App\Models\Member;
use App\Models\SavingObligation;
use App\Models\SavingType;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class SavingObligationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Kewajiban Simpanan')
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
                            ->live()
                            ->afterStateUpdated(function (callable $set, $state) {
                                // Reset saving type saat member berubah
                                $set('saving_type_id', null);
                            }),

                        Select::make('saving_type_id')
                            ->label('Jenis Simpanan')
                            ->options(SavingType::query()
                                ->where(fn ($query) => $query->where('is_mandatory', true)->orWhere('is_auto_generate_monthly', true))
                                ->where('is_active', true)
                                ->orderBy('name')
                                ->pluck('name', 'id'))
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->rules([
                                fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                    self::rejectDuplicate($get, (int) $value, $fail);
                                },
                            ]),

                        // Nominalnya diisi otomatis dari minimum jenis simpanan.
                        TextEntry::make('nominal')
                            ->label('Nominal Tagihan')
                            ->state(function (Get $get): string {
                                $type = SavingType::find($get('saving_type_id'));

                                return $type ? 'Rp '.number_format((float) $type->minimum_amount, 0, ',', '.') : 'Pilih jenis simpanan';
                            }),

                        Section::make('Periode Kewajiban')
                            ->schema([
                                Select::make('period_year')
                                    ->label('Tahun')
                                    ->options(function () {
                                        $currentYear = now()->year;
                                        $years = [];
                                        for ($i = $currentYear - 2; $i <= $currentYear + 2; $i++) {
                                            $years[$i] = $i;
                                        }

                                        return $years;
                                    })
                                    ->default(now()->year)
                                    ->required()
                                    ->searchable()
                                    ->preload()
                                    ->live(),

                                Select::make('period_month')
                                    ->label('Bulan')
                                    ->options([
                                        1 => 'Januari',
                                        2 => 'Februari',
                                        3 => 'Maret',
                                        4 => 'April',
                                        5 => 'Mei',
                                        6 => 'Juni',
                                        7 => 'Juli',
                                        8 => 'Agustus',
                                        9 => 'September',
                                        10 => 'Oktober',
                                        11 => 'November',
                                        12 => 'Desember',
                                    ])
                                    ->default(now()->month)
                                    ->required()
                                    ->searchable()
                                    ->preload()
                                    ->live(),
                            ])
                            ->columns(2),
                    ]),
            ])->columns(1);
    }

    /** Simpanan pokok ditagih sekali seumur keanggotaan, lainnya sekali per periode. */
    private static function rejectDuplicate(Get $get, int $savingTypeId, Closure $fail): void
    {
        $type = SavingType::find($savingTypeId);

        if (! $type || ! $get('member_id')) {
            return;
        }

        $isOnce = NumberGenerator::resolveSavingTransactionType($type->name) === 'pokok';

        $exists = SavingObligation::query()
            ->where('member_id', $get('member_id'))
            ->where('saving_type_id', $savingTypeId)
            ->when(! $isOnce, fn ($query) => $query
                ->where('period_year', $get('period_year'))
                ->where('period_month', $get('period_month')))
            ->exists();

        if ($exists) {
            $fail($isOnce
                ? 'Anggota ini sudah punya tagihan simpanan pokok.'
                : 'Tagihan untuk anggota, jenis, dan periode ini sudah ada.');
        }
    }
}
