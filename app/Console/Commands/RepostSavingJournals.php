<?php

namespace App\Console\Commands;

use App\Models\JournalEntry;
use App\Models\SavingTransaction;
use App\Services\AutoJournalService;
use Illuminate\Console\Command;

class RepostSavingJournals extends Command
{
    protected $signature = 'journal:repost-savings
        {--cooperative= : Batasi ke satu ID koperasi}
        {--apply : Buat jurnalnya; tanpa opsi ini hanya menampilkan daftar}';

    protected $description = 'Cari transaksi simpanan terkonfirmasi yang belum punya jurnal, lalu buat ulang jurnalnya';

    public function handle(): int
    {
        $missing = SavingTransaction::query()
            ->where('confirmation_status', 'confirmed')
            // Jurnal jasa simpanan menempel pada proses bulanannya, bukan pada transaksi.
            ->where('transaction_type', '!=', 'jasa')
            ->when($this->option('cooperative'), fn ($query, $id) => $query->where('cooperative_id', $id))
            // Jurnal yang sudah dihapus dianggap sengaja, jadi tidak dibuat lagi.
            ->whereNotIn('id', JournalEntry::withTrashed()
                ->where('reference_type', SavingTransaction::class)
                ->whereNotNull('reference_id')
                ->select('reference_id'))
            ->orderBy('id')
            ->get();

        if ($missing->isEmpty()) {
            $this->info('Semua transaksi simpanan terkonfirmasi sudah punya jurnal.');

            return self::SUCCESS;
        }

        $failed = 0;

        foreach ($missing as $transaction) {
            $this->line("{$transaction->reference_number} | koperasi {$transaction->cooperative_id} | {$transaction->transaction_type} | {$transaction->amount}");

            if ($this->option('apply') && AutoJournalService::createFromSavingTransaction($transaction) === null) {
                $this->error("Gagal membuat jurnal {$transaction->reference_number}, lihat log.");
                $failed++;
            }
        }

        if (! $this->option('apply')) {
            $this->warn("{$missing->count()} transaksi belum punya jurnal. Jalankan lagi dengan --apply untuk membuatnya.");

            return self::SUCCESS;
        }

        $this->info(($missing->count() - $failed).' jurnal dibuat, '.$failed.' gagal.');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
