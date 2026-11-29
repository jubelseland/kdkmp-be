<?php

namespace App\Filament\Resources\FixedAssets\Pages;

use App\Filament\Concerns\HasHubResourceBreadcrumb;
use App\Filament\Resources\FixedAssets\FixedAssetResource;
use App\Models\FixedAsset;
use App\Services\AutoJournalService;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Log;

class CreateFixedAsset extends CreateRecord
{
    use HasHubResourceBreadcrumb;

    protected static string $resource = FixedAssetResource::class;

    public function getTitle(): string
    {
        return 'Tambah Aset Tetap';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Set cooperative_id dari Filament tenant
        $data['cooperative_id'] = Filament::getTenant()?->id;

        // Auto-generate asset_code (wajib ada cooperative_id agar urutan per-koperasi konsisten)
        $cooperativeId = isset($data['cooperative_id']) ? (int) $data['cooperative_id'] : null;
        $data['asset_code'] = FixedAsset::generateAssetCode($cooperativeId);

        // Set current_book_value = purchase_price
        $data['current_book_value'] = $data['purchase_price'] ?? 0;

        // Set default values untuk field yang otomatis
        $data['accumulated_depreciation'] = 0;
        $data['residual_value'] = $data['residual_value'] ?? 0;
        $data['status'] = 'active';
        $data['depreciation_method'] = 'straight_line';
        $data['payment_method_type'] = $data['payment_method_type'] ?? 'cash';

        return $data;
    }

    protected function afterCreate(): void
    {
        $asset = $this->getRecord();

        // Create auto journal entry for asset purchase
        $journal = AutoJournalService::createFromFixedAsset($asset);

        if ($journal) {
            Log::info("CreateFixedAsset: Auto journal created successfully for asset #{$asset->id}: {$journal->journal_number}");

            Notification::make()
                ->title('Aset berhasil dibuat')
                ->body("Jurnal pembelian otomatis telah dibuat: {$journal->journal_number}")
                ->success()
                ->send();
        } else {
            Log::error("CreateFixedAsset: Failed to create auto journal for asset #{$asset->id}");

            Notification::make()
                ->title('Aset berhasil dibuat')
                ->body('Peringatan: Jurnal pembelian tidak dapat dibuat otomatis. Silakan buat jurnal secara manual.')
                ->warning()
                ->send();
        }
    }
}
