<?php

use App\Models\PaymentGatewayReconciliation;
use App\Models\PaymentGatewaySession;
use App\Services\PaymentGateway\BtnVaReconciliationService;
use App\Services\PaymentGateway\PaymentGatewayProcessor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Schema::disableForeignKeyConstraints();

    if (! is_dir(storage_path('keys'))) {
        mkdir(storage_path('keys'), 0777, true);
    }

    if (! file_exists(storage_path('keys/btn_private_key.pem'))) {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $privateKey);
        file_put_contents(storage_path('keys/btn_private_key.pem'), $privateKey);
    }

    config([
        'services.btn.institution_code' => '6663',
        'services.btn.api_key' => 'test-api-key',
        'services.btn.api_secret' => 'test-api-secret',
        'services.btn.oauth_id' => 'test-oauth-id',
        'services.btn.base_url' => 'https://devapi.btn.co.id/snap/v1',
        'services.btn.private_key_path' => storage_path('keys/btn_private_key.pem'),
        'services.btn.retry_delays_ms' => [0],
    ]);

    $this->day = Carbon::parse('2026-10-04', 'Asia/Jakarta');
});

afterEach(function (): void {
    Schema::enableForeignKeyConstraints();
});

function reconciliationSession(string $vaNumber, string $status, ?Carbon $paidAt, array $attributes = []): PaymentGatewaySession
{
    return PaymentGatewaySession::factory()->create([
        'cooperative_id' => 1,
        'payment_method_id' => 1,
        'member_id' => 1,
        'payable_type' => 'saving_transaction',
        'payable_id' => random_int(1, 999999),
        'external_order_id' => $vaNumber,
        'external_trx_id' => 'TRX'.strtoupper(bin2hex(random_bytes(8))),
        'amount' => 50000,
        'status' => $status,
        'paid_at' => $paidAt,
        ...$attributes,
    ]);
}

/**
 * @param  list<array{va: string, amount: string, paid_at: string}>  $rows  paid_at dalam format BTN (ISO basic, UTC)
 */
function fakeBtnReport(array $rows, int $status = 200, string $responseCode = '2003500'): void
{
    Http::fake([
        '*/access-token/b2b' => Http::response(['accessToken' => 'report-token', 'expiresIn' => 900]),
        '*/transfer-va/report' => Http::response([
            'responseCode' => $responseCode,
            'responseMessage' => $responseCode === '2003500' ? 'Successful' : 'General Error',
            'virtualAccountData' => array_map(fn (array $row): array => [
                'partnerServiceId' => '96663',
                'customerNo' => substr($row['va'], 5),
                'virtualAccountNo' => $row['va'],
                'virtualAccountName' => 'ANGGOTA',
                'trxDateTime' => $row['paid_at'],
                'totalAmount' => ['value' => $row['amount'], 'currency' => 'IDR'],
                'paidBills' => $row['amount'],
            ], $rows),
        ], $status),
    ]);
}

it('menandai cocok saat semua pembayaran ada di laporan BTN', function (): void {
    reconciliationSession('96663272003260111', PaymentGatewaySession::STATUS_PAID, $this->day->copy()->setTime(10, 0, 5));
    fakeBtnReport([['va' => '96663272003260111', 'amount' => '50000.00', 'paid_at' => '20261004T030000Z']]);

    $result = app(BtnVaReconciliationService::class)->reconcile($this->day);

    expect($result->status)->toBe(PaymentGatewayReconciliation::STATUS_MATCHED)
        ->and($result->bank_count)->toBe(1)
        ->and($result->matched_count)->toBe(1)
        ->and($result->discrepancy_count)->toBe(0);
    Http::assertSent(fn ($request): bool => str_contains($request->url(), '/transfer-va/report')
        && $request['startDate'] === '2026-10-04'
        && $request['partnerServiceId'] === '96663');
});

it('mencocokkan VA utama yang dipakai berulang ke waktu bayar terdekat', function (): void {
    $morning = reconciliationSession('96663272003260111', PaymentGatewaySession::STATUS_PAID, $this->day->copy()->setTime(8, 0));
    $evening = reconciliationSession('96663272003260111', PaymentGatewaySession::STATUS_PAID, $this->day->copy()->setTime(19, 0));
    fakeBtnReport([['va' => '96663272003260111', 'amount' => '50000.00', 'paid_at' => '20261004T115900Z']]);

    $result = app(BtnVaReconciliationService::class)->reconcile($this->day);

    expect($result->status)->toBe(PaymentGatewayReconciliation::STATUS_DISCREPANCY)
        ->and($result->matched_count)->toBe(1)
        ->and($result->discrepancies)->toHaveCount(1)
        ->and($result->discrepancies[0]['type'])->toBe(PaymentGatewayReconciliation::ISSUE_MISSING_IN_BANK_REPORT)
        ->and($result->discrepancies[0]['session_id'])->toBe($morning->id)
        ->and($evening->id)->not->toBe($morning->id);
});

it('menganggap cocok pembayaran yang sudah masuk antrean tinjau', function (): void {
    reconciliationSession('96663272003260111', PaymentGatewaySession::STATUS_EXPIRED, null, ['provider_status' => 'paid_after_expiry']);
    fakeBtnReport([['va' => '96663272003260111', 'amount' => '50000.00', 'paid_at' => now()->utc()->format('Ymd\THis\Z')]]);

    $result = app(BtnVaReconciliationService::class)->reconcile(now());

    expect($result->status)->toBe(PaymentGatewayReconciliation::STATUS_MATCHED)
        ->and($result->matched_count)->toBe(1);
});

it('men-settle lewat inquiry saat callback tidak pernah diterima', function (): void {
    $pending = reconciliationSession('96663900123260005', PaymentGatewaySession::STATUS_PENDING, null);
    fakeBtnReport([['va' => '96663900123260005', 'amount' => '50000.00', 'paid_at' => '20261004T030000Z']]);
    $this->mock(PaymentGatewayProcessor::class, function ($mock) use ($pending): void {
        $mock->shouldReceive('inquireAndSettle')
            ->once()
            ->withArgs(fn (PaymentGatewaySession $session): bool => $session->is($pending))
            ->andReturn(['success' => true, 'status' => PaymentGatewaySession::STATUS_PAID, 'session' => $pending]);
    });

    $result = app(BtnVaReconciliationService::class)->reconcile($this->day);

    expect($result->discrepancies)->toHaveCount(1)
        ->and($result->discrepancies[0]['type'])->toBe(PaymentGatewayReconciliation::ISSUE_CALLBACK_MISSING)
        ->and($result->discrepancies[0]['session_id'])->toBe($pending->id)
        ->and($result->discrepancies[0]['resolved'])->toBeTrue();
});

it('menandai pembayaran bank yang tidak punya tagihan di sistem', function (): void {
    fakeBtnReport([['va' => '96663999999999999', 'amount' => '75000.00', 'paid_at' => '20261004T030000Z']]);

    $result = app(BtnVaReconciliationService::class)->reconcile($this->day);

    expect($result->status)->toBe(PaymentGatewayReconciliation::STATUS_DISCREPANCY)
        ->and($result->discrepancies[0]['type'])->toBe(PaymentGatewayReconciliation::ISSUE_UNMATCHED_BANK_PAYMENT)
        ->and($result->discrepancies[0]['amount'])->toBe('75000.00');
});

it('mencatat gagal dan menimpa hasil sebelumnya saat rekonsiliasi diulang', function (): void {
    Http::fake([
        '*/access-token/b2b' => Http::response(['accessToken' => 'report-token', 'expiresIn' => 900]),
        '*/transfer-va/report' => Http::sequence()
            ->push(['responseCode' => '4003501', 'responseMessage' => 'Invalid Field Format'], 400)
            ->push(['responseCode' => '2003500', 'virtualAccountData' => []]),
    ]);

    $failed = app(BtnVaReconciliationService::class)->reconcile($this->day);

    expect($failed->status)->toBe(PaymentGatewayReconciliation::STATUS_FAILED)
        ->and($failed->error)->not->toBeEmpty();

    app(BtnVaReconciliationService::class)->reconcile($this->day);

    expect(PaymentGatewayReconciliation::query()->count())->toBe(1)
        ->and(PaymentGatewayReconciliation::query()->first()->status)->toBe(PaymentGatewayReconciliation::STATUS_MATCHED);
});

it('command merekonsiliasi tanggal yang diminta dan gagal untuk format tanggal salah', function (): void {
    reconciliationSession('96663272003260111', PaymentGatewaySession::STATUS_PAID, $this->day->copy()->setTime(10, 0));
    fakeBtnReport([['va' => '96663272003260111', 'amount' => '50000.00', 'paid_at' => '20261004T030000Z']]);

    $this->artisan('payments:reconcile-btn-va', ['--date' => '2026-10-04'])
        ->expectsOutputToContain('Semua pembayaran cocok')
        ->assertSuccessful();

    $this->artisan('payments:reconcile-btn-va', ['--date' => '04-10-2026'])->assertFailed();
});
