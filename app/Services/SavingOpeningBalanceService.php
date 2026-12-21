<?php

namespace App\Services;

use App\Models\Cooperative;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingObligation;
use App\Models\SavingType;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Saldo simpanan bawaan koperasi yang sudah berjalan, per tanggal cut-off migrasi. Saldo diisikan langsung ke
 * rekening tanpa transaksi, jurnal, maupun notifikasi: pembukuannya diwakili jurnal Saldo Awal koperasi.
 */
class SavingOpeningBalanceService
{
    /** Kolom templat => kata kunci nama jenis simpanan. */
    public const COLUMNS = [
        'simpanan_pokok' => 'pokok',
        'simpanan_wajib' => 'wajib',
        'simpanan_sukarela' => 'sukarela',
    ];

    /**
     * Tetapkan tanggal cut-off; tidak bisa diganti setelah ada saldo awal yang diimpor.
     *
     * @throws \Exception
     */
    public function setCutoffDate(Cooperative $cooperative, CarbonInterface $date): void
    {
        $current = $cooperative->migration_cutoff_date;

        if ($current && $current->isSameDay($date)) {
            return;
        }

        if ($date->isFuture()) {
            throw new \Exception('Tanggal cut-off tidak boleh di masa depan.');
        }

        if ($current && $this->hasImported($cooperative)) {
            throw new \Exception("Tanggal cut-off sudah ditetapkan {$current->format('d/m/Y')} dan sudah ada saldo yang diimpor.");
        }

        $cooperative->update(['migration_cutoff_date' => $date->toDateString()]);
    }

    public function hasImported(Cooperative $cooperative): bool
    {
        return SavingAccount::query()
            ->where('cooperative_id', $cooperative->id)
            ->whereNotNull('opening_imported_at')
            ->exists();
    }

    /**
     * Impor satu baris (satu anggota). Seluruh kolom dalam baris berhasil atau seluruhnya ditolak.
     *
     * @param  array<string, mixed>  $row
     * @return int jumlah rekening yang diisi
     *
     * @throws \Exception
     */
    public function importRow(Cooperative $cooperative, array $row): int
    {
        $cutoff = $cooperative->migration_cutoff_date;

        if (! $cutoff) {
            throw new \Exception('Tanggal cut-off migrasi belum ditetapkan.');
        }

        $amounts = $this->amounts($row);

        if ($amounts === []) {
            return 0;
        }

        $member = $this->findMember($cooperative, $row);

        return DB::transaction(function () use ($cooperative, $member, $amounts, $cutoff): int {
            foreach ($amounts as $keyword => $amount) {
                $type = SavingType::query()
                    ->where('cooperative_id', $cooperative->id)
                    ->where('is_active', true)
                    ->where('name', 'like', "%{$keyword}%")
                    ->orderBy('id')
                    ->first();

                if (! $type) {
                    throw new \Exception("Jenis simpanan {$keyword} belum dibuat atau tidak aktif.");
                }

                $this->fillAccount($member, $type, $amount, $cutoff);
            }

            return count($amounts);
        });
    }

    /**
     * Total saldo awal per jenis simpanan, untuk dicocokkan dengan jurnal Saldo Awal.
     *
     * @return Collection<int, array{name: string, accounts: int, total: float}>
     */
    public function summary(Cooperative $cooperative): Collection
    {
        return SavingAccount::query()
            ->where('cooperative_id', $cooperative->id)
            ->whereNotNull('opening_imported_at')
            ->selectRaw('saving_type_id, COUNT(*) as accounts, SUM(opening_balance) as total')
            ->groupBy('saving_type_id')
            ->with('savingType:id,name')
            ->get()
            ->map(fn (SavingAccount $row): array => [
                'name' => $row->savingType?->name ?? '-',
                'accounts' => (int) $row->getAttribute('accounts'),
                'total' => (float) $row->getAttribute('total'),
            ]);
    }

    protected function fillAccount(Member $member, SavingType $type, float $amount, CarbonInterface $cutoff): void
    {
        $account = $member->createSavingAccount($type);
        $account = SavingAccount::query()->lockForUpdate()->findOrFail($account->id);

        if ($account->opening_imported_at) {
            throw new \Exception("Saldo awal {$type->name} anggota ini sudah pernah diimpor.");
        }

        $hasEarlierTransaction = $account->savingTransactions()
            ->where('confirmation_status', 'confirmed')
            ->whereDate('transaction_date', '<=', $cutoff->toDateString())
            ->exists();

        if ($hasEarlierTransaction) {
            throw new \Exception("Rekening {$type->name} sudah punya transaksi sampai tanggal cut-off; saldo awal akan tercatat ganda.");
        }

        $account->update([
            'balance' => (float) $account->balance + $amount,
            'total_deposits' => (float) $account->total_deposits + $amount,
            'opening_balance' => $amount,
            'opening_imported_at' => now(),
        ]);

        $this->settleObligation($member, $type, $amount, $cutoff);
    }

    /** Simpanan pokok yang dibawa dari pembukuan lama tidak boleh ditagih ulang. */
    protected function settleObligation(Member $member, SavingType $type, float $amount, CarbonInterface $cutoff): void
    {
        if (stripos($type->name, 'pokok') === false) {
            return;
        }

        $obligation = SavingObligation::query()
            ->where('member_id', $member->id)
            ->where('saving_type_id', $type->id)
            ->where('status', '!=', 'paid')
            ->first();

        if (! $obligation) {
            return;
        }

        $obligation->update(['opening_paid_amount' => min($amount, (float) $obligation->obligated_amount)]);
        $obligation->updatePaidAmount();
        $obligation->refresh();

        if ((float) $obligation->remaining_amount <= 0) {
            $obligation->update(['status' => 'paid', 'paid_off_date' => $cutoff->toDateString()]);
        }
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, float>
     *
     * @throws \Exception
     */
    protected function amounts(array $row): array
    {
        $amounts = [];

        foreach (self::COLUMNS as $column => $keyword) {
            $value = $row[$column] ?? null;

            if ($value === null || trim((string) $value) === '') {
                continue;
            }

            if (! is_numeric($value) || (float) $value < 0) {
                throw new \Exception("Kolom {$column} harus berupa angka tanpa titik ribuan dan tidak boleh negatif.");
            }

            if ((float) $value > 0) {
                $amounts[$keyword] = round((float) $value, 2);
            }
        }

        return $amounts;
    }

    /**
     * @param  array<string, mixed>  $row
     *
     * @throws \Exception
     */
    protected function findMember(Cooperative $cooperative, array $row): Member
    {
        $number = trim((string) ($row['no_anggota'] ?? ''));
        $nik = trim((string) ($row['nik'] ?? ''));

        if ($number === '' && $nik === '') {
            throw new \Exception('Isi no_anggota atau nik.');
        }

        $member = Member::query()
            ->where('cooperative_id', $cooperative->id)
            ->when($number !== '', fn ($query) => $query->where('member_number', $number), fn ($query) => $query->where('nik', $nik))
            ->first();

        if (! $member) {
            throw new \Exception('Anggota dengan '.($number !== '' ? "nomor {$number}" : "NIK {$nik}").' tidak ditemukan di koperasi ini.');
        }

        return $member;
    }
}
