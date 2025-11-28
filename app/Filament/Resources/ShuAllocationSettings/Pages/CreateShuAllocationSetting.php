<?php

namespace App\Filament\Resources\ShuAllocationSettings\Pages;

use App\Filament\Resources\ShuAllocationSettings\ShuAllocationSettingResource;
use App\Models\ShuAllocationSetting;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CreateShuAllocationSetting extends CreateRecord
{
    protected static string $resource = ShuAllocationSettingResource::class;

    public function getTitle(): string
    {
        return 'Buat Pengaturan Alokasi SHU';
    }
}
