<?php

use App\Enums\CooperativeType;
use App\Jobs\ProcessSimkopdesOutbox;
use App\Models\Cooperative;
use App\Models\CooperativeBusinessActivity;
use App\Models\CooperativeOfficial;
use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\SimkopdesOutbox;
use App\Models\Village;
use App\Services\Simkopdes\SimkopdesCooperativeSyncService;
use App\Services\Simkopdes\SimkopdesCrypto;
use App\Services\Simkopdes\SimkopdesHttpClient;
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
        'simkopdes.endpoints.sync_cooperative_by_nikop' => '/api/technology-provider-member/sync-cooperative/by-nik/{nikop}',
        'simkopdes.auto_sync_on_cooperative_save' => false,
    ]);
});

it('maps decrypted simkopdes payload to cooperative attributes', function (): void {
    $province = Province::create(['code' => '36', 'name' => 'Banten']);
    $regency = Regency::create(['code' => '36', 'name' => 'Tangerang', 'province_id' => $province->id]);
    $district = District::create(['code' => '3601', 'name' => 'Kecamatan', 'regency_id' => $regency->id]);
    $village = Village::create(['code' => '360101', 'name' => 'Kelurahan', 'district_id' => $district->id]);

    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000220',
        'name' => 'Nama Lama',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $payload = [
        'koperasi' => [
            'nomor_sk' => 'AHU-TEST-2025',
            'nik' => '6300000000220',
            'nama_koperasi' => 'Koperasi Dari SIMKOPDES',
        ],
        'kedudukan' => [
            'kelurahan' => $village->code,
            'alamat' => 'Jl. Contoh No. 1',
            'rt' => '004',
            'rw' => '001',
            'kode_pos' => '70247',
        ],
        'pengawas_pengurus' => [
            [
                'nik' => '3201010101890001',
                'nama' => 'Ketua Koperasi',
                'status' => 'PENGURUS',
                'jabatan' => 'KETUA',
                'jenis_kelamin' => 'LAKI-LAKI',
            ],
        ],
        'aktivitas_usaha' => [
            [
                'kode' => '64142',
                'judul' => 'Unit Simpan Pinjam Koperasi Primer',
                'jenis_usaha' => 'Utama',
            ],
        ],
    ];

    app(SimkopdesCooperativeSyncService::class)->apply($cooperative, $payload);

    $cooperative->refresh();
    $cooperative->load('officials', 'businessActivities');

    expect($cooperative->legal_number)->toBe('AHU-TEST-2025')
        ->and($cooperative->name)->toBe('Koperasi Dari SIMKOPDES')
        ->and($cooperative->address)->toBe('Jl. Contoh No. 1')
        ->and($cooperative->rt)->toBe('004')
        ->and($cooperative->rw)->toBe('001')
        ->and($cooperative->postal_code)->toBe('70247')
        ->and($cooperative->village_id)->toBe($village->id)
        ->and($cooperative->officials)->toHaveCount(1)
        ->and($cooperative->officials->first()->position)->toBe('KETUA')
        ->and($cooperative->businessActivities)->toHaveCount(1)
        ->and($cooperative->businessActivities->first()->kbli_code)->toBe('64142');

    expect(CooperativeOfficial::query()->count())->toBe(1)
        ->and(CooperativeBusinessActivity::query()->count())->toBe(1);
});

it('replaces previously synced officials and business activities on resync', function (): void {
    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000220',
        'name' => 'Koperasi Resync',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $service = app(SimkopdesCooperativeSyncService::class);

    $service->apply($cooperative, [
        'koperasi' => ['nik' => '6300000000220', 'nama_koperasi' => 'Koperasi Resync'],
        'pengawas_pengurus' => [
            ['nik' => '111', 'nama' => 'Lama', 'status' => 'PENGURUS', 'jabatan' => 'KETUA'],
        ],
        'aktivitas_usaha' => [
            ['kode' => '11111', 'judul' => 'Usaha Lama'],
        ],
    ]);

    $service->apply($cooperative, [
        'koperasi' => ['nik' => '6300000000220', 'nama_koperasi' => 'Koperasi Resync'],
        'pengawas_pengurus' => [
            ['nik' => '222', 'nama' => 'Baru', 'status' => 'PENGAWAS', 'jabatan' => 'KETUA'],
        ],
        'aktivitas_usaha' => [
            ['kode' => '22222', 'judul' => 'Usaha Baru'],
        ],
    ]);

    expect(CooperativeOfficial::query()->where('cooperative_id', $cooperative->id)->count())->toBe(1)
        ->and(CooperativeOfficial::query()->where('nik', '222')->exists())->toBeTrue()
        ->and(CooperativeBusinessActivity::query()->where('kbli_code', '22222')->exists())->toBeTrue();
});

it('decrypts sync response and updates cooperative from outbox job', function (): void {
    $crypto = new SimkopdesCrypto(
        (string) config('simkopdes.secret_key'),
        (string) config('simkopdes.secret_key_iv'),
    );

    $payload = [
        'koperasi' => [
            'nomor_sk' => 'AHU-SYNC-2026',
            'nik' => '6300000000999',
            'nama_koperasi' => 'Koperasi Sync Job',
        ],
        'kedudukan' => [
            'alamat' => 'Alamat dari API',
        ],
    ];

    $encryptedData = $crypto->encryptString(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

    Http::fake([
        'dev.api.merahputih.kop.id/api/technology-provider-member/auth' => Http::response([
            'message' => 'Success',
            'token' => 'token-sync',
        ], 200),
        'dev.api.merahputih.kop.id/api/technology-provider-member/sync-cooperative/by-nik/6300000000999' => Http::response([
            'message' => 'Success',
            'data' => $encryptedData,
        ], 200),
    ]);

    $cooperative = Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000999',
        'name' => 'Sebelum Sync',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    $outbox = SimkopdesOutbox::query()->create([
        'endpoint' => '/api/technology-provider-member/sync-cooperative/by-nik/6300000000999',
        'http_method' => 'GET',
        'payload_json' => [],
        'status' => 'pending',
        'related_type' => $cooperative->getMorphClass(),
        'related_id' => $cooperative->id,
        'next_attempt_at' => now(),
    ]);

    $job = new ProcessSimkopdesOutbox($outbox->id);
    $job->handle(
        app(SimkopdesHttpClient::class),
        app(SimkopdesResponseDecoder::class),
        app(SimkopdesCooperativeSyncService::class),
    );

    $outbox->refresh();
    $cooperative->refresh();

    expect($outbox->status)->toBe('sent')
        ->and($outbox->last_response_json['data']['koperasi']['nama_koperasi'])->toBe('Koperasi Sync Job')
        ->and($cooperative->name)->toBe('Koperasi Sync Job')
        ->and($cooperative->legal_number)->toBe('AHU-SYNC-2026')
        ->and($cooperative->address)->toBe('Alamat dari API');
});

it('does not enqueue sync on cooperative save when auto sync is disabled', function (): void {
    Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000111',
        'name' => 'Koperasi Observer',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    expect(SimkopdesOutbox::query()->count())->toBe(0);
});

it('enqueues sync when cooperative save and auto sync is enabled', function (): void {
    config(['simkopdes.auto_sync_on_cooperative_save' => true]);

    Cooperative::create([
        'village_id' => null,
        'nik' => '6300000000111',
        'name' => 'Koperasi Observer',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    expect(SimkopdesOutbox::query()->count())->toBe(1);

    $outbox = SimkopdesOutbox::query()->first();

    expect($outbox->http_method)->toBe('GET')
        ->and($outbox->endpoint)->toContain('6300000000111');
});

it('preserves admin-filled cooperative fields during simkopdes sync', function (): void {
    $province = Province::create(['code' => '99', 'name' => 'Provinsi Test']);
    $regency = Regency::create(['code' => '9901', 'name' => 'Kab Test', 'province_id' => $province->id]);
    $district = District::create(['code' => '990101', 'name' => 'Kec Test', 'regency_id' => $regency->id]);
    $village = Village::create(['code' => '99010101', 'name' => 'Kelurahan Admin', 'district_id' => $district->id]);

    $cooperative = Cooperative::create([
        'village_id' => $village->id,
        'nik' => '6300000000555',
        'name' => 'Nama Lokal Admin',
        'address' => 'Alamat lengkap dari admin koperasi',
        'rt' => '001',
        'rw' => '002',
        'postal_code' => '15111',
        'type' => CooperativeType::KDKMP->value,
        'status' => 'active',
    ]);

    app(SimkopdesCooperativeSyncService::class)->apply($cooperative, [
        'koperasi' => [
            'nik' => '6300000000555',
            'nomor_sk' => 'AHU-DARI-PUSAT',
            'nama_koperasi' => 'NAMA RESMI DARI PUSAT',
        ],
        'kedudukan' => [
            'alamat' => 'Alamat singkat pusat',
            'rt' => '099',
            'rw' => '088',
            'kode_pos' => '99999',
            'kelurahan' => '36.03.06.2003',
        ],
    ]);

    $cooperative->refresh();

    expect($cooperative->name)->toBe('NAMA RESMI DARI PUSAT')
        ->and($cooperative->legal_number)->toBe('AHU-DARI-PUSAT')
        ->and($cooperative->address)->toBe('Alamat lengkap dari admin koperasi')
        ->and($cooperative->rt)->toBe('001')
        ->and($cooperative->rw)->toBe('002')
        ->and($cooperative->postal_code)->toBe('15111')
        ->and($cooperative->village_id)->toBe($village->id);
});
