<?php

namespace App\Filament\Resources\DeliverySettings\Pages;

use App\Filament\Resources\DeliverySettings\DeliverySettingResource;
use App\Models\DeliverySetting;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;

class ListDeliverySettings extends ListRecords
{
    protected static string $resource = DeliverySettingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Buat Pengaturan')
                ->icon('heroicon-o-cog-6-tooth')
                ->createAnother(false)
                ->visible(fn() => ! $this->hasExistingSetting()),
        ];
    }

    protected function hasExistingSetting(): bool
    {
        $cooperativeId = Filament::getTenant()?->id;
        if (!$cooperativeId) {
            return false;
        }

        return DeliverySetting::where('cooperative_id', $cooperativeId)->exists();
    }

    public function mount(): void
    {
        parent::mount();

        // Auto-create delivery setting jika belum ada
        $cooperativeId = Filament::getTenant()?->id;
        if ($cooperativeId && !DeliverySetting::where('cooperative_id', $cooperativeId)->exists()) {
            // Bisa tampilkan notifikasi atau auto-create dengan nilai default
            // Untuk sekarang, biarkan user create manual dulu
        }
    }
}
