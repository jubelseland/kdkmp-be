<?php

declare(strict_types=1);

namespace App\Services\Employment;

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\User;
use RuntimeException;

/**
 * Pintu masuk fitur kepegawaian (OPD dan data pegawai anggota): saklar per koperasi dan siapa yang boleh mengubahnya.
 */
class EmploymentAccess
{
    public function enabledFor(?int $cooperativeId): bool
    {
        return $cooperativeId !== null
            && (bool) Cooperative::query()->whereKey($cooperativeId)->value('employee_features_enabled');
    }

    /** @throws RuntimeException */
    public function assertEnabled(int $cooperativeId): void
    {
        if (! $this->enabledFor($cooperativeId)) {
            throw new RuntimeException('Fitur kepegawaian belum dinyalakan untuk koperasi ini.');
        }
    }

    /**
     * Hanya tim ops, dan hanya untuk koperasi umum: KDKMP bukan koperasi pegawai.
     */
    public function canSwitch(?User $actor, Cooperative $cooperative): bool
    {
        return $actor !== null
            && $actor->isOps()
            && $cooperative->type === CooperativeType::Umum;
    }

    /**
     * Mematikan fitur hanya menyembunyikan menunya; data yang sudah diisi tetap tersimpan.
     *
     * @throws RuntimeException
     */
    public function setEnabled(User $actor, Cooperative $cooperative, bool $enabled): void
    {
        if (! $this->canSwitch($actor, $cooperative)) {
            throw new RuntimeException('Fitur kepegawaian hanya bisa diubah tim ops, dan hanya untuk koperasi umum.');
        }

        $cooperative->forceFill(['employee_features_enabled' => $enabled])->save();
    }
}
