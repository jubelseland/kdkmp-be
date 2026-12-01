<?php

namespace App\Onboarding\Conditions;

use App\Models\Cooperative;
use Illuminate\Database\Eloquent\Model;
use Wallacemartinss\FilamentOnboarding\Contracts\HasConditionLabel;
use Wallacemartinss\FilamentOnboarding\Contracts\OnboardingCondition;

/**
 * Dasar kondisi onboarding yang menilai data koperasi (tenant), bukan data pengguna,
 * sehingga semua pengelola satu koperasi berbagi status langkah yang sama.
 */
abstract class CooperativeCondition implements HasConditionLabel, OnboardingCondition
{
    abstract protected function isMetBy(Cooperative $cooperative): bool;

    public function isCompleted(Model $subject, ?Model $scope = null): bool
    {
        if (! $scope instanceof Cooperative) {
            return false;
        }

        return $this->isMetBy($scope);
    }
}
