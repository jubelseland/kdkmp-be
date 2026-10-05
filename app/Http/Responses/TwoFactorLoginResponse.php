<?php

namespace App\Http\Responses;

use App\Models\User;
use App\Support\AuthPanelRedirect;
use App\Support\SafeIntendedUrl;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

class TwoFactorLoginResponse implements TwoFactorLoginResponseContract
{
    public function toResponse($request): Response
    {
        $user = $request->user();
        $fallback = $user instanceof User
            ? AuthPanelRedirect::urlFor($user, $request)
            : '/';

        $redirect = SafeIntendedUrl::take($fallback);

        return $request->wantsJson()
            ? new JsonResponse(['two_factor' => false, 'redirect' => $redirect], 200)
            : redirect()->to($redirect);
    }
}
