<?php

namespace App\Filament\Resources\Members\Support;

use App\Enums\CooperativeType;
use App\Filament\Resources\Members\Schemas\MemberForm;
use App\Models\LoanSchedule;
use App\Models\Member;
use App\Support\MediaUrl;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Carbon;

/**
 * Data untuk tampilan profil di tab Data Anggota (halaman Lihat): banner identitas, informasi
 * pribadi, kartu anggota, serta ringkasan simpanan dan pinjaman.
 */
final class MemberProfile
{
    /**
     * @return array<string, mixed>
     */
    public static function for(Member $member): array
    {
        // Dipakai dua tampilan (banner dan kolom kanan) pada satu render; hitung sekali.
        static $cache = [];

        return $cache[$member->id.'|'.$member->updated_at?->timestamp.'|'.spl_object_id($member)] ??= self::build($member);
    }

    /**
     * @return array<string, mixed>
     */
    private static function build(Member $member): array
    {
        $member->loadMissing(['user:id,email', 'cooperative', 'savingAccounts.savingType:id,name']);

        $savings = $member->savingAccounts
            ->groupBy(fn ($account): string => $account->savingType?->name ?? 'Lainnya')
            ->map(fn ($accounts): float => (float) $accounts->sum('balance'))
            ->sortDesc();

        $openSchedules = LoanSchedule::query()
            ->whereHas('loan', fn ($query) => $query->where('member_id', $member->id)->where('status', 'active'))
            ->where('remaining_amount', '>', 0);

        $nextDue = (clone $openSchedules)->orderBy('due_date')->value('due_date');
        $cooperative = $member->cooperative;

        return [
            'member' => $member,
            'initials' => self::initials($member->full_name),
            'photoUrl' => MediaUrl::fromKey($member->profile_photo),
            'whatsappUrl' => self::whatsappUrl($member->phone),
            'status' => self::status($member->membership_status),
            'maskedNik' => self::maskNik($member->nik),
            'gender' => match ($member->gender) {
                'male' => 'Laki-laki',
                'female' => 'Perempuan',
                default => null,
            },
            'occupation' => MemberForm::OCCUPATIONS[$member->occupation] ?? $member->occupation,
            'education' => MemberForm::EDUCATIONS[$member->education] ?? $member->education,
            'membershipLength' => self::membershipLength($member),
            'cooperativeName' => $cooperative?->name,
            'cooperativeLegalNumber' => $cooperative?->legal_number,
            'cooperativeLogoUrl' => $cooperative?->logo_url ?: asset($cooperative?->type === CooperativeType::Umum
                ? 'assets/logos/logo-koperasi.png'
                : 'assets/logos/logo-kdkmp.png'),
            // Kode QR di tampak belakang kartu anggota; isinya nomor anggota.
            'qrSvg' => filled($member->member_number) ? self::qrSvg((string) $member->member_number) : null,
            'savings' => $savings,
            'totalSavings' => (float) $savings->sum(),
            'activeLoans' => $member->loans()->where('status', 'active')->count(),
            'remainingLoan' => (float) (clone $openSchedules)->sum('remaining_amount'),
            'nextDue' => $nextDue ? Carbon::parse($nextDue) : null,
        ];
    }

    /**
     * @return array{label: string, color: string}
     */
    public static function status(?string $status): array
    {
        return match ($status) {
            'active' => ['label' => 'Anggota Aktif', 'color' => 'success'],
            'pending' => ['label' => 'Menunggu Persetujuan', 'color' => 'warning'],
            'suspended' => ['label' => 'Ditangguhkan', 'color' => 'danger'],
            'resigned' => ['label' => 'Sudah Keluar', 'color' => 'warning'],
            'inactive' => ['label' => 'Tidak Aktif', 'color' => 'gray'],
            default => ['label' => (string) $status, 'color' => 'gray'],
        };
    }

    public static function maskNik(?string $nik): ?string
    {
        if (! $nik || strlen($nik) < 8) {
            return $nik;
        }

        return substr($nik, 0, 4).str_repeat('*', strlen($nik) - 6).substr($nik, -2);
    }

    /**
     * Lama keanggotaan sejak tanggal bergabung, misalnya "2 tahun 3 bulan" atau "Kurang dari sebulan".
     */
    public static function membershipLength(Member $member): ?string
    {
        if (! $member->join_date || $member->join_date->isFuture()) {
            return null;
        }

        $until = $member->resign_date ?? now();
        $diff = $member->join_date->diff($until);

        $parts = array_filter([
            $diff->y > 0 ? "{$diff->y} tahun" : null,
            $diff->m > 0 ? "{$diff->m} bulan" : null,
        ]);

        return $parts === [] ? 'Kurang dari sebulan' : implode(' ', $parts);
    }

    public static function initials(?string $name): string
    {
        $words = preg_split('/\s+/', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);

        return mb_strtoupper(collect($words)->take(2)->map(fn (string $word): string => mb_substr($word, 0, 1))->implode('')) ?: '?';
    }

    /**
     * QR berbentuk SVG (bacon/bacon-qr-code), tanpa margin agar pas di bingkai kartu.
     */
    public static function qrSvg(string $content): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(220, 0), new SvgImageBackEnd));

        return trim((string) preg_replace('/^<\?xml[^>]*\?>/', '', $writer->writeString($content)));
    }

    private static function whatsappUrl(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if ($digits === '') {
            return null;
        }

        return 'https://wa.me/'.(str_starts_with($digits, '0') ? '62'.substr($digits, 1) : $digits);
    }
}
