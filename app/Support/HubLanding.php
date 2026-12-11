<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Cooperative;
use App\Models\Member;
use Illuminate\Support\Facades\Cache;

/**
 * Data publik untuk landing Koperasi Hub dan Portal Koperasi per tenant.
 */
final class HubLanding
{
    /**
     * @return array{cooperatives: int, members: int, male: int, female: int, villages: int}
     */
    public static function stats(): array
    {
        return Cache::remember('hub.stats', now()->addMinutes(5), function (): array {
            $byGender = Member::query()
                ->where('membership_status', 'active')
                ->selectRaw('gender, COUNT(*) as total')
                ->groupBy('gender')
                ->pluck('total', 'gender');

            $active = Cooperative::query()->where('status', 'active');

            return [
                'cooperatives' => (int) (clone $active)->count(),
                'members' => (int) $byGender->sum(),
                'male' => (int) ($byGender['male'] ?? 0),
                'female' => (int) ($byGender['female'] ?? 0),
                'villages' => (int) (clone $active)->whereNotNull('village_id')->distinct()->count('village_id'),
            ];
        });
    }

    /**
     * Pecahan koperasi per tipe dan lima koperasi dengan anggota terbanyak, untuk halaman statistik.
     *
     * @return array{types: list<array{label: string, value: int}>, top: list<array{name: string, slug: string, members: int}>}
     */
    public static function insight(): array
    {
        return Cache::remember('hub.insight', now()->addMinutes(5), function (): array {
            $byType = Cooperative::query()->where('status', 'active')
                ->selectRaw('type, COUNT(*) as total')->groupBy('type')->pluck('total', 'type');

            $top = Cooperative::query()->where('status', 'active')->whereNotNull('slug')
                ->withCount(['members as active_members_count' => fn($q) => $q->where('membership_status', 'active')])
                ->orderByDesc('active_members_count')->limit(5)->get()
                ->map(fn(Cooperative $c): array => ['name' => $c->name, 'slug' => $c->slug, 'members' => (int) $c->active_members_count])
                ->all();

            return [
                'types' => [
                    ['label' => 'Koperasi Desa/Kelurahan Merah Putih', 'value' => (int) ($byType['kdkmp'] ?? 0)],
                    ['label' => 'Koperasi Umum', 'value' => (int) ($byType['umum'] ?? 0)],
                ],
                'top' => $top,
            ];
        });
    }

    /**
     * Kartu tenant koperasi: koperasi aktif dengan anggota terbanyak.
     *
     * @return list<array{name: string, slug: string, logo: string, location: string, members: int, type: string}>
     */
    public static function tenants(int $limit = 8): array
    {
        return Cache::remember("hub.tenants.v5.$limit", now()->addMinutes(5), function () use ($limit): array {
            return Cooperative::query()
                ->where('status', 'active')
                ->whereNotNull('slug')
                ->with(['village.district', 'galleryPhotos'])
                ->withCount([
                    'members as active_members_count' => fn($q) => $q->where('membership_status', 'active'),
                    'members as male_count' => fn($q) => $q->where('membership_status', 'active')->where('gender', 'male'),
                    'members as female_count' => fn($q) => $q->where('membership_status', 'active')->where('gender', 'female'),
                ])
                ->orderByDesc('active_members_count')
                ->orderBy('name')
                ->limit($limit)
                ->get()
                ->map(fn(Cooperative $c): array => self::card($c))
                ->all();
        });
    }

    /**
     * Pencarian koperasi aktif berdasarkan nama, desa/kelurahan, atau kecamatan.
     *
     * @return list<array<string, mixed>>
     */
    public static function search(string $q, int $limit = 8): array
    {
        $like = '%' . addcslashes(mb_strtolower(trim($q)), '\\%_') . '%';

        return Cooperative::query()
            ->where('status', 'active')
            ->whereNotNull('slug')
            ->where(fn($w) => $w
                ->whereRaw('LOWER(name) LIKE ?', [$like])
                ->orWhereHas('village', fn($v) => $v->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereHas('district', fn($d) => $d->whereRaw('LOWER(name) LIKE ?', [$like]))))
            ->with(['village.district', 'galleryPhotos'])
            ->withCount([
                'members as active_members_count' => fn($m) => $m->where('membership_status', 'active'),
                'members as male_count' => fn($m) => $m->where('membership_status', 'active')->where('gender', 'male'),
                'members as female_count' => fn($m) => $m->where('membership_status', 'active')->where('gender', 'female'),
            ])
            ->orderByDesc('active_members_count')
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(fn(Cooperative $c): array => self::card($c))
            ->all();
    }

    /**
     * @return array{name: string, slug: string, logo: string, location: string, members: int, type: string}
     */
    public static function card(Cooperative $c): array
    {
        $village = $c->village;
        $location = collect([$village?->name, $village?->district?->name])->filter()->implode(', ');

        return [
            'name' => $c->name,
            'slug' => $c->slug,
            'logo' => self::logo($c),
            'cover' => $c->relationLoaded('galleryPhotos') ? $c->galleryPhotos->first()?->url : $c->galleryPhotos()->first()?->url,
            'location' => $location !== '' ? $location : 'Indonesia',
            'members' => (int) ($c->active_members_count ?? $c->members()->where('membership_status', 'active')->count()),
            'male' => (int) ($c->male_count ?? $c->members()->where('membership_status', 'active')->where('gender', 'male')->count()),
            'female' => (int) ($c->female_count ?? $c->members()->where('membership_status', 'active')->where('gender', 'female')->count()),
            'type' => $c->type?->value === 'kdkmp' ? 'Koperasi Desa/Kelurahan Merah Putih' : 'Koperasi Umum',
            'verified' => filled($c->legal_number),
        ];
    }

    /** Logo unggahan koperasi; bila belum ada, logo resmi program koperasi sesuai tipe. */
    public static function logo(Cooperative $c): string
    {
        if ($url = $c->logo_url) {
            return $url;
        }

        $pool = $c->type?->value === 'kdkmp'
            ? ['logo-kdmp.png', 'logo-kdkmp.png']
            : ['logo-koperasi.png'];

        return asset('assets/logos/' . $pool[abs(crc32((string) $c->slug)) % count($pool)]);
    }

    /**
     * Logo platform dan program koperasi untuk hero (nama tampil sebagai tooltip).
     *
     * @return list<array{name: string, logo: string}>
     */
    public static function platforms(): array
    {
        $l = fn(string $f): string => asset('assets/logos/' . $f);

        return [
            ['name' => 'Simkopdes', 'logo' => $l('logo-simkopdes.webp'), 'wide' => true],
            ['name' => 'Koperasi Desa Merah Putih', 'logo' => $l('logo-kdmp.png')],
            ['name' => 'Koperasi Kelurahan Merah Putih', 'logo' => $l('logo-kdkmp.png')],
            ['name' => 'Koperasi Indonesia', 'logo' => $l('logo-koperasi.png')],
            ['name' => 'Diskum Kabupaten Tangerang', 'logo' => $l('logo-maskot.webp')],
            ['name' => 'Provinsi Banten', 'logo' => $l('lambang-banten-hd.webp')],
            ['name' => 'Tangerang Gemilang', 'logo' => $l('logo-tangerang-gemilang.png'), 'wide' => true],
            ['name' => 'Kabupaten Tangerang', 'logo' => $l('logo-partner-2.png')],
        ];
    }

    /**
     * Anggota baru per bulan (delapan bulan terakhir) dan total kumulatif, untuk grafik pertumbuhan.
     *
     * @return list<array{label: string, full: string, value: int, total: int}>
     */
    public static function memberGrowth(int $months = 8): array
    {
        return Cache::remember("hub.growth.v2.$months", now()->addMinutes(5), function () use ($months): array {
            $start = now()->startOfMonth()->subMonths($months - 1);
            $before = Member::query()->where('membership_status', 'active')->where('join_date', '<', $start)->count();
            $rows = Member::query()->where('membership_status', 'active')->where('join_date', '>=', $start)
                ->get(['join_date'])->groupBy(fn($m) => $m->join_date->format('Y-m'))->map->count();

            $out = [];
            $running = $before;
            for ($i = 0; $i < $months; $i++) {
                $d = $start->copy()->addMonths($i);
                $v = (int) ($rows[$d->format('Y-m')] ?? 0);
                $running += $v;
                $out[] = ['label' => $d->locale('id')->isoFormat('MMM'), 'full' => $d->locale('id')->isoFormat('MMMM YYYY'), 'value' => $v, 'total' => $running];
            }

            return $out;
        });
    }

    /**
     * Anggota baru per bulan untuk satu koperasi (enam bulan terakhir), terbaru di atas.
     *
     * @return list<array{label: string, value: int, total: int}>
     */
    public static function memberMonthly(Cooperative $c, int $months = 6): array
    {
        $start = now()->startOfMonth()->subMonths($months - 1);
        $base = $c->members()->where('membership_status', 'active')->where('join_date', '<', $start)->count();
        $rows = $c->members()->where('membership_status', 'active')->where('join_date', '>=', $start)
            ->get(['join_date'])->groupBy(fn($m) => $m->join_date->format('Y-m'))->map->count();
        $out = [];
        $run = $base;
        for ($i = 0; $i < $months; $i++) {
            $d = $start->copy()->addMonths($i);
            $v = (int) ($rows[$d->format('Y-m')] ?? 0);
            $run += $v;
            $out[] = ['label' => $d->locale('id')->isoFormat('MMMM YYYY'), 'value' => $v, 'total' => $run];
        }

        return array_reverse($out);
    }

    /**
     * Pohon struktur organisasi koperasi dari data pengurus dan pengawas.
     *
     * @return array<string, mixed>
     */
    public static function orgTree(Cooperative $c, $pengurus, $pengawas, $units): array
    {
        $sort = fn($list) => $list->sortBy(fn($o) => stripos((string) $o->position, 'ketua') !== false ? 0 : 1)->values();
        $pengurus = $sort($pengurus);
        $pengawas = $sort($pengawas);
        $node = fn($o) => ['name' => $o->name, 'role' => $o->position];

        $children = $pengawas->map($node)->all();

        if ($pengurus->isNotEmpty()) {
            $head = $node($pengurus->first());
            $kids = $pengurus->slice(1)->map($node)->all();
            if ($units->isNotEmpty()) {
                $kids[] = [
                    'name' => 'Pengelola Usaha',
                    'role' => 'Unit usaha koperasi',
                    'children' => $units->take(4)->map(fn($u) => ['name' => $u->title, 'role' => $u->business_type ?: 'Unit usaha'])->all(),
                ];
            }
            $head['children'] = $kids;
            $children[] = $head;
        }

        return ['name' => 'Rapat Anggota', 'role' => 'Kekuasaan tertinggi koperasi', 'emblem' => true, 'children' => $children];
    }

    /**
     * Teks "Tentang Kami" di landing.
     *
     * @return array{quote: string, name: ?string, role: string, photo: ?string, paragraphs: list<string>}
     */
    public static function greeting(): array
    {
        return [
            'quote' => 'Dari anggota, oleh anggota, untuk anggota.',
            'name' => null,
            'role' => 'Koperasi Hub',
            'photo' => null,
            'paragraphs' => [
                'Koperasi Hub adalah platform digital yang menyatukan koperasi desa, kelurahan, dan umum dalam satu tempat. Pengurus mengelola keanggotaan, simpan pinjam, dan usaha; anggota memantau lewat aplikasi di ponsel; masyarakat bisa melihat profil koperasi di portal publiknya.',
                'Kami percaya koperasi kuat ketika datanya rapi dan terbuka bagi anggotanya. Karena itu setiap koperasi mendapat portal sendiri yang menampilkan unit usaha, jumlah anggota, dan susunan pengurus.',
                'Mari bergabung, unduh aplikasinya, dan jadikan koperasi di sekitar Anda lebih maju bersama.',
            ],
        ];
    }

    public static function number(int $value): string
    {
        return number_format($value, 0, ',', '.');
    }
}
