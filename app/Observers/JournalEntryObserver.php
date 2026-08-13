<?php

namespace App\Observers;

use App\Models\JournalEntry;
use App\Services\JournalAuditTrailService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

class JournalEntryObserver implements ShouldHandleEventsAfterCommit
{
    /**
     * @var array<int, array<string, mixed>>
     */
    private array $beforeDeleteSnapshots = [];

    public function __construct(
        private readonly JournalAuditTrailService $auditTrailService
    ) {}

    public function deleting(JournalEntry $journalEntry): void
    {
        $this->beforeDeleteSnapshots[$journalEntry->getKey()] = $this->auditTrailService->snapshot($journalEntry);
    }

    public function deleted(JournalEntry $journalEntry): void
    {
        $before = $this->beforeDeleteSnapshots[$journalEntry->getKey()] ?? null;

        $this->auditTrailService->log(
            event: 'deleted',
            journalEntry: $journalEntry,
            before: $before,
            after: null,
            meta: [
                'trigger' => 'model_observer',
            ],
        );

        unset($this->beforeDeleteSnapshots[$journalEntry->getKey()]);
    }
}
