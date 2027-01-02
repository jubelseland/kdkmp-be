<?php

declare(strict_types=1);

namespace App\Services\Employment;

use App\Enums\EmploymentStatus;
use App\Models\Agency;
use App\Models\Member;
use App\Models\MemberEmployment;
use Illuminate\Validation\ValidationException;

/** Menyimpan data kepegawaian anggota; aturannya sama untuk panel dan aplikasi mobile. */
class MemberEmploymentService
{
    public function __construct(private EmploymentAccess $access) {}

    /**
     * Dilewati bila fitur pegawai koperasinya mati atau data kepegawaiannya tidak diisi.
     *
     * @param  array{status?: EmploymentStatus|string|null, agency_id?: int|string|null, nip?: string|null, grade?: string|null, service_end_date?: string|null}|null  $data
     *
     * @throws ValidationException
     */
    public function save(Member $member, ?array $data): ?MemberEmployment
    {
        if (blank($data['status'] ?? null) || ! $this->access->enabledFor($member->cooperative_id)) {
            return null;
        }

        $status = $data['status'] instanceof EmploymentStatus
            ? $data['status']
            : EmploymentStatus::tryFrom((string) $data['status']) ?? $this->fail('status', 'Status pegawai tidak dikenal.');

        $nip = self::normalizeNip($data['nip'] ?? null);
        $agencyId = filled($data['agency_id'] ?? null) ? (int) $data['agency_id'] : null;
        $grade = $data['grade'] ?? null;

        if ($nip === null ? $status->requiresNip() : ! $status->acceptsNip($nip)) {
            $this->fail('nip', 'NIP harus '.EmploymentStatus::NIP_LENGTH.' angka.');
        }

        if ($nip !== null && self::nipTaken($nip, (int) $member->cooperative_id, $member->id)) {
            $this->fail('nip', 'NIP sudah dipakai anggota lain di koperasi ini.');
        }

        $current = MemberEmployment::query()->where('member_id', $member->id)->first();

        // OPD yang sudah dinonaktifkan boleh tetap dipakai anggota lamanya, tetapi tidak bisa dipilih baru.
        $agencyAllowed = $agencyId === null ? ! $status->requiresAgency() : Agency::query()
            ->where('cooperative_id', $member->cooperative_id)
            ->whereKey($agencyId)
            ->when($current?->agency_id !== $agencyId, fn ($query) => $query->active())
            ->exists();

        if (! $agencyAllowed) {
            $this->fail('agency_id', 'Pilih OPD aktif di koperasi ini.');
        }

        return MemberEmployment::query()->updateOrCreate(['member_id' => $member->id], [
            'agency_id' => $agencyId,
            'status' => $status,
            'nip' => $nip,
            'grade' => in_array($grade, $status->grades(), true) ? $grade : null,
            'service_end_date' => $data['service_end_date'] ?? null,
        ]);
    }

    /** NIP sering ditulis dengan spasi; yang disimpan hanya isinya. */
    public static function normalizeNip(?string $nip): ?string
    {
        $nip = preg_replace('/\s+/', '', (string) $nip);

        return $nip === '' ? null : $nip;
    }

    /** Anggota yang sudah dihapus tidak dihitung, sama seperti aturan NIK. */
    public static function nipTaken(string $nip, int $cooperativeId, ?int $exceptMemberId = null): bool
    {
        return MemberEmployment::query()
            ->where('nip', $nip)
            ->when($exceptMemberId, fn ($query) => $query->where('member_id', '!=', $exceptMemberId))
            ->whereIn('member_id', Member::query()->where('cooperative_id', $cooperativeId)->select('id'))
            ->exists();
    }

    /** @throws ValidationException */
    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages(["employment.{$field}" => $message]);
    }
}
