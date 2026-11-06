<?php

use App\Enums\CooperativeType;
use App\Models\Cooperative;
use App\Models\SimkopdesOutbox;
use App\Services\Simkopdes\SimkopdesPartnershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('submits institution partnership verification to simkopdes', function (): void {
    Queue::fake();
    config()->set('simkopdes.enabled', true);
    config()->set('simkopdes.base_url', 'https://dev.api.merahputih.kop.id');
    config()->set('simkopdes.customer_identification_number', 'CIN123');
    config()->set('simkopdes.secret_key', '1a2b3c4d5e6f7g8h9i0j1k2l3m4n5o6p');
    config()->set('simkopdes.secret_key_iv', '1234567890abcdef');
    config()->set('simkopdes.http.retry_delays_ms', [0]);
    config()->set('simkopdes.auth.token_cache_key', 'test:simkopdes:partnership:token');
    config()->set('simkopdes.endpoints.technology_provider_member_auth', '/api/technology-provider-member/auth');
    config()->set('simkopdes.endpoints.institution_partnership_verification', '/api/technology-provider-member/cooperative-provider-partnership/institution-partnership-verification');

    $pdfPath = storage_path('app/test-partnership.pdf');
    file_put_contents($pdfPath, '%PDF-1.4 test');

    Http::fake([
        'dev.api.merahputih.kop.id/api/technology-provider-member/auth' => Http::response([
            'message' => 'Success',
            'token' => 'token-1',
        ], 200),
        'dev.api.merahputih.kop.id/api/technology-provider-member/cooperative-provider-partnership/institution-partnership-verification' => Http::response([
            'message' => 'Success',
            'data' => [],
        ], 200),
    ]);

    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000220',
        'name' => 'Koperasi Uji',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $result = app(SimkopdesPartnershipService::class)->submit($cooperative, 'P7HL2C9AX', $pdfPath);

    expect($result['status'])->toBe(200)
        ->and($result['json']['message'])->toBe('Success')
        ->and($cooperative->refresh()->simkopdes_partnership_verified_at)->not->toBeNull();

    $history = SimkopdesOutbox::query()->sole();
    expect($history->status)->toBe('sent')
        ->and($history->isPartnershipAttempt())->toBeTrue()
        ->and($history->last_response_status)->toBe(200)
        ->and($history->related_id)->toBe($cooperative->id)
        ->and($history->payload_json)->toBe(['nikop' => '6300000000220'])
        ->and(json_encode($history->getAttributes()))->not->toContain('P7HL2C9AX');
    Queue::assertNothingPushed();

    Http::assertSent(function (Request $request): bool {
        if (! str_contains($request->url(), 'institution-partnership-verification')) {
            return false;
        }

        $body = (string) $request->body();

        return str_contains($body, 'name="nikop"')
            && str_contains($body, 'name="partnership_code"')
            && str_contains($body, 'name="dokumen_kerjasama"');
    });

    @unlink($pdfPath);
});

it('rejects submit when nikop is empty', function (): void {
    config()->set('simkopdes.enabled', true);

    $cooperative = new Cooperative(['nik' => null, 'name' => 'Tanpa NIKOP']);

    app(SimkopdesPartnershipService::class)->submit($cooperative, 'CODE', __FILE__);
})->throws(RuntimeException::class, 'NIKOP koperasi belum diisi.');

it('throws friendly message when partnership code is rejected by api', function (): void {
    config()->set('simkopdes.enabled', true);
    config()->set('simkopdes.base_url', 'https://dev.api.merahputih.kop.id');
    config()->set('simkopdes.customer_identification_number', 'CIN123');
    config()->set('simkopdes.secret_key', '1a2b3c4d5e6f7g8h9i0j1k2l3m4n5o6p');
    config()->set('simkopdes.secret_key_iv', '1234567890abcdef');
    config()->set('simkopdes.http.retry_delays_ms', [0]);
    config()->set('simkopdes.auth.token_cache_key', 'test:simkopdes:partnership:reject');
    config()->set('simkopdes.endpoints.technology_provider_member_auth', '/api/technology-provider-member/auth');
    config()->set('simkopdes.endpoints.institution_partnership_verification', '/api/technology-provider-member/cooperative-provider-partnership/institution-partnership-verification');

    $pdfPath = storage_path('app/test-partnership-reject.pdf');
    file_put_contents($pdfPath, '%PDF-1.4 test');

    Http::fake([
        'dev.api.merahputih.kop.id/api/technology-provider-member/auth' => Http::response([
            'message' => 'Success',
            'token' => 'token-1',
        ], 200),
        'dev.api.merahputih.kop.id/api/technology-provider-member/cooperative-provider-partnership/institution-partnership-verification' => Http::response([
            'message' => 'Invalid partnership code',
        ], 422),
    ]);

    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000220',
        'name' => 'Koperasi Uji',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    Log::spy();

    try {
        app(SimkopdesPartnershipService::class)->submit($cooperative, 'SALAH', $pdfPath);
        expect(false)->toBeTrue('Expected RuntimeException');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toContain('Kode partnership')
            ->and($exception->getMessage())->not->toContain('HTTP request returned status code')
            ->and($cooperative->refresh()->simkopdes_partnership_verified_at)->toBeNull();

        $history = SimkopdesOutbox::query()->sole();
        expect($history->status)->toBe('failed')
            ->and($history->isPartnershipAttempt())->toBeTrue()
            ->and($history->last_response_status)->toBe(422)
            ->and($history->last_error)->toContain('Kode partnership')
            ->and(json_encode($history->getAttributes()))->not->toContain('SALAH');

        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message, array $context): bool => $message === 'Simkopdes partnership verification failed'
                && $context['http_status'] === 422
                && ! in_array('SALAH', $context, true))
            ->once();
    } finally {
        @unlink($pdfPath);
    }
});
