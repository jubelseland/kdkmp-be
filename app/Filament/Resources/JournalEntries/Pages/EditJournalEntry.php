<?php

namespace App\Filament\Resources\JournalEntries\Pages;

use App\Filament\Concerns\HasHubResourceBreadcrumb;
use App\Filament\Resources\JournalEntries\Actions\PostJournalEntryAction;
use App\Filament\Resources\JournalEntries\Actions\ReverseJournalEntryAction;
use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Services\AccountingPeriodLockService;
use App\Services\JournalAuditTrailService;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditJournalEntry extends EditRecord
{
    use HasHubResourceBreadcrumb;

    protected static string $resource = JournalEntryResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        // Load details for the repeater (since we removed ->relationship())
        if ($this->record) {
            $data['details'] = $this->record->details()
                ->orderBy('order')
                ->get()
                ->map(function ($detail) {
                    return [
                        'chart_of_account_id' => $detail->chart_of_account_id,
                        'debit_amount' => $detail->debit_amount,
                        'credit_amount' => $detail->credit_amount,
                        'description' => $detail->description,
                    ];
                })
                ->toArray();
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            PostJournalEntryAction::make(),
            ReverseJournalEntryAction::make(),
            DeleteAction::make()
                ->visible(fn () => $this->record->status === 'draft'),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Prevent editing if already posted
        if ($this->record->status === 'posted') {
            Notification::make()
                ->title('Tidak Dapat Diedit')
                ->body('Jurnal yang sudah di-posting tidak dapat diedit. Silakan buat jurnal pembalik (reverse) jika ada kesalahan.')
                ->danger()
                ->send();

            $this->halt();
        }

        $cooperativeId = $this->record->cooperative_id;
        $journalDate = $this->record->journal_date;

        if (! empty($cooperativeId) && ! empty($journalDate)) {
            try {
                app(AccountingPeriodLockService::class)->assertUnlocked(
                    (int) $cooperativeId,
                    $journalDate,
                    'Perubahan jurnal'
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

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data) {
            $auditTrailService = app(JournalAuditTrailService::class);
            $beforeSnapshot = $auditTrailService->snapshot($record->fresh());

            // Extract details for validation
            $details = $data['details'] ?? [];

            // Filter out empty details
            $details = array_filter($details, function ($detail) {
                return ! empty($detail['chart_of_account_id']);
            });

            // Re-index array after filtering
            $details = array_values($details);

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
                if (is_string($debit)) {
                    $debit = str_replace(['.', ','], '', $debit);
                }

                return (float) $debit;
            });

            $totalCredit = collect($details)->sum(function ($detail) {
                $credit = $detail['credit_amount'] ?? 0;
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

            // Remove details from data as we'll handle it manually
            unset($data['details']);

            // Update journal entry
            $journalEntry = parent::handleRecordUpdate($record, $data);

            // Delete existing details
            $journalEntry->details()->delete();

            // Create new details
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

            $auditTrailService->log(
                event: 'updated',
                journalEntry: $journalEntry,
                before: $beforeSnapshot,
                after: $auditTrailService->snapshot($journalEntry->fresh()),
                meta: [
                    'source' => 'filament_edit_journal',
                ],
            );

            return $journalEntry;
        });
    }
}
