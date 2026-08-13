<?php

namespace App\Services;

use App\Models\JournalEntry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Spatie\Activitylog\Models\Activity;

class JournalAuditTrailService
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     * @param  array<string, mixed>  $meta
     */
    public function log(string $event, JournalEntry $journalEntry, ?array $before = null, ?array $after = null, array $meta = []): void
    {
        try {
            $causer = Auth::user();

            Activity::query()->create([
                'log_name' => 'journal_audit',
                'description' => "Audit jurnal: {$event}",
                'subject_type' => $journalEntry->getMorphClass(),
                'subject_id' => $journalEntry->getKey(),
                'causer_type' => $causer instanceof Model ? $causer->getMorphClass() : null,
                'causer_id' => Auth::id(),
                'event' => $event,
                'properties' => array_filter([
                    'before' => $before,
                    'after' => $after,
                    'meta' => $meta,
                ], fn (mixed $value): bool => $value !== null && $value !== []),
            ]);
        } catch (\Throwable) {
            // Jangan ganggu proses bisnis utama jika audit trail gagal.
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(JournalEntry $journalEntry): array
    {
        return [
            'id' => $journalEntry->id,
            'cooperative_id' => $journalEntry->cooperative_id,
            'journal_number' => $journalEntry->journal_number,
            'journal_date' => optional($journalEntry->journal_date)?->toDateString(),
            'description' => $journalEntry->description,
            'journal_type' => $journalEntry->journal_type,
            'status' => $journalEntry->status,
            'reference_type' => $journalEntry->reference_type,
            'reference_id' => $journalEntry->reference_id,
            'total_debit' => $journalEntry->total_debit,
            'total_credit' => $journalEntry->total_credit,
            'details' => $journalEntry->details()
                ->orderBy('order')
                ->get(['chart_of_account_id', 'debit_amount', 'credit_amount', 'description', 'order'])
                ->map(fn ($detail): array => [
                    'chart_of_account_id' => (int) $detail->chart_of_account_id,
                    'debit_amount' => (float) $detail->debit_amount,
                    'credit_amount' => (float) $detail->credit_amount,
                    'description' => $detail->description,
                    'order' => (int) $detail->order,
                ])
                ->all(),
        ];
    }
}
