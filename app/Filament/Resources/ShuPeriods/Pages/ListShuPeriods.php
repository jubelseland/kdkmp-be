<?php

namespace App\Filament\Resources\ShuPeriods\Pages;

use App\Filament\Concerns\HasHubResourceBreadcrumb;
use App\Filament\Resources\ShuPeriods\ShuPeriodResource;
use App\Models\ShuPeriod;
use App\Services\ShuPeriodAdminCreateService;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Auth;

class ListShuPeriods extends ListRecords
{
    use HasHubResourceBreadcrumb;

    protected static string $resource = ShuPeriodResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Buat Periode SHU')
                ->icon('heroicon-o-plus-circle')
                ->using(function (array $data): ShuPeriod {
                    $cooperativeId = (int) (Filament::getTenant()?->id
                        ?? Auth::user()?->cooperative_id);

                    $result = app(ShuPeriodAdminCreateService::class)
                        ->createOrRestore($data, $cooperativeId);

                    if ($result->restored) {
                        Notification::make()
                            ->title('Periode SHU dipulihkan')
                            ->body("Periode tahun {$result->shuPeriod->period_year} pernah dihapus. Data lama telah dipulihkan.")
                            ->success()
                            ->send();
                    } else {
                        Notification::make()
                            ->title('Periode SHU dibuat')
                            ->body('Silakan klik aksi "Hitung SHU" untuk melakukan perhitungan.')
                            ->success()
                            ->send();
                    }

                    return $result->shuPeriod;
                })
                ->successNotification(null),
        ];
    }
}
