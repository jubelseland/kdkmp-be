<?php

declare(strict_types=1);

namespace App\Services\Employment;

use App\Enums\EmploymentStatus;
use App\Models\Agency;
use App\Models\Member;
use App\Models\MemberEmployment;
use Illuminate\Validation\ValidationException;

/**
 * Menyimpan data kepegawaian anggota; aturannya sama untuk panel dan aplikasi mobile.
 *
 * @phpstan-type EmploymentInput array{status?: EmploymentStatus|string|null, agency_id?: int|string|null, nip?: string|null, grade?: string|null, service_end_date?: string|null}
 */
class MemberEmploymentService
{
    public function __construct(private EmploymentAccess $access) {}

    /**
     * Dilewati bila fitur pegawai koperasinya mati atau data kepegawaiannya tidak diisi.
     *
     * @param  EmploymentInput|null  $data
     *
     * @throws ValidationException
     */
    public function save(Member $member, ?array $data): ?MemberEmployment
    {
        if (blank($data['status'] ?? null) || ! $this->access->enabledFor($member->cooperative_id)) {
            return null;
        }

        $errors = $this->errors($data, (int) $member->cooperative_id, $member);

        if ($errors !== []) {
            throw ValidationException::withMessages(
                collect($errors)->mapWithKeys(fn (string $message, string $field): array => ["employment.{$field}" => $message])->all(),
            );
        }

        return MemberEmployment::query()->updateOrCreate(['member_id' => $member->id], [
            'agency_id' => self::agencyId($data),
            'status' => self::status($data),
            'nip' => self::normalizeNip($data['nip'] ?? null),
            'grade' => ($data['grade'] ?? null) ?: null,
            'service_end_date' => ($data['service_end_date'] ?? null) ?: null,
        ]);
    }

    /**
     * Kesalahan isian per kolom; kosong berarti datanya boleh disimpan.
     *
     * @param  EmploymentInput  $data
     * @return array<string, string>
     */
    public function errors(array $data, int $cooperativeId, ?Member $member = null): array
    {
        if (blank($data['status'] ?? null)) {
            return ['status' => 'Status pegawai wajib dipilih.'];
        }

        $status = self::status($data);

        if ($status === null) {
            return ['status' => 'Status pegawai tidak dikenal.'];
        }

        $errors = [];
        $nip = self::normalizeNip($data['nip'] ?? null);
        $agencyId = self::agencyId($data);

        if ($nip === null ? $status->requiresNip() : ! $status->acceptsNip($nip)) {
            $errors['nip'] = 'NIP harus '.EmploymentStatus::NIP_LENGTH.' angka.';
        } elseif ($nip !== null && self::nipTaken($nip, $cooperativeId, $member?->id)) {
            $errors['nip'] = 'NIP sudah dipakai anggota lain di koperasi ini.';
        }

        if ($agencyId === null ? $status->requiresAgency() : ! $this->agencyAllowed($agencyId, $cooperativeId, $member)) {
            $errors['agency_id'] = 'Pilih OPD aktif di koperasi ini.';
        }

        if (filled($data['grade'] ?? null) && ! in_array($data['grade'], $status->grades(), true)) {
            $errors['grade'] = 'Golongan tidak sesuai dengan status pegawai.';
        }

        return $errors;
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

    /** OPD yang sudah dinonaktifkan boleh tetap dipakai anggota lamanya, tetapi tidak bisa dipilih baru. */
    private function agencyAllowed(int $agencyId, int $cooperativeId, ?Member $member): bool
    {
        $currentId = $member === null
            ? null
            : MemberEmployment::query()->where('member_id', $member->id)->value('agency_id');

        return Agency::query()
            ->where('cooperative_id', $cooperativeId)
            ->whereKey($agencyId)
            ->when($currentId !== $agencyId, fn ($query) => $query->active())
            ->exists();
    }

    /** @param  EmploymentInput  $data */
    private static function status(array $data): ?EmploymentStatus
    {
        return $data['status'] instanceof EmploymentStatus
            ? $data['status']
            : EmploymentStatus::tryFrom((string) $data['status']);
    }

    /** @param  EmploymentInput  $data */
    private static function agencyId(array $data): ?int
    {
        return filled($data['agency_id'] ?? null) ? (int) $data['agency_id'] : null;
    }
}
