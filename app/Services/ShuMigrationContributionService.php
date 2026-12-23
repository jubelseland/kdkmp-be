<?php

namespace App\Services;

use App\Models\Member;
use App\Models\ShuMigrationContribution;
use App\Models\ShuPeriod;
use Illuminate\Support\Facades\DB;

/**
 * Impor jasa usaha per anggota dari pembukuan lama koperasi yang baru migrasi. Tidak membuat transaksi maupun
 * jurnal; angkanya hanya menambah dasar pembagian Jasa Usaha SHU tahun tersebut.
 */
class ShuMigrationContributionService
{
    /** Kolom templat => kolom tabel. */
    public const COLUMNS = [
        'total_belanja' => 'trade_amount',
        'jasa_pinjaman' => 'loan_interest_amount',
    ];

    public function isLocked(ShuPeriod $period): bool
    {
        return ! in_array($period->status, ['draft', 'calculated'], true);
    }

    /**
     * Baca seluruh baris; baris yang salah dilewati. Baris berisi angka menggantikan data anggota itu,
     * angka nol menghapusnya, dan baris kosong tidak mengubah apa pun.
     *
     * @param  iterable<int, array<string, mixed>>  $rows
     * @return array{members: int, trade: float, loan_interest: float, errors: list<string>, rows: list<array<string, mixed>>}
     *
     * @throws \Exception
     */
    public function import(ShuPeriod $period, iterable $rows, bool $dryRun = false): array
    {
        if ($this->isLocked($period)) {
            throw new \Exception("SHU tahun {$period->period_year} sudah dibagikan; jasa usaha tidak bisa diubah.");
        }

        $result = ['members' => 0, 'trade' => 0.0, 'loan_interest' => 0.0, 'errors' => [], 'rows' => []];
        $seen = [];

        DB::transaction(function () use ($period, $rows, $dryRun, &$result, &$seen): void {
            foreach ($rows as $index => $row) {
                try {
                    $amounts = $this->amounts($row);

                    if ($amounts === null) {
                        continue;
                    }

                    $member = $this->findMember($period->cooperative_id, $row);

                    if (isset($seen[$member->id])) {
                        throw new \Exception("Anggota {$member->full_name} muncul lebih dari sekali.");
                    }

                    $seen[$member->id] = true;
                } catch (\Exception $exception) {
                    $result['errors'][] = 'Baris '.($index + 2).': '.$exception->getMessage();

                    continue;
                }

                $isEmpty = array_sum($amounts) == 0;
                $result['members'] += $isEmpty ? 0 : 1;
                $result['trade'] += $amounts['trade_amount'];
                $result['loan_interest'] += $amounts['loan_interest_amount'];

                $key = ['member_id' => $member->id, 'period_year' => $period->period_year];
                $old = ShuMigrationContribution::query()->where($key)->first();

                // Angka nol untuk anggota yang belum punya data tidak mengubah apa pun.
                if ($old || ! $isEmpty) {
                    $result['rows'][] = [
                        'name' => $member->full_name,
                        'number' => $member->member_number,
                        'trade' => $amounts['trade_amount'],
                        'loan_interest' => $amounts['loan_interest_amount'],
                        'old_trade' => (float) $old?->trade_amount,
                        'old_loan_interest' => (float) $old?->loan_interest_amount,
                        'status' => $this->status($old, $amounts, $isEmpty),
                    ];
                }

                if ($dryRun) {
                    continue;
                }

                if ($isEmpty) {
                    ShuMigrationContribution::query()->where($key)->delete();

                    continue;
                }

                ShuMigrationContribution::query()->updateOrCreate($key, ['cooperative_id' => $period->cooperative_id, ...$amounts]);
            }
        });

        return $result;
    }

    /**
     * @param  array{trade_amount: float, loan_interest_amount: float}  $amounts
     */
    protected function status(?ShuMigrationContribution $old, array $amounts, bool $isEmpty): string
    {
        return match (true) {
            $old === null => 'new',
            $isEmpty => 'delete',
            (float) $old->trade_amount === $amounts['trade_amount'] && (float) $old->loan_interest_amount === $amounts['loan_interest_amount'] => 'same',
            default => 'replace',
        };
    }

    /**
     * Pendapatan dari anggota menurut laporan laba rugi, sebagai pembanding angka impor.
     *
     * @return array{trade: float, loan_interest: float}
     */
    public function bookedMemberRevenue(ShuPeriod $period): array
    {
        $income = app(FinancialReportService::class)->getIncomeStatement(
            $period->cooperative_id,
            $period->period_start_date,
            $period->period_end_date
        );

        $sum = fn (array $units): float => (float) collect($units)->sum(fn (string $unit): float => (float) collect($income['revenues'][$unit] ?? [])->sum('amount'));

        return [
            'trade' => max(0.0, $sum(['Gerai Sembako', 'Hasil Pertanian']) - (float) ($income['member_summary']['non_member'] ?? 0)),
            'loan_interest' => $sum(['Unit Simpan Pinjam']),
        ];
    }

    /**
     * Null bila kedua kolom kosong.
     *
     * @param  array<string, mixed>  $row
     * @return array{trade_amount: float, loan_interest_amount: float}|null
     *
     * @throws \Exception
     */
    protected function amounts(array $row): ?array
    {
        $amounts = [];
        $filled = false;

        foreach (self::COLUMNS as $column => $attribute) {
            $value = trim((string) ($row[$column] ?? ''));

            if ($value !== '') {
                if (! is_numeric($value) || (float) $value < 0) {
                    throw new \Exception("Kolom {$column} harus berupa angka tanpa titik ribuan dan tidak boleh negatif.");
                }

                $filled = true;
            }

            $amounts[$attribute] = round((float) $value, 2);
        }

        return $filled ? $amounts : null;
    }

    /**
     * @param  array<string, mixed>  $row
     *
     * @throws \Exception
     */
    protected function findMember(int $cooperativeId, array $row): Member
    {
        $number = trim((string) ($row['no_anggota'] ?? ''));
        $nik = trim((string) ($row['nik'] ?? ''));

        if ($number === '' && $nik === '') {
            throw new \Exception('Isi no_anggota atau nik.');
        }

        $member = Member::query()
            ->where('cooperative_id', $cooperativeId)
            ->when($number !== '', fn ($query) => $query->where('member_number', $number), fn ($query) => $query->where('nik', $nik))
            ->first();

        if (! $member) {
            throw new \Exception('Anggota dengan '.($number !== '' ? "nomor {$number}" : "NIK {$nik}").' tidak ditemukan di koperasi ini.');
        }

        return $member;
    }
}
