<?php

use App\Enums\CooperativeType;
use App\Jobs\ProcessSimkopdesOutbox;
use App\Models\ChartOfAccount;
use App\Models\Cooperative;
use App\Models\JournalEntry;
use App\Models\JournalEntryDetail;
use App\Services\Simkopdes\SimkopdesCooperativeSyncService;
use App\Services\Simkopdes\SimkopdesCrypto;
use App\Services\Simkopdes\SimkopdesHttpClient;
use App\Services\Simkopdes\SimkopdesOutboxService;
use App\Services\Simkopdes\SimkopdesResponseDecoder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'simkopdes.enabled' => true,
        'simkopdes.base_url' => 'https://dev.api.merahputih.kop.id',
        'simkopdes.customer_identification_number' => 'CIN-FIN',
        'simkopdes.secret_key' => '1a2b3c4d5e6f7g8h9i0j1k2l3m4n5o6p',
        'simkopdes.secret_key_iv' => '1234567890abcdef',
        'simkopdes.http.retry_delays_ms' => [0],
        'simkopdes.auth.token_cache_key' => 'test:simkopdes:fin:'.uniqid(),
        'simkopdes.endpoints.technology_provider_member_auth' => '/api/technology-provider-member/auth',
        'simkopdes.endpoints.sync_financial_report' => '/api/technology-provider-member/sync-technology-provider-financial-report',
    ]);

    DB::statement('SET FOREIGN_KEY_CHECKS=0');
});

function createFinancialReportFixture(): Cooperative
{
    $cooperative = Cooperative::create([
        'name' => 'Koperasi Keuangan',
        'slug' => 'koperasi-keuangan-fin',
        'nik' => '6300000000220',
        'village_id' => 1,
        'status' => 'active',
        'type' => CooperativeType::KDKMP->value,
    ]);

    $kas = ChartOfAccount::create([
        'cooperative_id' => null, 'code' => '1101', 'name' => 'Kas', 'account_type' => 'asset',
        'category' => 'Aset Lancar', 'normal_balance' => 'debit', 'cash_flow_category' => 'cash_equivalent',
        'level' => 1, 'order' => 1, 'is_active' => true, 'is_locked' => false,
    ]);

    $pokok = ChartOfAccount::create([
        'cooperative_id' => null, 'code' => '3101', 'name' => 'Simpanan Pokok', 'account_type' => 'equity',
        'category' => 'Ekuitas', 'normal_balance' => 'credit', 'cash_flow_category' => 'financing',
        'level' => 1, 'order' => 2, 'is_active' => true, 'is_locked' => false,
    ]);

    $journal = JournalEntry::create([
        'cooperative_id' => $cooperative->id,
        'journal_date' => '2026-02-10',
        'description' => 'Setoran simpanan pokok',
        'journal_type' => 'general',
        'status' => 'posted',
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $kas->id,
        'debit_amount' => 250000,
        'credit_amount' => 0,
    ]);

    JournalEntryDetail::create([
        'journal_entry_id' => $journal->id,
        'chart_of_account_id' => $pokok->id,
        'debit_amount' => 0,
        'credit_amount' => 250000,
    ]);

    return $cooperative;
}

it('enqueues financial report outbox', function (): void {
    $cooperative = createFinancialReportFixture();

    $outbox = app(SimkopdesOutboxService::class)->enqueueFinancialReport(
        $cooperative,
        Carbon::parse('2026-01-01'),
        Carbon::parse('2026-03-31'),
    );

    expect($outbox)->not->toBeNull()
        ->and($outbox->endpoint)->toBe('/api/technology-provider-member/sync-technology-provider-financial-report')
        ->and($outbox->payload_json['nikop'])->toBe('6300000000220')
        ->and($outbox->payload_json['periode_transaksi_mulai'])->toBe('2026-01-01')
        ->and($outbox->payload_json['laporan_keuangan_sakep']['laporan_posisi_keuangan_sakep'])->toBe([]);

    $bs = collect($outbox->payload_json['laporan_keuangan_kdkmp']['laporan_posisi_keuangan_kdkmp'])->keyBy('account_code');

    expect($bs['1101']['amount'])->toBe(250000)
        ->and($bs['3101']['amount'])->toBe(250000);
});

it('posts encrypted financial report payload via outbox job', function (): void {
    $crypto = new SimkopdesCrypto(
        (string) config('simkopdes.secret_key'),
        (string) config('simkopdes.secret_key_iv'),
    );

    $capturedCiphertext = null;

    Http::fake(function ($request) use (&$capturedCiphertext) {
        if (str_contains($request->url(), '/auth')) {
            return Http::response(['message' => 'Success', 'token' => 'token-fin'], 200);
        }

        $capturedCiphertext = $request->data()['data'] ?? null;

        return Http::response(['message' => 'Success', 'data' => []], 200);
    });

    $cooperative = createFinancialReportFixture();
    $outbox = app(SimkopdesOutboxService::class)->enqueueFinancialReport(
        $cooperative,
        Carbon::parse('2026-01-01'),
        Carbon::parse('2026-03-31'),
    );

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
        ->and($decoded['laporan_keuangan_kdkmp'])->toHaveKey('laporan_posisi_keuangan_kdkmp');

    $outbox->refresh();
    expect($outbox->status)->toBe('sent');
});
