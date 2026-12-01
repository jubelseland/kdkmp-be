<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Wallacemartinss\FilamentOnboarding\Policies\OnboardingPolicy;

/**
 * Siapa yang boleh menulis panduan onboarding, langkahnya, dan kondisinya: hanya operator
 * platform, sama seperti menu teknis lain di panel Ops. Pembuat kondisi bisa membaca kolom
 * model koperasi mana pun, jadi tidak dibuka untuk Dinas.
 * Tidak memengaruhi daftar periksa di panel koperasi, yang tidak memakai policy ini.
 */
class OnboardingAuthoringPolicy extends OnboardingPolicy
{
    public function before(Authenticatable $user): ?bool
    {
        return $user instanceof User && $user->isOps() ? null : false;
    }
}
