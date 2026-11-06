<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\SimkopdesOutbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Queue::fake();

    config([
        'simkopdes.enabled' => true,
        'simkopdes.base_url' => 'https://dev.api.merahputih.kop.id',
        'simkopdes.customer_identification_number' => 'CIN123',
        'simkopdes.secret_key' => '1a2b3c4d5e6f7g8h9i0j1k2l3m4n5o6p',
        'simkopdes.secret_key_iv' => '1234567890abcdef',
        'simkopdes.http.retry_delays_ms' => [0],
        'simkopdes.auth.token_cache_key' => 'test:simkopdes:partnership-command:token',
    ]);

    $this->pdfPath = storage_path('app/test-partnership-command.pdf');
    file_put_contents($this->pdfPath, '%PDF-1.4 test');

    $this->cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000220',
        'name' => 'Koperasi Uji',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);
});

afterEach(function (): void {
    @unlink($this->pdfPath);
});

function fakePartnershipApi(int $status, array $body): void
{
    Http::fake([
        '*/technology-provider-member/auth' => Http::response(['message' => 'Success', 'token' => 'token-1'], 200),
        '*/institution-partnership-verification' => Http::response($body, $status),
    ]);
}

it('mengisi simkopdes_partnership_verified_at dan mencatat riwayat saat command sukses', function (): void {
    fakePartnershipApi(200, ['message' => 'Success', 'data' => []]);

    $this->artisan('simkopdes:submit-partnership', [
        'nikop' => '6300000000220',
        'partnership_code' => 'P7HL2C9AX',
        'pdf_path' => $this->pdfPath,
    ])->expectsOutputToContain('Submit partnership OK.')->assertSuccessful();

    expect($this->cooperative->refresh()->simkopdes_partnership_verified_at)->not->toBeNull()
        ->and(SimkopdesOutbox::query()->sole()->status)->toBe('sent');
});

it('mencatat riwayat gagal dan tidak menandai terverifikasi saat kode ditolak', function (): void {
    fakePartnershipApi(422, ['message' => 'Invalid partnership code']);

    $this->artisan('simkopdes:submit-partnership', [
        'nikop' => '6300000000220',
        'partnership_code' => 'SALAH',
        'pdf_path' => $this->pdfPath,
    ])->assertFailed();

    expect($this->cooperative->refresh()->simkopdes_partnership_verified_at)->toBeNull();

    $history = SimkopdesOutbox::query()->sole();
    expect($history->status)->toBe('failed')
        ->and($history->last_response_status)->toBe(422);
});

it('gagal dengan pesan jelas bila NIKOP tidak ada di KDMP', function (): void {
    $this->artisan('simkopdes:submit-partnership', [
        'nikop' => '9999999999999',
        'partnership_code' => 'X',
        'pdf_path' => $this->pdfPath,
    ])->expectsOutputToContain('tidak ditemukan di KDMP')->assertFailed();

    expect(SimkopdesOutbox::query()->count())->toBe(0);
});
