<?php

use App\Enums\CooperativeType;

it('maps cooperative types to the correct filament panel ids', function (): void {
    expect(CooperativeType::KDKMP->panelId())->toBe('admin')
        ->and(CooperativeType::Umum->panelId())->toBe('koperasi');
});
