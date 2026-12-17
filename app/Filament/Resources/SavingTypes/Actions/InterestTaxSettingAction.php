<?php

namespace App\Filament\Resources\SavingTypes\Actions;

use App\Models\Cooperative;
use App\Models\SavingType;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Pengaturan per koperasi: apakah jasa simpanan anggota dipotong pajak.
 */
class InterestTaxSettingAction
{
    public static function make(): Action
    {
        return Action::make('interestTax')
            ->label('Pajak Jasa Simpanan')
            ->icon(Heroicon::OutlinedReceiptPercent)
            ->color('gray')
            ->authorize(fn (): bool => (bool) Auth::user()?->can('Update:SavingType'))
            ->visible(fn (): bool => SavingType::where('cooperative_id', self::cooperative()->id)->where('interest_rate', '>', 0)->exists())
            ->modalHeading('Pajak Jasa Simpanan')
            ->modalWidth('lg')
            ->fillForm(fn (): array => ['withholds_saving_interest_tax' => self::cooperative()->withholds_saving_interest_tax])
            ->schema([
                Toggle::make('withholds_saving_interest_tax')
                    ->label('Potong pajak jasa simpanan')
                    ->helperText('Bila aktif, jasa seorang anggota yang lebih dari Rp 240.000 sebulan dipotong 10% (PP 15/2009). Matikan hanya atas saran konsultan pajak: bila potongan ternyata wajib, koperasi yang menanggung kekurangan dan sanksinya. Berlaku untuk bulan yang belum diproses.'),
            ])
            ->action(function (array $data): void {
                self::cooperative()->update(['withholds_saving_interest_tax' => (bool) $data['withholds_saving_interest_tax']]);

                Notification::make()->title('Pengaturan pajak disimpan')->success()->send();
            });
    }

    private static function cooperative(): Cooperative
    {
        return Filament::getTenant() ?? Cooperative::findOrFail(Auth::user()?->cooperative_id);
    }
}
