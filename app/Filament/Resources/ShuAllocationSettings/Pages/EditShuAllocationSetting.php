<?php

namespace App\Filament\Resources\ShuAllocationSettings\Pages;

use App\Filament\Resources\ShuAllocationSettings\ShuAllocationSettingResource;
use App\Models\ShuAllocationSetting;
use App\Models\ShuAllocationItem;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\DB;

class EditShuAllocationSetting extends EditRecord
{
    protected static string $resource = ShuAllocationSettingResource::class;

    protected $oldItems = null;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Simpan data items lama sebelum update
        $this->record->load('items');
        $this->oldItems = $this->record->items->toArray();

        // Jika is_active = true, nonaktifkan yang lain (kecuali record ini)
        if ($data['is_active'] ?? false) {
            ShuAllocationSetting::where('cooperative_id', $this->record->cooperative_id)
                ->where('id', '!=', $this->record->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);
        }

        return $data;
    }

    protected function afterSave(): void
    {
        // Validasi total percentage = 100% setelah items disimpan
        $record = $this->getRecord();
        $record->load('items');

        $total = $record->items->sum('percentage');

        if (abs($total - 100) > 0.01) {
            // Rollback: restore items lama
            DB::transaction(function () use ($record) {
                // Hapus items baru
                $record->items()->delete();

                // Restore items lama
                foreach ($this->oldItems as $oldItem) {
                    unset($oldItem['id'], $oldItem['shu_allocation_setting_id'], $oldItem['created_at'], $oldItem['updated_at']);
                    ShuAllocationItem::create([
                        'shu_allocation_setting_id' => $record->id,
                        'name' => $oldItem['name'],
                        'code' => $oldItem['code'] ?? null,
                        'percentage' => $oldItem['percentage'],
                        'order' => $oldItem['order'] ?? 0,
                        'description' => $oldItem['description'] ?? null,
                    ]);
                }
            });

            // Reload form dengan data lama
            $this->record->refresh();
            $this->form->fill($this->record->toArray());

            Notification::make()
                ->title('Gagal Menyimpan')
                ->body("Total persentase adalah " . number_format($total, 2) . "%. Harus tepat 100%. Silakan periksa kembali item alokasi.")
                ->danger()
                ->persistent()
                ->send();
        }
    }
}
