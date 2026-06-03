<?php

namespace App\Services\Simkopdes;

use App\Helpers\NumberGenerator;
use App\Models\Cooperative;
use App\Models\Member;
use App\Support\MemberNumberGenerator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class SimkopdesMemberInboundService
{
    /**
     * Apply PDF §6 single-member payload from SIMKOPDES.
     *
     * @param  array<string, mixed>  $payload
     */
    public function apply(array $payload): Member
    {
        $nikop = trim((string) ($payload['nikop'] ?? ''));
        $nik = trim((string) ($payload['nik'] ?? ''));
        $nama = trim((string) ($payload['nama'] ?? ''));

        if ($nikop === '' || $nik === '' || $nama === '') {
            throw new InvalidArgumentException('Field nikop, nik, dan nama wajib diisi.');
        }

        $cooperative = Cooperative::query()->where('nik', $nikop)->first();
        if (! $cooperative) {
            throw new InvalidArgumentException("Koperasi dengan NIKOP {$nikop} tidak ditemukan di KDMP.");
        }

        return DB::transaction(function () use ($cooperative, $payload, $nik, $nama): Member {
            $member = Member::query()
                ->where('cooperative_id', $cooperative->id)
                ->where('nik', $nik)
                ->first();

            $attributes = $this->mapAttributes($cooperative, $payload, $nama);

            if ($member) {
                if ($attributes['member_number'] === null) {
                    unset($attributes['member_number']);
                }

                $member->update($attributes);
                $this->ensureSavingAccounts($member);

                return $member->refresh();
            }

            $attributes['cooperative_id'] = $cooperative->id;
            $attributes['nik'] = $nik;

            if (empty($attributes['member_number'])) {
                $attributes['member_number'] = NumberGenerator::generateMemberNumber(
                    $cooperative->id,
                    MemberNumberGenerator::parseJoinDate($attributes['join_date'] ?? null),
                );
            }

            $member = Member::query()->create($attributes);

            $this->ensureSavingAccounts($member);

            return $member;
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function mapAttributes(Cooperative $cooperative, array $payload, string $nama): array
    {
        $phone = $this->stringOrNull($payload['phone'] ?? null);
        $niak = $this->stringOrNull($payload['niak'] ?? null);

        $address = trim((string) ($cooperative->address ?? ''));
        if ($address === '') {
            $address = 'Alamat belum diisi';
        }

        return [
            'full_name' => $nama,
            'gender' => $this->mapGender((string) ($payload['jenis_kelamin'] ?? '')),
            'phone' => $phone ?? '-',
            'address' => $address,
            'member_number' => $niak,
            'membership_status' => 'active',
            'join_date' => now()->toDateString(),
        ];
    }

    private function mapGender(string $jenisKelamin): string
    {
        return match (strtoupper(trim($jenisKelamin))) {
            'PEREMPUAN', 'P', 'F' => 'female',
            default => 'male',
        };
    }

    private function ensureSavingAccounts(Member $member): void
    {
        if ($member->membership_status !== 'active') {
            return;
        }

        if ($member->savingAccounts()->exists()) {
            return;
        }

        $member->createAllSavingAccounts();
        $member->createSimpananPokokObligation();
    }

    private function stringOrNull(mixed $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
