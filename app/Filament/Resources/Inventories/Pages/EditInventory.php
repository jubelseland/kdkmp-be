<?php

namespace App\Filament\Resources\Inventories\Pages;

use App\Filament\Resources\Inventories\InventoryResource;
use App\Models\JournalEntry;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditInventory extends EditRecord
{
    protected static string $resource = InventoryResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    public function mount(int|string $record): void
    {
        parent::mount($record);

        // Check if there's a posted journal for this inventory
        $this->checkPostedJournal();
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Check again before saving
        $postedJournal = $this->getPostedJournal();

        if ($postedJournal) {
            Notification::make()
                ->title('Tidak Dapat Diedit')
                ->body("Inventory ini memiliki jurnal yang sudah di-posting ({$postedJournal->journal_number}). Jurnal yang sudah di-posting tidak dapat diubah. Silakan buat inventory baru atau hubungi administrator.")
                ->danger()
                ->persistent()
                ->send();

            $this->halt();
        }

        return $data;
    }

    protected function getPostedJournal(): ?JournalEntry
    {
        return JournalEntry::where('reference_type', \App\Models\Inventory::class)
            ->where('reference_id', $this->record->id)
            ->where('status', 'posted')
            ->where('notes', 'NOT LIKE', '%Pembalikan%') // Exclude reversal journals
            ->first();
    }

    protected function checkPostedJournal(): void
    {
        $postedJournal = $this->getPostedJournal();

        if ($postedJournal) {
            Notification::make()
                ->title('Peringatan: Jurnal Sudah Di-posting')
                ->body("Inventory ini memiliki jurnal yang sudah di-posting ({$postedJournal->journal_number}). Inventory tidak dapat diedit jika jurnal sudah di-posting. Silakan buat inventory baru jika diperlukan.")
                ->warning()
                ->persistent()
                ->send();
        }
    }
}
