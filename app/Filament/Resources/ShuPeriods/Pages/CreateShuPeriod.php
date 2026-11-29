<?php

namespace App\Filament\Resources\ShuPeriods\Pages;

use App\Filament\Concerns\HasHubResourceBreadcrumb;
use App\Filament\Resources\ShuPeriods\ShuPeriodResource;
use App\Services\ShuPeriodAdminCreateService;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class CreateShuPeriod extends CreateRecord
{
    use HasHubResourceBreadcrumb;

    protected static string $resource = ShuPeriodResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    public function getTitle(): string
    {
        return 'Buat Periode SHU';
    }

    protected function handleRecordCreation(array $data): Model
    {
        $cooperativeId = (int) ($data['cooperative_id']
            ?? Filament::getTenant()?->id
            ?? Auth::user()?->cooperative_id);

        return app(ShuPeriodAdminCreateService::class)
            ->createOrRestore($data, $cooperativeId)
            ->shuPeriod;
    }

    protected function getCreatedNotification(): ?Notification
    {
        return Notification::make()
            ->title('Periode SHU dibuat')
            ->body('Silakan klik aksi "Hitung SHU" untuk melakukan perhitungan.')
            ->success();
    }
}
