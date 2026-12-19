<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\CooperativeDocument;
use App\Models\CooperativeDocumentType;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\LoanType;
use App\Models\Member;
use App\Models\MemberBankAccount;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\SavingWithdrawal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('s3');

    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'slug' => 'koperasi-report-'.uniqid(),
        'name' => 'Koperasi Report',
        'legal_number' => 'AHU-REPORT-001',
        'established_date' => '2020-01-15',
        'type' => CooperativeType::Umum,
        'status' => 'active',
    ]);

    $this->user = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);

    $this->member = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $this->user->id,
        'full_name' => 'Anggota Report',
        'member_number' => 'M-REPORT-001',
        'membership_status' => 'active',
        'gender' => 'male',
        'phone' => '081234567890',
    ]);

    $this->savingType = SavingType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Simpanan Sukarela',
        'code' => 'SUKARELA-REPORT',
        'minimum_amount' => 0,
        'is_active' => true,
    ]);

    $this->savingAccount = SavingAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_type_id' => $this->savingType->id,
        'account_number' => 'ACC-REPORT-001',
        'balance' => 125000,
        'total_deposits' => 125000,
        'total_withdrawals' => 0,
    ]);

    $this->paymentMethod = PaymentMethod::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Transfer Report',
        'type' => 'bank_transfer',
        'is_active' => true,
        'requires_proof' => false,
    ]);

    $this->savingTransaction = SavingTransaction::create([
        'cooperative_id' => $this->cooperative->id,
        'saving_account_id' => $this->savingAccount->id,
        'payment_method_id' => $this->paymentMethod->id,
        'transaction_type' => 'sukarela',
        'amount' => 25000,
        'balance_before' => 100000,
        'balance_after' => 125000,
        'confirmation_status' => 'confirmed',
        'reference_number' => 'TRX-REPORT-001',
        'description' => 'Setoran sukarela',
        'transaction_date' => '2026-07-19',
        'created_at' => '2026-07-19 10:00:00',
    ]);

    $this->order = Order::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'order_number' => 'ORD-REPORT-001',
        'subtotal' => 65000,
        'discount' => 0,
        'delivery_fee' => 0,
        'admin_fee' => 0,
        'total_amount' => 65000,
        'delivery_type' => 'pickup',
        'status' => 'pending',
        'payment_method_id' => $this->paymentMethod->id,
        'order_date' => '2026-07-20 09:00:00',
        'created_at' => '2026-07-20 09:00:00',
    ]);
});

it('mengunci kontrak ringkasan report', function () {
    $response = $this->actingAs($this->user)->getJson('/api/reports/summary');

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.members.total', 1)
        ->assertJsonPath('data.members.male', 1)
        ->assertJsonPath('data.members.female', 0)
        ->assertJsonPath('data.savings.total', 125000)
        ->assertJsonPath('data.savings.by_type.0.code', 'SUKARELA-REPORT')
        ->assertJsonPath('data.cooperative.name', 'Koperasi Report')
        ->assertJsonPath('data.cooperative.established_date', '2020-01-15')
        ->assertJsonPath('data.ad.file_exists', false)
        ->assertJsonPath('data.art.file_exists', false)
        ->assertJsonStructure([
            'data' => [
                'members' => ['total', 'male', 'female'],
                'savings' => [
                    'total',
                    'by_type' => [['id', 'code', 'name', 'total_balance']],
                ],
                'cooperative' => [
                    'id',
                    'name',
                    'legal_number',
                    'address',
                    'phone',
                    'email',
                    'established_date',
                    'logo',
                ],
                'ad' => ['file_exists', 'file_url', 'file_name'],
                'art' => ['file_exists', 'file_url', 'file_name'],
            ],
        ]);
});

it('mengunci kontrak transaksi report dengan pagination database', function () {
    $response = $this->actingAs($this->user)->getJson('/api/reports/transactions?per_page=1');

    $response->assertSuccessful()
        ->assertJsonPath('success', true)
        ->assertJsonCount(1, 'data.transactions')
        ->assertJsonPath('data.transactions.0.type', 'order')
        ->assertJsonPath('data.transactions.0.type_label', 'Belanja')
        ->assertJsonPath('data.transactions.0.reference_number', 'ORD-REPORT-001')
        ->assertJsonPath('data.transactions.0.transaction_date', '2026-07-20')
        ->assertJsonPath('data.transactions.0.status_label', 'Menunggu Konfirmasi')
        ->assertJsonPath('meta.pagination.current_page', 1)
        ->assertJsonPath('meta.pagination.per_page', 1)
        ->assertJsonPath('meta.pagination.total', 2)
        ->assertJsonPath('meta.pagination.last_page', 2)
        ->assertJsonStructure([
            'data' => [
                'transactions' => [[
                    'id',
                    'type',
                    'type_label',
                    'reference_number',
                    'amount',
                    'description',
                    'status',
                    'status_label',
                    'transaction_date',
                    'created_at',
                ]],
            ],
            'meta' => [
                'pagination' => [
                    'current_page',
                    'last_page',
                    'per_page',
                    'total',
                    'from',
                    'to',
                ],
            ],
            'links' => ['first', 'last', 'prev', 'next'],
        ])
        ->assertJsonMissingPath('pagination')
        ->assertJsonMissingPath('data.pagination');

    expect($response->json('data.transactions.0.created_at'))->toEndWith('Z');
});

it('memfilter transaksi report dan menolak filter tidak valid', function () {
    $this->actingAs($this->user)
        ->getJson('/api/reports/transactions?type=savings&status=confirmed&date_from=2026-07-19&date_to=2026-07-19')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data.transactions')
        ->assertJsonPath('data.transactions.0.type', 'savings')
        ->assertJsonPath('data.transactions.0.description', 'Setoran sukarela')
        ->assertJsonPath('data.transactions.0.transaction_date', '2026-07-19');

    $this->actingAs($this->user)
        ->getJson('/api/reports/transactions?type=unknown')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['type']]);

    $this->actingAs($this->user)
        ->getJson('/api/reports/transactions?date_from=2026-07-20&date_to=2026-07-19')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['errors' => ['date_to']]);
});

it('menyatukan pembayaran pinjaman dan penarikan dalam report', function () {
    $loanType = LoanType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Pinjaman Report',
        'code' => 'LOAN-REPORT',
        'min_amount' => 100000,
        'max_amount' => 10000000,
        'interest_rate' => 2,
        'admin_fee' => 0,
        'provision_fee_type' => 'nominal',
        'provision_fee_value' => 0,
        'other_fee_type' => 'nominal',
        'other_fee_value' => 0,
        'penalty_rate' => 0,
        'required_documents' => [],
        'is_active' => true,
    ]);
    $loan = Loan::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'loan_type_id' => $loanType->id,
        'loan_number' => 'LOAN-REPORT-001',
        'amount' => 1000000,
        'interest_rate' => 2,
        'admin_fee' => 0,
        'provision_fee' => 0,
        'other_fee' => 0,
        'term_months' => 10,
        'total_loan_amount' => 1200000,
        'status' => 'active',
        'application_date' => '2026-06-01',
    ]);
    LoanPayment::create([
        'cooperative_id' => $this->cooperative->id,
        'reference_number' => 'PAY-REPORT-001',
        'loan_id' => $loan->id,
        'payment_method_id' => $this->paymentMethod->id,
        'amount' => 120000,
        'principal_payment' => 100000,
        'interest_payment' => 20000,
        'late_fee_payment' => 0,
        'payment_date' => '2026-07-18',
        'status' => 'confirmed',
    ]);
    $bankAccount = MemberBankAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'bank_name' => 'BRI',
        'account_number' => '1234567890',
        'account_holder_name' => 'Anggota Report',
        'is_active' => true,
        'is_primary' => true,
    ]);
    SavingWithdrawal::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'saving_account_id' => $this->savingAccount->id,
        'member_bank_account_id' => $bankAccount->id,
        'amount' => 10000,
        'reason' => 'Keperluan anggota',
        'status' => 'requested',
        'request_date' => '2026-07-17',
        'bank_reference_number' => 'WD-REPORT-001',
    ]);

    $this->actingAs($this->user)
        ->getJson('/api/reports/transactions?type=loans')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data.transactions')
        ->assertJsonPath('data.transactions.0.type', 'loan_payment')
        ->assertJsonPath('data.transactions.0.description', 'Pembayaran Angsuran - Pinjaman Report');

    $this->actingAs($this->user)
        ->getJson('/api/reports/transactions?type=withdrawals')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data.transactions')
        ->assertJsonPath('data.transactions.0.type', 'withdrawal')
        ->assertJsonPath('data.transactions.0.description', 'Penarikan - Simpanan Sukarela')
        ->assertJsonPath('data.transactions.0.status_label', 'Diajukan');
});

it('tidak menampilkan transaksi anggota lain', function () {
    $otherUser = User::factory()->create([
        'cooperative_id' => $this->cooperative->id,
    ]);
    $otherMember = Member::create([
        'cooperative_id' => $this->cooperative->id,
        'user_id' => $otherUser->id,
        'full_name' => 'Anggota Lain',
        'member_number' => 'M-REPORT-002',
        'membership_status' => 'active',
        'phone' => '081298765432',
    ]);
    $otherAccount = SavingAccount::create([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $otherMember->id,
        'saving_type_id' => $this->savingType->id,
        'account_number' => 'ACC-REPORT-002',
        'balance' => 50000,
        'total_deposits' => 50000,
        'total_withdrawals' => 0,
    ]);
    SavingTransaction::create([
        'cooperative_id' => $this->cooperative->id,
        'saving_account_id' => $otherAccount->id,
        'payment_method_id' => $this->paymentMethod->id,
        'transaction_type' => 'sukarela',
        'amount' => 50000,
        'balance_before' => 0,
        'balance_after' => 50000,
        'confirmation_status' => 'confirmed',
        'reference_number' => 'TRX-REPORT-OTHER',
        'transaction_date' => '2026-07-21',
    ]);

    $this->actingAs($this->user)
        ->getJson('/api/reports/transactions')
        ->assertSuccessful()
        ->assertJsonPath('meta.pagination.total', 2)
        ->assertJsonMissing(['reference_number' => 'TRX-REPORT-OTHER']);
});

/** Unggah berkas AD/ART lewat tabel dokumen koperasi, seperti tab Dokumen di panel. */
function uploadLegalDocument(Cooperative $cooperative, string $code, string $path): void
{
    Storage::disk('s3')->put($path, 'pdf');

    $type = CooperativeDocumentType::query()->firstOrCreate(['code' => $code], ['name' => strtoupper($code)]);

    CooperativeDocument::create([
        'cooperative_id' => $cooperative->id,
        'cooperative_document_type_id' => $type->id,
        'file_path' => $path,
        'uploaded_at' => now(),
    ]);
}

it('membaca AD dan ART dari tab Dokumen', function (string $code) {
    uploadLegalDocument($this->cooperative, $code, "cooperatives/documents/{$code}-baru.pdf");

    $this->actingAs($this->user)->getJson('/api/reports/summary')
        ->assertSuccessful()
        ->assertJsonPath("data.{$code}.file_exists", true)
        ->assertJsonPath("data.{$code}.file_name", "{$code}-baru.pdf");

    $this->actingAs($this->user)->get("/api/reports/download-{$code}")
        ->assertSuccessful()
        ->assertHeader('Content-Type', 'application/pdf');
})->with(['ad', 'art']);

it('mendahulukan tab Dokumen daripada berkas lama pada data koperasi', function () {
    Storage::disk('s3')->put('cooperatives/ad/lama.pdf', 'pdf');
    $this->cooperative->update(['ad_file' => 'cooperatives/ad/lama.pdf']);
    uploadLegalDocument($this->cooperative, 'ad', 'cooperatives/documents/ad-baru.pdf');

    $this->actingAs($this->user)->getJson('/api/reports/summary')
        ->assertJsonPath('data.ad.file_name', 'ad-baru.pdf');
});

it('memakai berkas lama bila dokumen belum diunggah di tab Dokumen', function () {
    Storage::disk('s3')->put('cooperatives/ad/lama.pdf', 'pdf');
    $this->cooperative->update(['ad_file' => 'cooperatives/ad/lama.pdf']);

    $this->actingAs($this->user)->getJson('/api/reports/summary')
        ->assertJsonPath('data.ad.file_exists', true)
        ->assertJsonPath('data.ad.file_name', 'lama.pdf')
        ->assertJsonPath('data.art.file_exists', false);

    $this->actingAs($this->user)->get('/api/reports/download-ad')->assertSuccessful();
});

it('tidak memakai dokumen milik koperasi lain', function () {
    $other = Cooperative::create(['slug' => 'koperasi-lain-'.uniqid(), 'name' => 'Lain', 'type' => CooperativeType::Umum, 'status' => 'active']);
    uploadLegalDocument($other, 'ad', 'cooperatives/documents/ad-lain.pdf');

    $this->actingAs($this->user)->getJson('/api/reports/summary')
        ->assertJsonPath('data.ad.file_exists', false);
});

it('mengembalikan stable code saat dokumen koperasi tidak tersedia', function () {
    $this->actingAs($this->user)
        ->getJson('/api/reports/download-ad')
        ->assertNotFound()
        ->assertJsonPath('code', 'report.ad_unavailable');

    $this->actingAs($this->user)
        ->getJson('/api/reports/download-art')
        ->assertNotFound()
        ->assertJsonPath('code', 'report.art_unavailable');
});

it('menyatukan pencairan pinjaman, transaksi program, dan SHU dalam report', function () {
    $loanType = LoanType::create([
        'cooperative_id' => $this->cooperative->id,
        'name' => 'Pinjaman Cair',
        'code' => 'LOAN-CAIR',
        'min_amount' => 100000,
        'max_amount' => 10000000,
        'interest_rate' => 2,
        'admin_fee' => 0,
        'provision_fee_type' => 'nominal',
        'provision_fee_value' => 0,
        'other_fee_type' => 'nominal',
        'other_fee_value' => 0,
        'penalty_rate' => 0,
        'required_documents' => [],
        'is_active' => true,
    ]);
    $baseLoan = [
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'loan_type_id' => $loanType->id,
        'interest_rate' => 2,
        'admin_fee' => 0,
        'provision_fee' => 0,
        'other_fee' => 0,
        'term_months' => 10,
        'total_loan_amount' => 1200000,
        'amount' => 1000000,
        'application_date' => '2026-06-01',
    ];
    Loan::create($baseLoan + ['loan_number' => 'LOAN-CAIR-001', 'status' => 'active', 'disbursement_date' => '2026-06-10']);
    Loan::create($baseLoan + ['loan_number' => 'LOAN-CAIR-002', 'status' => 'pending']);

    $programTypeId = DB::table('program_types')->insertGetId([
        'code' => 'UMRAH-REPORT',
        'name' => 'Umrah',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $packageId = DB::table('program_packages')->insertGetId([
        'cooperative_id' => $this->cooperative->id,
        'program_type_id' => $programTypeId,
        'name' => 'Umrah Reguler',
        'price' => 30000000,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $accountId = DB::table('program_accounts')->insertGetId([
        'cooperative_id' => $this->cooperative->id,
        'member_id' => $this->member->id,
        'program_package_id' => $packageId,
        'account_number' => 'UMRAH-REPORT-001',
        'target_amount' => 30000000,
        'tenor_months' => 12,
        'monthly_deposit' => 2500000,
        'start_date' => '2026-01-01',
        'end_date' => '2026-12-31',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('program_transactions')->insert([
        'cooperative_id' => $this->cooperative->id,
        'program_account_id' => $accountId,
        'reference_number' => 'PRG-REPORT-001',
        'transaction_type' => 'deposit',
        'amount' => 2500000,
        'balance_before' => 0,
        'balance_after' => 2500000,
        'confirmation_status' => 'confirmed',
        'transaction_date' => '2026-07-01',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $periodId = DB::table('shu_periods')->insertGetId([
        'cooperative_id' => $this->cooperative->id,
        'period_year' => 2025,
        'period_start_date' => '2025-01-01',
        'period_end_date' => '2025-12-31',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('shu_distributions')->insert([
        'cooperative_id' => $this->cooperative->id,
        'shu_period_id' => $periodId,
        'member_id' => $this->member->id,
        'total_amount' => 150000,
        'status' => 'paid',
        'paid_at' => '2026-03-15 10:00:00',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($this->user)
        ->getJson('/api/reports/transactions?type=loans')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data.transactions')
        ->assertJsonPath('data.transactions.0.type', 'loan_disbursement')
        ->assertJsonPath('data.transactions.0.type_label', 'Pencairan Pinjaman')
        ->assertJsonPath('data.transactions.0.reference_number', 'LOAN-CAIR-001')
        ->assertJsonPath('data.transactions.0.transaction_date', '2026-06-10')
        ->assertJsonPath('data.transactions.0.description', 'Pencairan Pinjaman - Pinjaman Cair');

    $this->actingAs($this->user)
        ->getJson('/api/reports/transactions?type=programs')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data.transactions')
        ->assertJsonPath('data.transactions.0.type', 'program')
        ->assertJsonPath('data.transactions.0.type_label', 'Setoran Program')
        ->assertJsonPath('data.transactions.0.description', 'Setoran Program - Umrah Reguler')
        ->assertJsonPath('data.transactions.0.status_label', 'Dikonfirmasi');

    $this->actingAs($this->user)
        ->getJson('/api/reports/transactions?type=shu')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data.transactions')
        ->assertJsonPath('data.transactions.0.type', 'shu')
        ->assertJsonPath('data.transactions.0.amount', 150000)
        ->assertJsonPath('data.transactions.0.transaction_date', '2026-03-15')
        ->assertJsonPath('data.transactions.0.description', 'Pembagian SHU Tahun 2025')
        ->assertJsonPath('data.transactions.0.status_label', 'Dibayarkan');

    $this->actingAs($this->user)
        ->getJson('/api/reports/transactions')
        ->assertSuccessful()
        ->assertJsonPath('meta.pagination.total', 5);
});
