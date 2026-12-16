<?php

declare(strict_types=1);

namespace App\Exports\Pimpinan;

use App\Enums\ConditionClassification;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class LaporanRingkasExport implements Export, WithMultipleSheets
{
    /**
     * @param  array<string, mixed>  $report
     */
    public function __construct(
        private readonly array $report,
    ) {}

    public function sheets(): array
    {
        return [
            new LaporanRingkasSheet('Ringkasan', $this->ringkasanRows(), [1, 5, 15]),
            new LaporanRingkasSheet('Monitoring & Tren', $this->monitoringRows(), [1, 6]),
            new LaporanRingkasSheet('Pembinaan', $this->pembinaanRows(), [1]),
            new LaporanRingkasSheet('Penilaian', $this->penilaianRows(), [1]),
            new LaporanRingkasSheet('Kecamatan', $this->kecamatanRows(), [1]),
            new LaporanRingkasSheet('Prioritas', $this->prioritasRows(), [1]),
        ];
    }

    /**
     * @return list<list<scalar|null>>
     */
    private function ringkasanRows(): array
    {
        $filters = $this->report['filters'];
        $profil = $this->report['profil'];
        $conditions = $this->report['conditions'];

        $rows = [
            ['Filter'],
            ['Periode', $filters['period_label']],
            ['Kecamatan', $filters['district_label']],
            ['Mode data', ($filters['data_mode'] ?? 'live') === 'snapshot' ? 'Terkunci (periode)' : 'Data terkini'],
            ['Profil KDKMP'],
            ['Total KDKMP', $profil['total'] ?? 0],
            ['Target', $profil['target'] ?? 274],
            ['Aktif', $profil['active'] ?? 0],
            ['Tidak aktif', $profil['inactive'] ?? 0],
            ['Anggota', $profil['members'] ?? 0],
            ['Pengurus', $profil['pengurus'] ?? 0],
            ['Pengawas', $profil['pengawas'] ?? 0],
            ['Volume usaha', $profil['business_volume'] ?? 0],
            ['Pengurus/pengawas dengan akun', $profil['officials_with_account'] ?? 0],
            ['Pemetaan 4 warna'],
        ];

        foreach (ConditionClassification::cases() as $level) {
            $rows[] = [$level->label(), $conditions['counts'][$level->value] ?? 0];
        }

        $rows[] = ['Rekomendasi belum ditindaklanjuti', $conditions['open_follow_ups'] ?? 0];

        return $rows;
    }

    /**
     * @return list<list<scalar|null>>
     */
    private function monitoringRows(): array
    {
        $monitoring = $this->report['monitoring'];
        $trends = $this->report['trends'];

        $rows = [
            ['Monitoring'],
            ['Sudah dimonitor', $monitoring['done'] ?? 0],
            ['Belum dimonitor', $monitoring['not_reported'] ?? 0],
            ['Persen sudah', round((float) ($monitoring['percent_done'] ?? 0), 1).'%'],
            [''],
            ['Tren vs triwulan sebelumnya', 'Sebelumnya', 'Saat ini', 'Selisih', 'Arah'],
        ];

        if (($trends['available'] ?? false) === true) {
            foreach ($trends['metrics'] as $metric) {
                $rows[] = [
                    $metric['label'],
                    $metric['previous'],
                    $metric['current'],
                    $metric['delta'],
                    match ($metric['direction'] ?? 'flat') {
                        'up' => 'Naik',
                        'down' => 'Turun',
                        default => 'Stabil',
                    },
                ];
            }
        } else {
            $rows[] = ['Status', 'Belum tersedia'];
        }

        return $rows;
    }

    /**
     * @return list<list<scalar|null>>
     */
    private function pembinaanRows(): array
    {
        $pembinaan = $this->report['pembinaan'];

        $rows = [
            ['Pembinaan & tindak lanjut'],
            ['KDKMP dengan temuan', $pembinaan['with_findings'] ?? 0],
            ['Total rekomendasi', $pembinaan['findings_total'] ?? 0],
            ['Belum selesai', $pembinaan['open'] ?? 0],
            ['Menunggu verifikasi', $pembinaan['submitted'] ?? 0],
            ['Selesai', $pembinaan['done'] ?? 0],
            ['Terlambat', $pembinaan['overdue'] ?? 0],
            ['Jatuh tempo ≤ 14 hari', $pembinaan['due_soon'] ?? 0],
            ['Sudah ada bukti', $pembinaan['with_evidence'] ?? 0],
        ];

        foreach ($pembinaan['by_aspect'] ?? [] as $aspect) {
            $rows[] = ['Aspek: '.$aspect['label'], $aspect['count']];
        }

        return $rows;
    }

    /**
     * @return list<list<scalar|null>>
     */
    private function penilaianRows(): array
    {
        $kkpkk = $this->report['kkpkk_mvp'];

        $rows = [
            ['Penilaian 6 indikator kinerja'],
            ['KDKMP dinilai', $kkpkk['assessed_cooperatives'] ?? 0],
            ['Rata-rata skor %', $kkpkk['average_mvp_score'] ?? '-'],
        ];

        foreach ($kkpkk['category_counts'] ?? [] as $category) {
            $rows[] = ['KDKMP kategori '.$category['label'], $category['count']];
        }

        return $rows;
    }

    /**
     * @return list<list<scalar|null>>
     */
    private function kecamatanRows(): array
    {
        $rows = [
            ['Kecamatan', 'Total', 'Prioritas', 'Perlu Pembinaan', 'Cukup', 'Baik'],
        ];

        foreach ($this->report['districts'] as $row) {
            $rows[] = [
                $row['district'],
                $row['total'],
                $row['prioritas'],
                $row['perlu_pembinaan'],
                $row['cukup'],
                $row['baik'],
            ];
        }

        if (count($rows) === 1) {
            $rows[] = ['Belum ada data', 0, 0, 0, 0, 0];
        }

        return $rows;
    }

    /**
     * @return list<list<scalar|null>>
     */
    private function prioritasRows(): array
    {
        $rows = [
            ['Nama KDKMP', 'Kecamatan', 'Klasifikasi', 'Alasan utama'],
        ];

        foreach ($this->report['priorities'] as $row) {
            $rows[] = [
                $row['name'],
                $row['district'],
                $row['classification'],
                implode(' | ', $row['reasons']),
            ];
        }

        if (count($rows) === 1) {
            $rows[] = ['Tidak ada KDKMP prioritas/perlu pembinaan', '-', '-', '-'];
        }

        return $rows;
    }
}
