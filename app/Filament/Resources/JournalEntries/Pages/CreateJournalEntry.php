<?php

namespace App\Filament\Resources\JournalEntries\Pages;

use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Services\AccountingPeriodLockService;
use App\Services\JournalAuditTrailService;
use App\Services\SimpleTransactionMapper;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CreateJournalEntry extends CreateRecord
{
    protected static string $resource = JournalEntryResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    public function getTitle(): string
    {
        return 'Tambah Jurnal';
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Jurnal berhasil dibuat';
    }

    protected ?array $journalDetails = null;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $cooperativeId = filament()->getTenant()?->getKey() ?? Auth::user()?->cooperative_id;
        if (! is_numeric($cooperativeId)) {
            Notification::make()
                ->title('Tenant tidak ditemukan')
                ->body('Koperasi aktif tidak terdeteksi. Pilih tenant koperasi terlebih dahulu.')
                ->danger()
                ->send();

            $this->halt();
        }

        $data['cooperative_id'] = (int) $cooperativeId;

        if ($cooperativeId && ! empty($data['journal_date'])) {
            try {
                app(AccountingPeriodLockService::class)->assertUnlocked(
                    (int) $cooperativeId,
                    $data['journal_date'],
                    'Pembuatan jurnal'
                );
            } catch (\RuntimeException $exception) {
                Notification::make()
                    ->title('Periode Terkunci')
                    ->body($exception->getMessage())
                    ->danger()
                    ->send();

                $this->halt();
            }
        }

        // Check if this is simple mode
        $entryMode = $data['entry_mode'] ?? 'advanced';

        if ($entryMode === 'simple') {
            return $this->handleSimpleMode($data);
        }

        // Advanced mode logic (existing)
        return $this->handleAdvancedMode($data);
    }

    /**
     * Handle simple transaction mode
     */
    protected function handleSimpleMode(array $data): array
    {
        Log::info('CreateJournalEntry: Processing simple mode transaction', $data);

        try {
            // Convert simple transaction to journal entry
            $journalData = SimpleTransactionMapper::convertToJournalEntry($data);

            // Merge with original data
            $data = array_merge($data, $journalData);

            // Store details for later use
            $this->journalDetails = $journalData['details'];

            // Set status draft
            $data['status'] = 'draft';

            // Remove simple mode specific fields
            unset($data['entry_mode']);
            unset($data['transaction_type']);
            unset($data['simple_amount']);
            unset($data['payment_method']);
            unset($data['simple_category']);
            unset($data['details']);

            Log::info('CreateJournalEntry: Simple mode data converted successfully', [
                'journal_date' => $data['journal_date'],
                'description' => $data['description'],
                'details_count' => count($this->journalDetails),
            ]);

            return $data;
        } catch (\Exception $e) {
            Log::error('CreateJournalEntry: Failed to convert simple transaction', [
                'error' => $e->getMessage(),
                'data' => $data,
            ]);

            Notification::make()
                ->title('Gagal Membuat Jurnal')
                ->body('Terjadi kesalahan: '.$e->getMessage())
                ->danger()
                ->send();

            $this->halt();

            return $data;
        }
    }

    /**
     * Handle advanced (manual) mode
     */
    protected function handleAdvancedMode(array $data): array
    {
        // Set default journal_type jika tidak ada
        if (empty($data['journal_type'])) {
            $data['journal_type'] = 'general';
        }

        // Set status draft
        $data['status'] = 'draft';

        // Get details from form state (Repeater with relationship may not send data in $data array)
        // Try multiple ways to get the data
        $formState = $this->form->getState();
        $details = $formState['details'] ?? $data['details'] ?? [];

        // If still empty, try getting from form component directly
        if (empty($details)) {
            try {
                $detailsComponent = $this->form->getComponent('details');
                if ($detailsComponent) {
                    $details = $detailsComponent->getState() ?? [];
                }
            } catch (\Exception $e) {
                // Ignore if component not found
            }
        }

        // Filter out empty details (where chart_of_account_id is not set)
        $details = array_filter($details, function ($detail) {
            return ! empty($detail['chart_of_account_id']);
        });

        // Re-index array after filtering
        $details = array_values($details);

        // Store details for later use in handleRecordCreation
        $this->journalDetails = $details;

        // Validate details count
        if (count($details) < 2) {
            Notification::make()
                ->title('Validasi Gagal')
                ->body('Jurnal harus memiliki minimal 2 detail (debit dan kredit).')
                ->danger()
                ->send();

            $this->halt();
        }

        // Validate balance
        $totalDebit = collect($details)->sum(function ($detail) {
            $debit = $detail['debit_amount'] ?? 0;
            // Handle string with dots/commas
            if (is_string($debit)) {
                $debit = str_replace(['.', ','], '', $debit);
            }

            return (float) $debit;
        });

        $totalCredit = collect($details)->sum(function ($detail) {
            $credit = $detail['credit_amount'] ?? 0;
            // Handle string with dots/commas
            if (is_string($credit)) {
                $credit = str_replace(['.', ','], '', $credit);
            }

            return (float) $credit;
        });

        if (abs($totalDebit - $totalCredit) > 0.01) {
            Notification::make()
                ->title('Jurnal Tidak Seimbang')
                ->body('Total debit ('.number_format($totalDebit, 0, ',', '.').') harus sama dengan total kredit ('.number_format($totalCredit, 0, ',', '.').').')
                ->danger()
                ->send();

            $this->halt();
        }

        // Remove details and entry_mode from data as we'll handle it manually
        unset($data['details']);
        unset($data['entry_mode']);

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            // Create journal entry
            $journalEntry = parent::handleRecordCreation($data);

            // Create details from stored property
            $details = $this->journalDetails ?? [];

            foreach ($details as $index => $detail) {
                $debitAmount = $detail['debit_amount'] ?? 0;
                $creditAmount = $detail['credit_amount'] ?? 0;

                // Handle string with dots/commas
                if (is_string($debitAmount)) {
                    $debitAmount = str_replace(['.', ','], '', $debitAmount);
                }
                if (is_string($creditAmount)) {
                    $creditAmount = str_replace(['.', ','], '', $creditAmount);
                }

                $journalEntry->details()->create([
                    'chart_of_account_id' => $detail['chart_of_account_id'],
                    'debit_amount' => (float) $debitAmount,
                    'credit_amount' => (float) $creditAmount,
                    'description' => $detail['description'] ?? null,
                    'order' => $index,
                ]);
            }

            app(JournalAuditTrailService::class)->log(
                event: 'created',
                journalEntry: $journalEntry,
                before: null,
                after: app(JournalAuditTrailService::class)->snapshot($journalEntry),
                meta: [
                    'source' => 'filament_create_journal',
                    'entry_mode' => $data['entry_mode'] ?? 'unknown',
                ],
            );

            return $journalEntry;
        });
    }
}
