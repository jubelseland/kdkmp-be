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

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Set cooperative_id dari tenant
        $data['cooperative_id'] = Auth::user()->cooperative_id;

        // Jika is_active = true, nonaktifkan yang lain
        if ($data['is_active'] ?? false) {
            ShuAllocationSetting::where('cooperative_id', $data['cooperative_id'])
                ->where('is_active', true)
                ->update(['is_active' => false]);
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        // Validasi total percentage = 100% setelah items disimpan
        $record = $this->getRecord();
        $record->load('items');

        $total = $record->items->sum('percentage');

        if (abs($total - 100) > 0.01) {
            // Hapus record yang baru dibuat karena tidak valid
            DB::transaction(function () use ($record) {
                $record->items()->delete();
                $record->delete();
            });

            Notification::make()
                ->title('Gagal Menyimpan')
                ->body("Total persentase adalah " . number_format($total, 2) . "%. Harus tepat 100%. Silakan periksa kembali item alokasi.")
                ->danger()
                ->persistent()
                ->send();

            // Redirect kembali ke form create
            $this->redirect($this->getResource()::getUrl('create'));
        }
    }
}
