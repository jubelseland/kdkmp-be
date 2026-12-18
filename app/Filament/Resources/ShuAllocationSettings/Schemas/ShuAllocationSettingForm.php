<?php

namespace App\Filament\Resources\ShuAllocationSettings\Schemas;

use App\Enums\ShuCapitalBalanceMethod;
use App\Enums\ShuResignedMemberPolicy;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ShuAllocationSettingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi Pengaturan')
                    ->description('Data pengaturan alokasi SHU')
                    ->icon(Heroicon::Cog6Tooth)
                    ->schema([
                        TextInput::make('description')
                            ->label('Nama Pengaturan')
                            ->placeholder('Contoh: Alokasi SHU 2025')
                            ->required()
                            ->maxLength(255),
                        Select::make('capital_balance_method')
                            ->label('Dasar Saldo Jasa Modal')
                            ->options(ShuCapitalBalanceMethod::class)
                            ->default(ShuCapitalBalanceMethod::PeriodEnd->value)
                            ->helperText('Rata-rata bulanan menghitung saldo tiap akhir bulan, sehingga setoran mendadak di akhir periode tidak terlalu berpengaruh. Sesuaikan dengan AD/ART atau keputusan RAT.')
                            ->selectablePlaceholder(false)
                            ->required(),
                        Select::make('resigned_member_policy')
                            ->label('Anggota yang Keluar')
                            ->options(ShuResignedMemberPolicy::class)
                            ->default(ShuResignedMemberPolicy::Include->value)
                            ->helperText('Berlaku untuk anggota yang keluar pada atau setelah awal periode SHU, baik Jasa Modal maupun Jasa Usaha. Saldo Jasa Modal tetap mengikuti dasar saldo di atas. Sesuaikan dengan AD/ART atau keputusan RAT.')
                            ->selectablePlaceholder(false)
                            ->required(),
                    ]),
            ])->columns(1);
    }
}
