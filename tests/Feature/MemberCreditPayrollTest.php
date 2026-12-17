<?php

use App\Enums\CooperativeType;
use App\Exports\MemberCreditSheetExport;
use App\Imports\MemberCreditPayrollImport;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Fase 3 belanja kredit anggota: potong gaji. Dua anggota berutang Rp200.000 dan Rp300.000, keduanya jatuh tempo.
 */
beforeEach(function () {
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    foreach ([
        ['1101', 'Kas', 'asset', 'debit'],
        ['1102', 'Bank', 'asset', 'debit'],
        ['1103', 'Piutang Usaha Gerai', 'asset', 'debit'],
        ['4101', 'Penjualan pada Anggota', 'revenue', 'credit'],
    ] as [$code, $name, $type, $normal]) {
        ChartOfAccount::create([
            'cooperative_id' => null, 'code' => $code, 'name' => $name, 'account_type' => $type, 'category' => 'Test',
            'normal_balance' => $normal, 'cash_flow_category' => 'operating', 'level' => 1, 'order' => 1, 'is_active' => true,
        ]);
    }

    $this->cooperative = Cooperative::create(['name' => 'Koperasi Gaji', 'slug' => 'koperasi-gaji', 'village_id' => 1, 'status' => 'active', 'type' => CooperativeType::Umum]);
    $this->store = Store::create(['cooperative_id' => $this->cooperative->id, 'name' => 'Gerai Gaji', 'slug' => 'gerai-gaji', 'store_type' => 'grocery', 'is_official' => true, 'is_active' => true]);
    $this->user = User::factory()->create(['cooperative_id' => $this->cooperative->id]);
    $this->actingAs($this->user);
    $this->credit = PaymentMethod::create(['cooperative_id' => $this->cooperative->id, 'name' => 'Kredit anggota', 'type' => PaymentMethod::TYPE_MEMBER_CREDIT, 'is_active' => true]);

    $this->service = app(MemberCreditService::class);
    $this->payroll = app(MemberCreditPayrollService::class);

    $make = function (string $number, string $name, float $amount): array {
        $member = Member::create(['cooperative_id' => $this->cooperative->id, 'full_name' => $name, 'member_number' => $number, 'membership_status' => 'active', 'phone' => '0812'.random_int(10000000, 99999999)]);
        $this->service->setLimit($member, 1000000, $this->user, 'Awal');
        $sale = PosTransaction::create([
            'cooperative_id' => $this->cooperative->id, 'store_id' => $this->store->id, 'member_id' => $member->id, 'cashier_id' => $this->user->id,
            'payment_method_id' => $this->credit->id, 'subtotal' => $amount, 'total_amount' => $amount, 'cash_received' => 0,
            'change_amount' => 0, 'status' => 'completed', 'transaction_date' => now(),
        ]);
        $receivable = DB::transaction(fn () => $this->service->recordCreditSale($sale, $this->user));
        $receivable->forceFill(['due_date' => now()->subDays(5)->toDateString()])->save();

        return [$member, $receivable];
    };

    [$this->budi, $this->budiReceivable] = $make('A-001', 'Budi', 200000);
    [$this->sari, $this->sariReceivable] = $make('A-002', 'Sari', 300000);
});

function newBatch(?string $employer = 'Dinas Pendidikan'): MemberCreditPayrollBatch
{
    return test()->payroll->createBatch(test()->cooperative->id, $employer, now(), test()->user);
}

it('membuat daftar dari tagihan jatuh tempo saja dan tidak menagih dua kali', function () {
    $other = Member::create(['cooperative_id' => $this->cooperative->id, 'full_name' => 'Belum Tempo', 'member_number' => 'A-003', 'membership_status' => 'active', 'phone' => '081200009999']);
    $this->service->setLimit($other, 500000, $this->user, 'Awal');
    $sale = PosTransaction::create(['cooperative_id' => $this->cooperative->id, 'store_id' => $this->store->id, 'member_id' => $other->id, 'cashier_id' => $this->user->id, 'payment_method_id' => $this->credit->id, 'subtotal' => 100000, 'total_amount' => 100000, 'cash_received' => 0, 'change_amount' => 0, 'status' => 'completed', 'transaction_date' => now()]);
    DB::transaction(fn () => $this->service->recordCreditSale($sale, $this->user));

    $batch = newBatch();

    expect($batch->items)->toHaveCount(2)
        ->and((float) $batch->total_billed)->toBe(500000.0)
        ->and($batch->status)->toBe(MemberCreditPayrollBatch::STATUS_EXPORTED)
        ->and($batch->batch_number)->toStartWith('PGJ');

    // Anggota yang sudah ada di daftar yang menunggu hasil tidak ditagih lagi.
    expect(fn () => newBatch('Pemberi Kerja Lain'))->toThrow(RuntimeException::class, 'Tidak ada tagihan jatuh tempo');
});

it('mencatat hasil potongan sebagai pelunasan, tertua dulu, tanpa menyentuh kas shift', function () {
    $batch = newBatch();

    $result = $this->payroll->importResults($batch, [
        ['nomor_anggota' => 'A-001', 'dipotong' => 200000],
        ['nomor_anggota' => 'A-002', 'dipotong' => '100.000'],
    ], $this->user);

    $payment = MemberReceivablePayment::where('member_id', $this->sari->id)->sole();
    expect($result->status)->toBe(MemberCreditPayrollBatch::STATUS_IMPORTED)
        ->and((float) $result->total_deducted)->toBe(300000.0)
        ->and($payment->method)->toBe(MemberReceivablePayment::METHOD_PAYROLL_DEDUCTION)
        ->and($payment->status)->toBe(MemberReceivablePayment::STATUS_CONFIRMED)
        ->and($payment->pos_shift_id)->toBeNull()
        ->and($payment->reference)->toBe($batch->batch_number)
        ->and($this->service->outstandingTotal($this->budi->id))->toBe(0.0)
        ->and($this->service->outstandingTotal($this->sari->id))->toBe(200000.0)
        ->and($this->budiReceivable->refresh()->status)->toBe(MemberReceivable::STATUS_PAID);
});

it('menjurnal potong gaji sebagai Debit 1102 Bank, Kredit 1103 Piutang', function () {
    $batch = newBatch();
    $this->payroll->importResults($batch, [['nomor_anggota' => 'A-001', 'dipotong' => 150000]], $this->user);

    $payment = MemberReceivablePayment::sole();
    $journal = JournalEntry::where('reference_type', MemberReceivablePayment::class)->where('reference_id', $payment->id)->sole();
    $id = fn (string $code) => ChartOfAccount::where('code', $code)->value('id');

    expect($journal->details->firstWhere('debit_amount', '>', 0)->chart_of_account_id)->toBe($id('1102'))
        ->and($journal->details->firstWhere('credit_amount', '>', 0)->chart_of_account_id)->toBe($id('1103'))
        ->and((float) $journal->details->sum('debit_amount'))->toBe((float) $journal->details->sum('credit_amount'));
});

it('hanya bisa diimpor sekali', function () {
    $batch = newBatch();
    $rows = [['nomor_anggota' => 'A-001', 'dipotong' => 50000]];

    $this->payroll->importResults($batch, $rows, $this->user);

    expect(fn () => $this->payroll->importResults($batch->refresh(), $rows, $this->user))->toThrow(RuntimeException::class, 'sudah diimpor');
    expect(MemberReceivablePayment::count())->toBe(1);
});

it('tidak mencatat apa pun bila ada satu baris yang salah', function () {
    $batch = newBatch();

    $attempt = fn (array $rows) => $this->payroll->importResults($batch->refresh(), $rows, $this->user);

    expect(fn () => $attempt([
        ['nomor_anggota' => 'A-001', 'dipotong' => 100000],
        ['nomor_anggota' => 'A-002', 'dipotong' => 999999],
    ]))->toThrow(RuntimeException::class, 'melebihi tagihan');

    expect(fn () => $attempt([['nomor_anggota' => 'X-999', 'dipotong' => 1000]]))->toThrow(RuntimeException::class, 'tidak ada di daftar');
    expect(fn () => $attempt([['nomor_anggota' => 'A-001', 'dipotong' => 1000], ['nomor_anggota' => 'A-001', 'dipotong' => 1000]]))->toThrow(RuntimeException::class, 'lebih dari sekali');
    expect(fn () => $attempt([['nomor_anggota' => 'A-001', 'dipotong' => 'abc']]))->toThrow(RuntimeException::class, 'bukan angka');
    expect(fn () => $attempt([['nomor_anggota' => 'A-001', 'dipotong' => -5]]))->toThrow(RuntimeException::class, 'minus');

    expect(MemberReceivablePayment::count())->toBe(0)
        ->and($batch->refresh()->status)->toBe(MemberCreditPayrollBatch::STATUS_EXPORTED);
});

it('menolak potongan yang melebihi sisa tagihan sekarang', function () {
    $batch = newBatch();
    $this->service->receivePayment($this->budi, 150000, MemberReceivablePayment::METHOD_CASH, $this->user);

    expect(fn () => $this->payroll->importResults($batch, [['nomor_anggota' => 'A-001', 'dipotong' => 200000]], $this->user))
        ->toThrow(RuntimeException::class, 'sisa tagihan sekarang Rp 50.000');
});

it('membatalkan daftar yang belum diisi, dan potong gaji yang sudah masuk dikoreksi lewat pembatalan pelunasan', function () {
    $cancelled = newBatch();
    $this->payroll->cancelBatch($cancelled, $this->user, 'Salah pemberi kerja');
    expect($cancelled->refresh()->status)->toBe(MemberCreditPayrollBatch::STATUS_CANCELLED);

    // Anggota bisa ditagihkan lagi di daftar baru.
    $batch = newBatch();
    $this->payroll->importResults($batch, [['nomor_anggota' => 'A-001', 'dipotong' => 200000]], $this->user);
    expect(fn () => $this->payroll->cancelBatch($batch->refresh(), $this->user, 'Terlambat'))->toThrow(RuntimeException::class, 'menunggu hasil');

    $this->service->cancelPayment(MemberReceivablePayment::sole(), $this->user, 'Pemberi kerja salah potong');
    expect($this->service->outstandingTotal($this->budi->id))->toBe(200000.0);
});

it('menolak pengguna koperasi lain', function () {
    $batch = newBatch();
    $other = Cooperative::create(['name' => 'Koperasi Lain', 'slug' => 'koperasi-lain-3', 'village_id' => 1, 'status' => 'active', 'type' => CooperativeType::Umum]);
    $outsider = User::factory()->create(['cooperative_id' => $other->id]);

    expect(fn () => $this->payroll->importResults($batch, [['nomor_anggota' => 'A-001', 'dipotong' => 1000]], $outsider))->toThrow(RuntimeException::class, 'bukan milik koperasi Anda')
        ->and(fn () => $this->payroll->cancelBatch($batch, $outsider, 'x'))->toThrow(RuntimeException::class, 'bukan milik koperasi Anda')
        ->and(fn () => $this->payroll->createBatch($this->cooperative->id, 'X', now(), $outsider))->toThrow(RuntimeException::class);
});

it('mengekspor daftar lalu membaca kembali hasilnya dari berkas Excel', function () {
    Storage::fake('local');
    $batch = newBatch();

    $rows = collect($this->payroll->exportRows($batch))
        ->map(fn (array $row): array => [$row[0], $row[1], $row[2], $row[0] === 'A-001' ? $row[2] : 120000])
        ->all();

    Excel::store(new MemberCreditSheetExport('Potong Gaji', ['Nomor Anggota', 'Nama', 'Ditagih', 'Dipotong'], $rows), 'hasil.xlsx', 'local');

    $import = new MemberCreditPayrollImport;
    Excel::import($import, Storage::disk('local')->path('hasil.xlsx'));
    $this->payroll->importResults($batch, $import->rows, $this->user);

    expect($this->service->outstandingTotal($this->budi->id))->toBe(0.0)
        ->and($this->service->outstandingTotal($this->sari->id))->toBe(180000.0);
});
