<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Wallacemartinss\FilamentOnboarding\Policies\OnboardingPolicy;

/**
 * Siapa yang boleh menulis panduan onboarding, langkahnya, dan kondisinya di panel Dinas.
 *
 * Hanya operator platform (lewat Gate::before) dan peran super_admin. Staf Dinas lain
 * tidak, karena pembuat kondisi bisa membaca kolom model koperasi mana pun.
 * Tidak memengaruhi daftar periksa di panel koperasi, yang tidak memakai policy ini.
 */
class OnboardingAuthoringPolicy extends OnboardingPolicy
{
    public function before(Authenticatable $user): ?bool
    {
        if ($user instanceof User && $user->hasRole('super_admin')) {
            return null;
        }

        return false;
    }
}
