<?php

use App\Enums\CooperativeType;
use App\Jobs\ProcessSimkopdesOutbox;
use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SimkopdesOutbox;
use App\Models\User;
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
        'simkopdes.customer_identification_number' => 'CIN-TEST',
        'simkopdes.secret_key' => '1a2b3c4d5e6f7g8h9i0j1k2l3m4n5o6p',
        'simkopdes.secret_key_iv' => '1234567890abcdef',
        'simkopdes.http.retry_delays_ms' => [0],
        'simkopdes.auth.token_cache_key' => 'test:simkopdes:token:'.uniqid(),
        'simkopdes.endpoints.technology_provider_member_auth' => '/api/technology-provider-member/auth',
        'simkopdes.endpoints.sync_initial_activation_cooperative_member' => '/api/technology-provider-member/sync-initial-activation-cooperative-member',
        'simkopdes.initial_activation_members.chunk_size' => 2,
        'simkopdes.initial_activation_members.statuses' => ['active'],
    ]);
});

it('counts eligible initial activation members for a cooperative', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000888',
        'name' => 'Koperasi Hitung',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    Member::create([
        'cooperative_id' => $cooperative->id,
        'member_number' => 'M-1',
        'nik' => '3201010101890001',
        'full_name' => 'Anggota Aktif',
        'gender' => 'male',
        'address' => 'Alamat',
        'phone' => '628123',
        'membership_status' => 'active',
    ]);

    Member::create([
        'cooperative_id' => $cooperative->id,
        'member_number' => 'M-2',
        'nik' => '3201010101890002',
        'full_name' => 'Tanpa NIK',
        'gender' => 'male',
        'address' => 'Alamat',
        'phone' => '628124',
        'membership_status' => 'pending',
    ]);

    $service = app(SimkopdesOutboxService::class);

    expect($service->countEligibleInitialActivationMembers($cooperative))->toBe(1)
        ->and($service->initialActivationRequestCount($cooperative))->toBe(1);
});

it('enqueues chunked initial activation outbox items for active members', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000777',
        'name' => 'Koperasi Aktivasi',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    foreach (range(1, 3) as $i) {
        Member::create([
            'cooperative_id' => $cooperative->id,
            'member_number' => "M-{$i}",
            'nik' => '320101010189000'.$i,
            'full_name' => "Anggota {$i}",
            'gender' => 'male',
            'address' => 'Alamat',
            'phone' => '628123456789'.$i,
            'membership_status' => 'active',
        ]);
    }

    Member::create([
        'cooperative_id' => $cooperative->id,
        'member_number' => 'M-PENDING',
        'nik' => '3201010101899999',
        'full_name' => 'Pending',
        'gender' => 'male',
        'address' => 'Alamat',
        'phone' => '628000',
        'membership_status' => 'pending',
    ]);

    $outboxes = app(SimkopdesOutboxService::class)->enqueueInitialActivationMembers($cooperative);

    expect($outboxes)->toHaveCount(2)
        ->and(SimkopdesOutbox::query()->count())->toBe(2);

    $first = $outboxes->first();
    expect($first->http_method)->toBe('POST')
        ->and($first->endpoint)->toBe('/api/technology-provider-member/sync-initial-activation-cooperative-member')
        ->and($first->payload_json['nikop'])->toBe('6300000000777')
        ->and($first->payload_json['anggota'])->toHaveCount(2);

    $second = $outboxes->last();
    expect($second->payload_json['anggota'])->toHaveCount(1);
});

it('posts encrypted initial activation payload via outbox job', function (): void {
    $crypto = new SimkopdesCrypto(
        (string) config('simkopdes.secret_key'),
        (string) config('simkopdes.secret_key_iv'),
    );

    $capturedCiphertext = null;

    Http::fake(function ($request) use (&$capturedCiphertext) {
        if (str_contains($request->url(), '/auth')) {
            return Http::response(['message' => 'Success', 'token' => 'token-activation'], 200);
        }

        $capturedCiphertext = $request->data()['data'] ?? null;

        return Http::response(['message' => 'Success', 'data' => []], 200);
    });

    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000888',
        'name' => 'Koperasi Job',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $user = User::factory()->create(['email' => 'abc@gmail.com']);

    Member::create([
        'cooperative_id' => $cooperative->id,
        'user_id' => $user->id,
        'member_number' => null,
        'nik' => '1611050102890001',
        'full_name' => 'SURYADI',
        'gender' => 'male',
        'address' => 'Alamat',
        'phone' => '6281234567890',
        'membership_status' => 'active',
    ]);

    $outbox = app(SimkopdesOutboxService::class)
        ->enqueueInitialActivationMembers($cooperative)
        ->first();

    expect($outbox)->not->toBeNull();

    $job = new ProcessSimkopdesOutbox($outbox->id);
    $job->handle(
        app(SimkopdesHttpClient::class),
        app(SimkopdesResponseDecoder::class),
        app(SimkopdesCooperativeSyncService::class),
    );

    $outbox->refresh();

    expect($outbox->status)->toBe('sent')
        ->and($capturedCiphertext)->not->toBeNull();

    $decoded = json_decode($crypto->decryptString((string) $capturedCiphertext), true);

    expect($decoded)->toMatchArray([
        'nikop' => '6300000000888',
        'anggota' => [
            [
                'nama' => 'SURYADI',
                'jenis_kelamin' => 'LAKI-LAKI',
                'jabatan' => 'ANGGOTA',
                'posisi' => 'ANGGOTA',
                'niak' => null,
                'nik' => '1611050102890001',
                'phone' => '6281234567890',
                'email' => 'abc@gmail.com',
            ],
        ],
    ]);
});

it('runs sync initial activation command for one nikop', function (): void {
    $this->artisan('simkopdes:sync-initial-activation-members', [
        'nikop' => '6300000000555',
    ])
        ->expectsOutputToContain('No cooperatives found')
        ->assertSuccessful();

    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000555',
        'name' => 'Koperasi CLI',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    Member::create([
        'cooperative_id' => $cooperative->id,
        'member_number' => 'M-1',
        'nik' => '1611050102890010',
        'full_name' => 'CLI Member',
        'gender' => 'male',
        'address' => 'Alamat',
        'phone' => '628111',
        'membership_status' => 'active',
    ]);

    $this->artisan('simkopdes:sync-initial-activation-members', [
        'nikop' => '6300000000555',
    ])
        ->expectsOutputToContain('Queued 1 request(s)')
        ->assertSuccessful();

    expect(SimkopdesOutbox::query()->count())->toBe(1);
});
