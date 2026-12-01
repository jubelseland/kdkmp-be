<?php

namespace App\Onboarding\Conditions;

use App\Models\Cooperative;
use App\Models\DeliverySetting;

class HasActiveDeliverySettingCondition extends CooperativeCondition
{
    public static function label(): string
    {
        return 'Sudah mengatur ongkos kirim';
    }

    protected function isMetBy(Cooperative $cooperative): bool
    {
        return DeliverySetting::query()
            ->where('cooperative_id', $cooperative->getKey())
            ->where('is_active', true)
            ->exists();
    }
}
