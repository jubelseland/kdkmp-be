<?php

namespace App\Filament\Resources\ShuAllocationSettings\Schemas;

use App\Enums\ShuCapitalBalanceMethod;
use App\Enums\ShuResignedMemberPolicy;
use App\Models\ShuAllocationSetting;
use App\Models\ShuAllocationType;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ShuAllocationSettingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Cara hitung')
                    ->description('Sesuaikan dengan AD/ART atau keputusan RAT')
                    ->icon(Heroicon::Cog6Tooth)
                    ->schema([
                        TextInput::make('description')
                            ->label('Nama Pengaturan')
                            ->default('Aturan SHU sesuai AD/ART')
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
                Section::make('Pembagian SHU')
                    ->description('Isi persentase tiap pos. Pos bernilai 0 tidak mendapat bagian. Total harus 100% agar SHU bisa dibagikan.')
                    ->icon(Heroicon::ChartPie)
                    ->schema(fn (?ShuAllocationSetting $record): array => self::allocationFields($record)),
            ])->columns(1);
    }

    /**
     * @return array<int, Grid|TextEntry>
     */
    private static function allocationFields(?ShuAllocationSetting $record): array
    {
        $cooperativeId = (int) ($record?->cooperative_id ?? Filament::getTenant()?->id);

        $inputs = ShuAllocationType::query()
            ->forCooperative($cooperativeId)
            ->orderBy('order')
            ->get()
            ->map(fn (ShuAllocationType $type): TextInput => TextInput::make("allocations.{$type->id}")
                ->label($type->name)
                ->helperText(in_array($type->code, ShuAllocationSetting::REQUIRED_CODES, true)
                    ? ($type->code === 'jasa_modal' ? 'Jasa modal: dibagi menurut simpanan anggota.' : 'Jasa usaha: dibagi menurut transaksi anggota.')
                    : null)
                ->numeric()
                ->minValue(0)
                ->maxValue(100)
                ->step(0.01)
                ->suffix('%')
                ->default(0)
                ->live(onBlur: true))
            ->all();

        return [
            TextEntry::make('allocation_total')
                ->hiddenLabel()
                ->state(function (Get $get): string {
                    $total = round(array_sum(array_map('floatval', (array) $get('allocations'))), 2);

                    return match (true) {
                        $total == 100 => 'Terisi 100%. Siap dipakai.',
                        $total < 100 => "Terisi {$total}%, sisa ".round(100 - $total, 2).'% belum dialokasikan.',
                        default => "Terisi {$total}%, kelebihan ".round($total - 100, 2).'%.',
                    };
                })
                ->color(fn (Get $get): string => round(array_sum(array_map('floatval', (array) $get('allocations'))), 2) == 100 ? 'success' : 'danger')
                ->weight('bold'),
            Grid::make(2)->schema($inputs),
        ];
    }
}
