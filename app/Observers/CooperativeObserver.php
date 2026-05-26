<?php

namespace App\Observers;

use App\Models\Cooperative;
use App\Services\Simkopdes\SimkopdesOutboxService;

final class CooperativeObserver
{
    public function saved(Cooperative $cooperative): void
    {
        if (! (bool) config('simkopdes.enabled')) {
            return;
        }

        if (! (bool) config('simkopdes.auto_sync_on_cooperative_save')) {
            return;
        }

        if (! $cooperative->nik) {
            return;
        }

        $endpoint = (string) config('simkopdes.endpoints.sync_cooperative_by_nikop');
        $endpoint = str_replace('{nikop}', (string) $cooperative->nik, $endpoint);

        app(SimkopdesOutboxService::class)->enqueue($endpoint, [], $cooperative, 'GET');
    }
}
