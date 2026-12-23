<?php

namespace App\Services\Simkopdes;

use App\Contracts\SimkopdesHttpClientInterface;
use App\Models\Cooperative;
use App\Models\Member;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/**
 * Menarik daftar anggota dari respons sinkron koperasi SIMKOPDES. Hanya menambah anggota yang belum ada
 * (dicocokkan lewat NIK); anggota yang sudah ada, termasuk yang sudah dihapus, tidak disentuh.
 */
class SimkopdesMemberPullService
{
    public function __construct(
        private readonly SimkopdesHttpClientInterface $client,
        private readonly SimkopdesResponseDecoder $decoder,
        private readonly SimkopdesMemberInboundService $inbound,
    ) {}

    /**
     * Daftar ditahan sebentar agar yang disimpan sama dengan yang diringkas di layar konfirmasi.
     *
     * @return array{new: list<array<string, mixed>>, existing: int, invalid: int}
     */
    public function preview(Cooperative $cooperative): array
    {
        $rows = Cache::remember($this->cacheKey($cooperative), now()->addMinutes(5), fn (): array => $this->fetch($cooperative));

        $knownNiks = Member::withTrashed()
            ->where('cooperative_id', $cooperative->id)
            ->pluck('nik')
            ->flip();

        $new = [];
        $existing = 0;
        $invalid = 0;

        foreach ($rows as $row) {
            $nik = trim((string) ($row['nik'] ?? ''));

            if (! preg_match('/^\d{16}$/', $nik) || trim((string) ($row['nama'] ?? '')) === '') {
                $invalid++;
            } elseif ($knownNiks->has($nik)) {
                $existing++;
            } else {
                $new[$nik] = $row;
            }
        }

        return ['new' => array_values($new), 'existing' => $existing, 'invalid' => $invalid];
    }

    /**
     * @return array{created: int, existing: int, invalid: int, failed: int}
     */
    public function import(Cooperative $cooperative): array
    {
        $preview = $this->preview($cooperative);
        $created = 0;
        $failed = 0;

        foreach ($preview['new'] as $row) {
            try {
                $this->inbound->apply([
                    ...$row,
                    'nikop' => (string) $cooperative->nik,
                    'phone' => PhoneNumber::normalize((string) ($row['phone'] ?? '')) ?? ($row['phone'] ?? null),
                ]);
                $created++;
            } catch (Throwable $exception) {
                report($exception);
                $failed++;
            }
        }

        Cache::forget($this->cacheKey($cooperative));

        return ['created' => $created, 'existing' => $preview['existing'], 'invalid' => $preview['invalid'], 'failed' => $failed];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetch(Cooperative $cooperative): array
    {
        $nikop = trim((string) $cooperative->nik);

        if ($nikop === '') {
            throw new RuntimeException('NIKOP koperasi belum diisi.');
        }

        $endpoint = str_replace('{nikop}', $nikop, (string) config('simkopdes.endpoints.sync_cooperative_by_nikop'));
        $crypto = SimkopdesCrypto::fromConfig();
        $response = $this->client->send('GET', $endpoint, [], $crypto);
        $data = $this->decoder->decodeDataField((array) ($response['json'] ?? []), $crypto);

        return array_values(array_filter((array) ($data['anggota'] ?? []), is_array(...)));
    }

    private function cacheKey(Cooperative $cooperative): string
    {
        return "simkopdes:member-pull:{$cooperative->id}";
    }
}
