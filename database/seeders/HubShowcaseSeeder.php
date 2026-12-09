<?php

namespace Database\Seeders;

use App\Models\Cooperative;
use App\Models\Village;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Data contoh koperasi untuk landing Koperasi Hub: kartu tenant, statistik, dan portal.
 * Aman dijalankan ulang: koperasi dicari lewat nomor badan hukum, anggota hanya diisi bila masih kosong.
 * Foto galeri contoh (Wikimedia Commons, lihat CREDITS.txt) ada di public/assets/images/gallery.
 */
class HubShowcaseSeeder extends Seeder
{
    /** @var list<array{string, string, int}> nama, tipe, jumlah anggota */
    private array $tenants = [
        ['KDMP Pasir Kronjo Sejahtera', 'kdkmp', 164],
        ['KDMP Sukamanah Rajeg Mandiri', 'kdkmp', 212],
        ['KDMP Bojongkamal Legok Makmur', 'kdkmp', 138],
        ['Koperasi Kelurahan Merah Putih Cipondoh Jaya', 'kdkmp', 187],
        ['Koperasi Desa Merah Putih Tani Makmur Mauk', 'kdkmp', 243],
        ['Koperasi Pegawai Sinar Banten', 'umum', 96],
        ['Koperasi Nelayan Bahari Kronjo', 'umum', 121],
        ['Koperasi Konsumen Warga Sejahtera', 'umum', 78],
        ['KDMP Cisoka Berkah', 'kdkmp', 154],
        ['KDMP Kresek Maju Bersama', 'kdkmp', 176],
        ['Koperasi Pemuda Kreatif Tigaraksa', 'umum', 64],
        ['KDMP Teluknaga Bina Sejahtera', 'kdkmp', 199],
        ['Koperasi Perempuan Mandiri Curug', 'umum', 112],
    ];

    private array $first = ['Ahmad', 'Siti', 'Budi', 'Rina', 'Dedi', 'Yuni', 'Agus', 'Lia', 'Hendra', 'Nur', 'Joko', 'Wati', 'Rudi', 'Fitri', 'Eko', 'Sari', 'Wahyu', 'Maya', 'Imam', 'Ratna'];

    private array $last = ['Santoso', 'Aminah', 'Hidayat', 'Lestari', 'Pratama', 'Rahayu', 'Saputra', 'Wulandari', 'Kurniawan', 'Permata', 'Setiawan', 'Maulana', 'Fauzi', 'Anggraini'];

    private array $activities = [
        ['47111', 'Toko Sembako Koperasi', 'Perdagangan'],
        ['64921', 'Unit Simpan Pinjam', 'Jasa Keuangan'],
        ['46201', 'Pengumpulan Hasil Tani', 'Pertanian'],
        ['47721', 'Apotek dan Klinik Desa', 'Kesehatan'],
        ['49431', 'Logistik dan Pergudangan Desa', 'Logistik'],
        ['56101', 'Kantin dan Katering', 'Kuliner'],
        ['96011', 'Laundry Koperasi', 'Jasa'],
    ];

    public function run(): void
    {
        $villages = Village::query()->orderBy('id')->get();

        if ($villages->isEmpty()) {
            $this->command?->error('Desa belum ada. Jalankan VillageSeeder dahulu.');

            return;
        }

        mt_srand(2026);
        $step = max(1, intdiv($villages->count(), count($this->tenants) + 1));

        foreach ($this->tenants as $i => [$name, $type, $memberCount]) {
            $village = $villages[min($villages->count() - 1, ($i + 1) * $step)];
            $legal = sprintf('AHU-HUB%04d.AH.01.29.TAHUN 2026', $i + 1);

            $coop = Cooperative::query()->where('legal_number', $legal)->first()
                ?? Cooperative::create([
                    'village_id' => $village->id,
                    'legal_number' => $legal,
                    'name' => $name,
                    'address' => 'Jl. Raya '.Str::of($village->name)->replace(['Desa ', 'Kelurahan '], '').' No. '.mt_rand(1, 99).', Banten',
                    'phone' => '0812'.mt_rand(10000000, 99999999),
                    'email' => Str::slug($name).'@contoh.test',
                    'established_date' => now()->subDays(mt_rand(30, 400))->toDateString(),
                    'status' => 'active',
                    'type' => $type,
                ]);

            $this->seedMembers($coop, $memberCount, $i);
            $this->seedOfficials($coop);
            $this->seedActivities($coop);
        }

        // Setiap koperasi aktif punya galeri contoh, termasuk koperasi yang sudah ada sebelumnya.
        Cooperative::query()->where('status', 'active')->each(fn (Cooperative $c) => $this->seedGallery($c));
    }

    /** Foto contoh di public/assets/images/gallery; ganti dengan unggahan koperasi bila sudah ada. */
    private function seedGallery(Cooperative $coop): void
    {
        if (DB::table('cooperative_gallery_photos')->where('cooperative_id', $coop->id)->exists()) {
            return;
        }

        $shots = [
            ['Gerai koperasi desa', 'Gerai Koperasi Desa Merah Putih yang melayani warga.'],
            ['Pembangunan gerai', 'Gerai koperasi di lingkungan desa.'],
            ['Gerai di pusat desa', 'Gerai koperasi di dekat pusat kegiatan warga.'],
            ['Gerai pagi hari', 'Suasana gerai koperasi di pagi hari.'],
            ['Kantor koperasi', 'Kantor dan gerai koperasi desa.'],
            ['Gerai Merah Putih', 'Gerai Koperasi Desa Merah Putih.'],
            ['Armada pickup', 'Armada operasional untuk distribusi barang koperasi.'],
        ];

        $offset = $coop->id % count($shots);
        for ($k = 0; $k < 6; $k++) {
            [$title, $caption] = $shots[($offset + $k) % count($shots)];
            DB::table('cooperative_gallery_photos')->insert([
                'cooperative_id' => $coop->id,
                'title' => $title,
                'caption' => $caption,
                'image_path' => 'assets/images/gallery/kegiatan-'.((($offset + $k) % count($shots)) + 1).'.webp',
                'taken_on' => now()->subDays(10 + $k * 17)->toDateString(),
                'sort_order' => $k,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function seedMembers(Cooperative $coop, int $count, int $index): void
    {
        if (DB::table('members')->where('cooperative_id', $coop->id)->exists()) {
            return;
        }

        $rows = [];
        for ($n = 1; $n <= $count; $n++) {
            $gender = mt_rand(1, 100) <= 52 ? 'male' : 'female';
            $rows[] = [
                'cooperative_id' => $coop->id,
                'member_number' => sprintf('HUB%02d-%04d', $index + 1, $n),
                'nik' => sprintf('36%02d%02d%010d', $index + 1, mt_rand(1, 99), $coop->id * 100000 + $n),
                'full_name' => $this->first[array_rand($this->first)].' '.$this->last[array_rand($this->last)],
                'gender' => $gender,
                'address' => 'Banten',
                'phone' => '0813'.mt_rand(10000000, 99999999),
                'membership_status' => 'active',
                'join_date' => now()->subDays(mt_rand(1, 300))->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('members')->insert($chunk); // sengaja lewat query builder: tanpa notifikasi admin
        }
    }

    private function seedOfficials(Cooperative $coop): void
    {
        if (DB::table('cooperative_officials')->where('cooperative_id', $coop->id)->exists()) {
            return;
        }

        $roles = [['PENGURUS', 'Ketua'], ['PENGURUS', 'Sekretaris'], ['PENGURUS', 'Bendahara'], ['PENGAWAS', 'Ketua Pengawas'], ['PENGAWAS', 'Anggota Pengawas']];
        foreach ($roles as $k => [$role, $position]) {
            DB::table('cooperative_officials')->insert([
                'cooperative_id' => $coop->id,
                'nik' => sprintf('36%014d', $coop->id * 1000 + $k),
                'name' => $this->first[array_rand($this->first)].' '.$this->last[array_rand($this->last)],
                'phone' => '0857'.mt_rand(10000000, 99999999),
                'board_role' => $role,
                'position' => $position,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function seedActivities(Cooperative $coop): void
    {
        if (DB::table('cooperative_business_activities')->where('cooperative_id', $coop->id)->exists()) {
            return;
        }

        $picked = collect($this->activities)->shuffle()->take(mt_rand(2, 4));
        foreach ($picked as [$kbli, $title, $type]) {
            DB::table('cooperative_business_activities')->insert([
                'cooperative_id' => $coop->id,
                'kbli_code' => $kbli,
                'title' => $title,
                'business_type' => $type,
                'monthly_sales_average' => mt_rand(5, 90) * 1000000,
                'business_duration_months' => mt_rand(3, 24),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
