<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PaymentGatewayCallbackEvent;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class PaymentGatewayCallbackEventPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:PaymentGatewayCallbackEvent');
    }

    public function view(AuthUser $authUser, PaymentGatewayCallbackEvent $paymentGatewayCallbackEvent): bool
    {
        return $authUser->can('View:PaymentGatewayCallbackEvent');
    }

    /**
     * Tindak lanjut antrean tinjau: settle ulang, tandai direfund, atau tutup.
     */
    public function update(AuthUser $authUser, PaymentGatewayCallbackEvent $paymentGatewayCallbackEvent): bool
    {
        return $authUser->can('Update:PaymentGatewayCallbackEvent');
    }

    public function create(AuthUser $authUser): bool
    {
        return false;
    }

    public function delete(AuthUser $authUser, PaymentGatewayCallbackEvent $paymentGatewayCallbackEvent): bool
    {
        return false;
    }
}
