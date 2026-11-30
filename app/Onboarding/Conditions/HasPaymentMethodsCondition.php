<?php

namespace App\Onboarding\Conditions;

use App\Models\Cooperative;

class HasPaymentMethodsCondition extends CooperativeCondition
{
    public static function label(): string
    {
        return 'Sudah punya metode pembayaran';
    }

    protected function isMetBy(Cooperative $cooperative): bool
    {
        return $cooperative->paymentMethods()->exists();
    }
}
