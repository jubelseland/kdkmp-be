<?php

namespace App\Services;

use App\Models\JournalEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class JournalEntryService
{
  /**
   * Post a journal entry (change status from draft to posted).
   *
   * @param JournalEntry $journalEntry
   * @return JournalEntry
   * @throws \Exception
   */
  public function post(JournalEntry $journalEntry): JournalEntry
  {
    // Validate that journal can be posted
    if (!$journalEntry->canBePosted()) {
      $reasons = [];

      if ($journalEntry->status !== 'draft') {
        $reasons[] = "Jurnal sudah berstatus '{$journalEntry->status}'";
      }

      if (!$journalEntry->isBalanced()) {
        $reasons[] = "Jurnal tidak seimbang (Debit: " . number_format($journalEntry->total_debit, 0, ',', '.') .
          " vs Kredit: " . number_format($journalEntry->total_credit, 0, ',', '.') . ")";
      }

      if ($journalEntry->details()->count() < 2) {
        $reasons[] = "Jurnal harus memiliki minimal 2 detail (debit dan kredit)";
      }

      throw new \Exception("Jurnal tidak dapat di-posting: " . implode(', ', $reasons));
    }

    return DB::transaction(function () use ($journalEntry) {
      // Update journal entry status
      $journalEntry->update([
        'status' => 'posted',
        'posted_by' => Auth::id(),
        'posted_at' => now(),
      ]);

      // Reload to get fresh data
      return $journalEntry->fresh();
    });
  }

  /**
   * Post multiple journal entries.
   *
   * @param \Illuminate\Database\Eloquent\Collection $journalEntries
   * @return array ['success' => int, 'failed' => array]
   */
  public function postMultiple($journalEntries): array
  {
    $success = 0;
    $failed = [];

    foreach ($journalEntries as $journalEntry) {
      try {
        $this->post($journalEntry);
        $success++;
      } catch (\Exception $e) {
        $failed[] = [
          'journal_number' => $journalEntry->journal_number,
          'error' => $e->getMessage(),
        ];
      }
    }

    return [
      'success' => $success,
      'failed' => $failed,
    ];
  }

  /**
   * Reverse a posted journal entry.
   *
   * @param JournalEntry $journalEntry
   * @param string|null $reason
   * @return JournalEntry
   * @throws \Exception
   */
  public function reverse(JournalEntry $journalEntry, ?string $reason = null): JournalEntry
  {
    if (!$journalEntry->canBeReversed()) {
      throw new \Exception("Jurnal tidak dapat di-reverse. Pastikan jurnal sudah di-posting dan belum di-reverse sebelumnya.");
    }

    return DB::transaction(function () use ($journalEntry, $reason) {
      // Create reverse journal entry
      $reverseJournal = new JournalEntry();
      $reverseJournal->cooperative_id = $journalEntry->cooperative_id;
      $reverseJournal->journal_number = ''; // Will be auto-generated
      $reverseJournal->journal_date = now();
      $reverseJournal->description = "Pembalik: " . $journalEntry->description;
      $reverseJournal->journal_type = $journalEntry->journal_type;
      $reverseJournal->status = 'draft';
      $reverseJournal->posted_by = null;
      $reverseJournal->posted_at = null;
      $reverseJournal->reversed_by = null;
      $reverseJournal->reversed_at = null;
      $reverseJournal->notes = $reason ? "Alasan reverse: {$reason}" : "Jurnal pembalik untuk {$journalEntry->journal_number}";
      $reverseJournal->reference_type = 'journal_entry';
      $reverseJournal->reference_id = $journalEntry->id;
      $reverseJournal->save(); // journal_number will be auto-generated in boot()

      // Copy details with reversed debit/credit
      foreach ($journalEntry->details as $detail) {
        $reverseDetail = $detail->replicate();
        $reverseDetail->journal_entry_id = $reverseJournal->id;
        // Swap debit and credit
        $reverseDetail->debit_amount = $detail->credit_amount;
        $reverseDetail->credit_amount = $detail->debit_amount;
        $reverseDetail->save();
      }

      // Mark original journal as reversed
      $journalEntry->update([
        'status' => 'reversed',
        'reversed_by' => Auth::id(),
        'reversed_at' => now(),
      ]);

      return $reverseJournal;
    });
  }
}
