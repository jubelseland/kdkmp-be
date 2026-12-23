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
            $member = Member::withTrashed()
                ->where('cooperative_id', $cooperative->id)
                ->where('nik', $nik)
                ->first();

            if ($member) {
                if ($member->trashed()) {
                    $member->restore();
                }

                $member->update($this->existingMemberAttributes($payload, $nama));
                $this->ensureLocalMemberNumber($member, $cooperative);
                $this->ensureSavingAccounts($member);

                return $member->refresh();
            }

            $attributes = $this->mapAttributes($cooperative, $payload, $nama);
            $attributes['cooperative_id'] = $cooperative->id;
            $attributes['nik'] = $nik;
            $attributes['member_number'] = NumberGenerator::generateMemberNumber(
                $cooperative->id,
                MemberNumberGenerator::parseJoinDate($attributes['join_date'] ?? null),
            );

            $member = Member::query()->create($attributes);

            $this->ensureSavingAccounts($member);

            return $member;
        });
    }

    /**
     * Anggota yang sudah ada hanya menerima data yang benar-benar dikirim SIMKOPDES. Alamat, tanggal bergabung,
     * dan status tidak ada di payload, sehingga data koperasi dibiarkan.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, string>
     */
    private function existingMemberAttributes(array $payload, string $nama): array
    {
        $gender = $this->stringOrNull($payload['jenis_kelamin'] ?? null);

        return array_filter([
            'full_name' => $nama,
            'gender' => $gender === null ? null : $this->mapGender($gender),
            'phone' => $this->stringOrNull($payload['phone'] ?? null),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function mapAttributes(Cooperative $cooperative, array $payload, string $nama): array
    {
        $phone = $this->stringOrNull($payload['phone'] ?? null);

        $address = trim((string) ($cooperative->address ?? ''));
        if ($address === '') {
            $address = 'Alamat belum diisi';
        }

        return [
            'full_name' => $nama,
            'gender' => $this->mapGender((string) ($payload['jenis_kelamin'] ?? '')),
            'phone' => $phone ?? '-',
            'address' => $address,
            'membership_status' => 'active',
            'join_date' => now()->toDateString(),
        ];
    }

    /**
     * Nomor anggota selalu format KDMP; field `niak` dari SIMKOPDES diabaikan.
     */
    private function ensureLocalMemberNumber(Member $member, Cooperative $cooperative): void
    {
        if (filled($member->member_number)) {
            return;
        }

        $member->update([
            'member_number' => NumberGenerator::generateMemberNumber(
                $cooperative->id,
                MemberNumberGenerator::parseJoinDate($member->join_date?->toDateString()),
            ),
        ]);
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
