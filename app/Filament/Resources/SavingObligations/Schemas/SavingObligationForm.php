<?php

namespace App\Filament\Resources\SavingObligations\Schemas;

use App\Models\Member;
use App\Models\SavingType;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\RawJs;
use Illuminate\Support\Facades\Auth;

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
                                            $member->id => "{$member->full_name} - {$member->member_number}"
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
                                ->where('is_auto_generate_monthly', true)
                                ->where('is_active', true)
                                ->orderBy('name')
                                ->pluck('name', 'id'))
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (callable $set, $state) {
                                // Auto-generate obligated_amount dari minimum_amount di database
                                if ($state) {
                                    $savingType = SavingType::find($state);
                                    if ($savingType) {
                                        // Gunakan minimum_amount dari database
                                        $set('obligated_amount', $savingType->minimum_amount);
                                    }
                                }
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
                    ])
            ])->columns(1);
    }
}
