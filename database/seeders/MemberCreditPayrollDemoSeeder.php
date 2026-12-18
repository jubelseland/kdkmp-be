<?php

namespace Database\Seeders;

use App\Models\Cooperative;
use App\Models\Member;
use App\Models\MemberCreditPayrollBatch;
use App\Models\MemberReceivable;
use App\Models\MemberReceivablePayment;
use App\Models\PaymentMethod;
use App\Models\PosTransaction;
use App\Models\Store;
use App\Models\User;
use App\Services\MemberCreditPayrollService;
use App\Services\MemberCreditService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Data contoh Piutang Anggota → Potong gaji, lengkap dari yang belum ditagih sampai yang sudah terpotong.
 *
 * Dijalankan manual (tidak ikut DatabaseSeeder):
 *   php artisan db:seed --class=MemberCreditPayrollDemoSeeder
 *
 * Seeder memakai service yang sama dengan layar aslinya (tagihan, daftar, impor hasil, pembatalan), jadi
 * saldo, alokasi tertua-dulu, dan jurnalnya konsisten. Aman dijalankan ulang: bila anggota contoh (nomor
 * berawalan "PGJ-") sudah ada di koperasi sasaran, seeder berhenti tanpa menambah apa pun.
 *
 * Kasus yang dibuat (nama anggota dan nomor di bawah):
 *
 *  Daftar 1 · Dinas Pendidikan · SUDAH DIIMPOR (hasil potongan putaran pertama)
 *    PGJ-01 Budi     tagihan 200.000  → terpotong penuh               → lunas
 *    PGJ-02 Sari     tagihan 300.000  → terpotong sebagian 150.000    → sisa 150.000
 *    PGJ-03 Dewi     tagihan 250.000  → kolom kosong (tidak terpotong) → tetap menunggak
 *    PGJ-04 Eko      2 tagihan 120.000 + 180.000, terpotong 200.000   → tagihan tertua lunas, yang baru sisa 100.000
 *
 *  Daftar 2 · Puskesmas · SUDAH DIIMPOR (putaran kedua, menyertakan sisa dari daftar 1)
 *    PGJ-02 Sari     sisa 150.000 → terpotong penuh → lunas
 *    PGJ-04 Eko      sisa 100.000 → terpotong penuh → lunas
 *    PGJ-03 Dewi     250.000      → lagi-lagi tidak terpotong
 *    PGJ-05 Rina     400.000      → terpotong penuh, lalu pelunasannya DIBATALKAN (salah potong) → tagihan terbuka lagi
 *    PGJ-06 Tono     150.000      → terpotong penuh
 *
 *  Daftar 3 · RSUD · MENUNGGU HASIL POTONGAN (sudah diekspor, belum diimpor)
 *    PGJ-03 Dewi, PGJ-05 Rina (ditagih lagi), PGJ-07 Wati 500.000, PGJ-08 Yanto 275.000,
 *    PGJ-09 Lina 300.000 yang sesudah ekspor sudah membayar tunai 100.000 (sisa sekarang 200.000, lebih
 *    kecil dari yang ditagihkan, jadi mengimpor potongan penuh akan ditolak).
 *
 *  Daftar 4 · Dinas Kesehatan · DIBATALKAN (salah pilih pemberi kerja)
 *    PGJ-10 Hasan 220.000, tagihan kembali bebas untuk didaftarkan ulang.
 *
 *  Belum masuk daftar mana pun
 *    PGJ-10 Hasan   jatuh tempo lewat, daftar sebelumnya dibatalkan
 *    PGJ-11 Maya    jatuh tempo lewat 2 hari, belum didaftarkan
 *    PGJ-12 Agus    belum jatuh tempo (tidak akan masuk daftar)
 */
class MemberCreditPayrollDemoSeeder extends Seeder
{
    private MemberCreditService $credit;

    private MemberCreditPayrollService $payroll;

    private Cooperative $cooperative;

    private Store $store;

    private User $actor;

    private PaymentMethod $creditMethod;

    public function run(): void
    {
        $cooperative = Cooperative::query()->orderBy('id')->first();

        if (! $cooperative) {
            $this->command?->warn('Belum ada koperasi. Jalankan CooperativeSeeder dulu.');

            return;
        }

        if (Member::query()->where('cooperative_id', $cooperative->id)->where('member_number', 'like', 'PGJ-%')->exists()) {
            $this->command?->info('Data contoh potong gaji sudah ada, dilewati.');

            return;
        }

        $this->cooperative = $cooperative;
        $this->credit = app(MemberCreditService::class);
        $this->payroll = app(MemberCreditPayrollService::class);
        $this->actor = $this->resolveActor();
        $this->store = $this->resolveStore();
        $this->creditMethod = PaymentMethod::query()->firstOrCreate(
            ['cooperative_id' => $cooperative->id, 'type' => PaymentMethod::TYPE_MEMBER_CREDIT],
            ['name' => 'Kredit anggota', 'is_active' => true],
        );

        $m = [];
        foreach ([
            1 => 'Budi Santoso', 2 => 'Sari Wulandari', 3 => 'Dewi Lestari', 4 => 'Eko Prasetyo',
            5 => 'Rina Marlina', 6 => 'Tono Suharto', 7 => 'Wati Handayani', 8 => 'Yanto Wijaya',
            9 => 'Lina Kartika', 10 => 'Hasan Basri', 11 => 'Maya Anggraini', 12 => 'Agus Salim',
        ] as $i => $name) {
            $m[$i] = $this->member($i, $name);
        }

        // Semua belanja dibuat dulu dengan jatuh tempo normal (anggota yang menunggak tidak bisa berutang lagi),
        // lalu jatuh tempo digeser ke masa lalu per tahap.

        // ── Tahap 1: daftar 1 (Dinas Pendidikan), sudah diimpor ──
        $r1 = $this->sale($m[1], 200000, daysOverdue: 60);
        $r2 = $this->sale($m[2], 300000, daysOverdue: 60);
        $r3 = $this->sale($m[3], 250000, daysOverdue: 60);
        $r4a = $this->sale($m[4], 120000);
        $r4b = $this->sale($m[4], 180000);
        $this->age($r4a, 62);
        $this->age($r4b, 58);

        $batch1 = $this->payroll->createBatch($this->cooperative->id, 'Dinas Pendidikan', now(), $this->actor, 'Potongan gaji bulan lalu (contoh).');
        $this->payroll->importResults($batch1, [
            ['nomor_anggota' => 'PGJ-01', 'dipotong' => 200000],
            ['nomor_anggota' => 'PGJ-02', 'dipotong' => 150000],
            ['nomor_anggota' => 'PGJ-03', 'dipotong' => null],
            ['nomor_anggota' => 'PGJ-04', 'dipotong' => '200.000'],
        ], $this->actor);
        $this->backdate($batch1, 25);

        // ── Tahap 2: daftar 2 (Puskesmas), sudah diimpor; ikut membawa sisa daftar 1 ──
        $r5 = $this->sale($m[5], 400000, daysOverdue: 40);
        $r6 = $this->sale($m[6], 150000, daysOverdue: 40);

        $batch2 = $this->payroll->createBatch($this->cooperative->id, 'Puskesmas', now(), $this->actor, 'Putaran kedua, menyertakan sisa putaran pertama (contoh).');
        $this->payroll->importResults($batch2, [
            ['nomor_anggota' => 'PGJ-02', 'dipotong' => 150000],
            ['nomor_anggota' => 'PGJ-04', 'dipotong' => 100000],
            ['nomor_anggota' => 'PGJ-03', 'dipotong' => 0],
            ['nomor_anggota' => 'PGJ-05', 'dipotong' => 400000],
            ['nomor_anggota' => 'PGJ-06', 'dipotong' => 150000],
        ], $this->actor);
        $this->backdate($batch2, 10);

        // Rina dipotong salah (seharusnya bukan pegawai Puskesmas): pelunasan dibatalkan, tagihan terbuka lagi.
        $rinaPayment = MemberReceivablePayment::query()->where('member_id', $m[5]->id)->where('method', MemberReceivablePayment::METHOD_PAYROLL_DEDUCTION)->sole();
        $this->credit->cancelPayment($rinaPayment, $this->actor, 'Salah potong: anggota bukan pegawai Puskesmas.');

        // ── Tahap 3: daftar 3 (RSUD), menunggu hasil ──
        $r7 = $this->sale($m[7], 500000, daysOverdue: 20);
        $r8 = $this->sale($m[8], 275000, daysOverdue: 20);
        $r9 = $this->sale($m[9], 300000, daysOverdue: 20);

        $batch3 = $this->payroll->createBatch($this->cooperative->id, 'RSUD', now(), $this->actor, 'Menunggu hasil dari bagian kepegawaian (contoh).');

        // Lina membayar tunai sesudah daftar diekspor, sehingga sisa tagihannya lebih kecil dari yang ditagihkan.
        $this->credit->receivePayment($m[9], 100000, MemberReceivablePayment::METHOD_CASH, $this->actor, 'pgj-demo-lina-tunai', null, 'Bayar tunai di kantor koperasi');

        // ── Tahap 4: daftar 4 (Dinas Kesehatan), dibatalkan ──
        $r10 = $this->sale($m[10], 220000, daysOverdue: 15);
        $r11 = $this->sale($m[11], 180000, daysOverdue: 2);
        $this->sale($m[12], 90000); // belum jatuh tempo

        $batch4 = $this->payroll->createBatch($this->cooperative->id, 'Dinas Kesehatan', now()->subDays(10), $this->actor);
        $this->payroll->cancelBatch($batch4, $this->actor, 'Salah pilih pemberi kerja: Hasan ternyata pegawai swasta.');

        $this->command?->info('Data contoh potong gaji dibuat: 4 daftar, 12 anggota (PGJ-01 s.d. PGJ-12).');
    }

    private function resolveActor(): User
    {
        return User::query()->where('cooperative_id', $this->cooperative->id)->orderBy('id')->first()
            ?? User::query()->whereNull('cooperative_id')->orderBy('id')->first()
            ?? User::query()->orderBy('id')->firstOrFail();
    }

    private function resolveStore(): Store
    {
        return Store::query()->where('cooperative_id', $this->cooperative->id)->orderBy('id')->first()
            ?? Store::create([
                'cooperative_id' => $this->cooperative->id,
                'name' => 'Gerai Koperasi',
                'slug' => 'gerai-koperasi-'.$this->cooperative->id,
                'store_type' => 'grocery',
                'is_official' => true,
                'is_active' => true,
            ]);
    }

    private function member(int $index, string $name): Member
    {
        $member = Member::create([
            'cooperative_id' => $this->cooperative->id,
            'full_name' => $name,
            'member_number' => sprintf('PGJ-%02d', $index),
            'membership_status' => 'active',
            'phone' => sprintf('0813%08d', 7770000 + $index),
        ]);

        $this->credit->setLimit($member, 1000000, $this->actor, 'Limit awal (data contoh potong gaji)');

        return $member->refresh();
    }

    /** Belanja kredit lewat service asli; bila $daysOverdue diisi, jatuh tempo digeser ke belakang. */
    private function sale(Member $member, float $amount, ?int $daysOverdue = null): MemberReceivable
    {
        $sale = PosTransaction::create([
            'cooperative_id' => $this->cooperative->id,
            'store_id' => $this->store->id,
            'member_id' => $member->id,
            'cashier_id' => $this->actor->id,
            'payment_method_id' => $this->creditMethod->id,
            'subtotal' => $amount,
            'total_amount' => $amount,
            'cash_received' => 0,
            'change_amount' => 0,
            'status' => 'completed',
            'transaction_date' => now(),
        ]);

        $receivable = DB::transaction(fn () => $this->credit->recordCreditSale($sale, $this->actor));

        return $daysOverdue === null ? $receivable : $this->age($receivable, $daysOverdue);
    }

    private function age(MemberReceivable $receivable, int $daysOverdue): MemberReceivable
    {
        $due = Carbon::today()->subDays($daysOverdue);

        $receivable->forceFill([
            'due_date' => $due->toDateString(),
            'transaction_date' => $due->copy()->subDays(30)->toDateString(),
        ])->save();

        return $receivable;
    }

    private function backdate(MemberCreditPayrollBatch $batch, int $daysAgo): void
    {
        $at = now()->subDays($daysAgo);

        $batch->forceFill(['created_at' => $at, 'imported_at' => $at])->save();
    }
}
