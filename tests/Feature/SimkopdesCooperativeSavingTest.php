<?php

use App\Enums\CooperativeType;
use App\Jobs\ProcessSimkopdesOutbox;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\PaymentMethod;
use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingTransaction;
use App\Models\SavingType;
use App\Models\SimkopdesOutbox;
use App\Services\Simkopdes\SimkopdesCooperativeSyncService;
use App\Services\Simkopdes\SimkopdesCrypto;
use App\Services\Simkopdes\SimkopdesHttpClient;
use App\Services\Simkopdes\SimkopdesOutboxService;
use App\Services\Simkopdes\SimkopdesResponseDecoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'simkopdes.enabled' => true,
        'simkopdes.base_url' => 'https://dev.api.merahputih.kop.id',
        'simkopdes.customer_identification_number' => 'CIN-SAVING',
        'simkopdes.secret_key' => '1a2b3c4d5e6f7g8h9i0j1k2l3m4n5o6p',
        'simkopdes.secret_key_iv' => '1234567890abcdef',
        'simkopdes.http.retry_delays_ms' => [0],
        'simkopdes.auth.token_cache_key' => 'test:simkopdes:saving:'.uniqid(),
        'simkopdes.endpoints.technology_provider_member_auth' => '/api/technology-provider-member/auth',
        'simkopdes.endpoints.sync_cooperative_saving' => '/api/technology-provider-member/sync-technology-provider-cooperative-saving',
    ]);
});

function createSavingTransactionFixture(bool $fireModelEvents = false): SavingTransaction
{
    $create = function () {
        $cooperative = Cooperative::create([
            'village_id' => null,
            'nik' => '6300000000220',
            'name' => 'Koperasi Saving',
            'type' => CooperativeType::KDKMP->value,
            'status' => 'active',
        ]);

        $wajib = SavingType::create([
            'cooperative_id' => $cooperative->id,
            'name' => 'Simpanan Wajib',
            'code' => 'WAJIB-SIM',
            'minimum_amount' => 20000,
            'is_active' => true,
        ]);

        $member = Member::create([
            'cooperative_id' => $cooperative->id,
            'nik' => '1611050102890002',
            'full_name' => 'SUTIAR AS',
            'gender' => 'male',
            'address' => 'Alamat',
            'phone' => '6281234567890',
            'membership_status' => 'active',
        ]);

        $account = SavingAccount::create([
            'cooperative_id' => $cooperative->id,
            'member_id' => $member->id,
            'saving_type_id' => $wajib->id,
            'account_number' => 'ACC-WAJIB-1',
            'balance' => 0,
            'total_deposits' => 0,
            'total_withdrawals' => 0,
        ]);

        $obligation = SavingObligation::create([
            'cooperative_id' => $cooperative->id,
            'member_id' => $member->id,
            'saving_type_id' => $wajib->id,
            'period_year' => 2026,
            'period_month' => 1,
            'obligated_amount' => 20000,
            'paid_amount' => 0,
            'remaining_amount' => 20000,
            'status' => 'pending',
        ]);

        $paymentMethod = PaymentMethod::create([
            'cooperative_id' => $cooperative->id,
            'name' => 'Transfer Bank',
            'type' => 'bank_transfer',
            'is_active' => true,
        ]);

        return SavingTransaction::create([
            'cooperative_id' => $cooperative->id,
            'saving_account_id' => $account->id,
            'saving_obligation_id' => $obligation->id,
            'reference_number' => 'SAV-TEST-'.uniqid(),
            'transaction_type' => 'wajib',
            'amount' => 20000,
            'balance_before' => 0,
            'balance_after' => 20000,
            'payment_method_id' => $paymentMethod->id,
            'confirmation_status' => 'confirmed',
            'transaction_date' => '2026-01-20',
        ]);
    };

    return $fireModelEvents
        ? $create()
        : SavingTransaction::withoutEvents($create);
}

it('enqueues cooperative saving outbox for confirmed deposit', function (): void {
    $transaction = createSavingTransactionFixture();

    $outbox = app(SimkopdesOutboxService::class)->enqueueCooperativeSaving($transaction);

    expect($outbox)->not->toBeNull()
        ->and($outbox->endpoint)->toBe('/api/technology-provider-member/sync-technology-provider-cooperative-saving')
        ->and($outbox->payload_json)->toBe([
            'nikop' => '6300000000220',
            'tanggal_pengiriman' => '2026-01-20',
            'pembayaran_simpanan' => [
                [
                    'nik' => '1611050102890002',
                    'periode' => '2026-01',
                    'nominal_pembayaran' => 20000,
                    'type_simpanan' => 'Simpanan Wajib',
                ],
            ],
        ]);
});

it('posts encrypted cooperative saving payload via outbox job', function (): void {
    $crypto = new SimkopdesCrypto(
        (string) config('simkopdes.secret_key'),
        (string) config('simkopdes.secret_key_iv'),
    );

    $capturedCiphertext = null;

    Http::fake(function ($request) use (&$capturedCiphertext) {
        if (str_contains($request->url(), '/auth')) {
            return Http::response(['message' => 'Success', 'token' => 'token-saving'], 200);
        }

        $capturedCiphertext = $request->data()['data'] ?? null;

        return Http::response(['message' => 'Success', 'data' => []], 200);
    });

    $transaction = createSavingTransactionFixture();
    $outbox = app(SimkopdesOutboxService::class)->enqueueCooperativeSaving($transaction);

    expect($outbox)->not->toBeNull();

    $job = new ProcessSimkopdesOutbox($outbox->id);
    $job->handle(
        app(SimkopdesHttpClient::class),
        app(SimkopdesResponseDecoder::class),
        app(SimkopdesCooperativeSyncService::class),
    );

    expect($capturedCiphertext)->toBeString()->not->toBeEmpty();

    $decoded = $crypto->decryptJson((string) $capturedCiphertext);

    expect($decoded['nikop'])->toBe('6300000000220')
        ->and($decoded['pembayaran_simpanan'][0]['type_simpanan'])->toBe('Simpanan Wajib');

    $outbox->refresh();
    expect($outbox->status)->toBe('sent');
});

it('enqueues saving report when transaction is confirmed via observer', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000999',
        'name' => 'Koperasi Observer',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $pokok = SavingType::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Simpanan Pokok',
        'code' => 'POKOK-OBS',
        'minimum_amount' => 100000,
        'is_active' => true,
    ]);

    $member = Member::create([
        'cooperative_id' => $cooperative->id,
        'nik' => '1611050102890001',
        'full_name' => 'Observer Member',
        'gender' => 'male',
        'address' => 'Alamat',
        'phone' => '08111',
        'membership_status' => 'active',
    ]);

    $account = SavingAccount::create([
        'cooperative_id' => $cooperative->id,
        'member_id' => $member->id,
        'saving_type_id' => $pokok->id,
        'account_number' => 'ACC-OBS-1',
        'balance' => 0,
        'total_deposits' => 0,
        'total_withdrawals' => 0,
    ]);

    $paymentMethod = PaymentMethod::create([
        'cooperative_id' => $cooperative->id,
        'name' => 'Tunai',
        'type' => 'cash',
        'is_active' => true,
    ]);

    SavingTransaction::create([
        'cooperative_id' => $cooperative->id,
        'saving_account_id' => $account->id,
        'reference_number' => 'SAV-OBS-001',
        'transaction_type' => 'pokok',
        'amount' => 100000,
        'balance_before' => 0,
        'balance_after' => 100000,
        'payment_method_id' => $paymentMethod->id,
        'confirmation_status' => 'confirmed',
        'transaction_date' => '2026-01-20',
    ]);

    expect(SimkopdesOutbox::query()->count())->toBe(1);

    $outbox = SimkopdesOutbox::query()->first();
    expect($outbox->payload_json['tanggal_pengiriman'])->toBe('2026-01-20')
        ->and($outbox->payload_json['pembayaran_simpanan'][0]['periode'])->toBe('')
        ->and($outbox->payload_json['pembayaran_simpanan'][0]['type_simpanan'])->toBe('Simpanan Pokok');
});
