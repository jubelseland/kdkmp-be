<?php

namespace App\Services\CooperativeReset;

use App\Data\CooperativeResetExport;
use App\Models\Cooperative;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Menghapus permanen data operasional satu koperasi sesuai urutan CooperativeResetPlan.
 *
 * Penghapusan lewat query builder, jadi observer model (notifikasi, jurnal, SIMKOPDES) tidak berjalan.
 */
class CooperativeResetService
{
    private const LOCK_SECONDS = 900;

    public function __construct(
        private CooperativeResetPreviewService $previewService,
        private CooperativeResetExportService $exportService,
        private CooperativeResetFileService $fileService,
    ) {}

    /**
     * @throws RuntimeException jika reset ditolak atau dibatalkan; tidak ada data yang berubah
     */
    public function reset(Cooperative $cooperative, User $actor): CooperativeResetExport
    {
        $lock = Cache::lock("cooperative-reset:{$cooperative->id}", self::LOCK_SECONDS);

        if (! $lock->get()) {
            throw new RuntimeException('Reset untuk koperasi ini sedang berjalan.');
        }

        try {
            $files = [];
            $export = DB::transaction(function () use ($cooperative, $actor, &$files): CooperativeResetExport {
                return $this->exportAndDelete($cooperative, $actor, $files);
            });

            // Berkas dihapus hanya setelah database pasti berhasil.
            $purged = $this->fileService->purge($files);

            return new CooperativeResetExport($export->disk, $export->path, $export->rows, $purged['deleted'], $purged['failed']);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  list<string>  $files  diisi path berkas yang sudah disalin
     */
    private function exportAndDelete(Cooperative $cooperative, User $actor, array &$files): CooperativeResetExport
    {
        $preview = $this->previewService->preview($cooperative);

        if (! $preview->isAllowed()) {
            throw new RuntimeException(implode(' ', $preview->blockers));
        }

        $export = $this->exportService->export($cooperative);

        $plan = new CooperativeResetPlan($cooperative);
        // Harus dihitung sebelum ada yang dihapus: jejak petugas ikut hilang bersama datanya.
        $plan->memberOnlyUserIds();

        $files = $this->fileService->preserve($plan, $export->disk, Str::beforeLast($export->path, '.zip').'-files');

        $this->detachKeptAddresses($cooperative, $plan);
        $this->detachSelfReferences($cooperative);

        foreach ($plan->steps() as $table => $step) {
            $deleted = $step['query']()->delete();

            if ($this->exportService->includes($table) && $deleted > ($export->rows[$table] ?? 0)) {
                throw new RuntimeException("Data {$table} bertambah saat reset berjalan. Reset dibatalkan, silakan ulangi.");
            }
        }

        activity()
            ->performedOn($cooperative)
            ->causedBy($actor)
            ->withProperties(['export_disk' => $export->disk, 'export_path' => $export->path, 'rows' => $export->rows])
            ->log('Reset data koperasi');

        return $export;
    }

    /**
     * Baris yang merujuk tabelnya sendiri dengan RESTRICT membuat DELETE sekaligus ditolak database.
     */
    private function detachSelfReferences(Cooperative $cooperative): void
    {
        foreach (['consignment_entries' => 'reversal_of_id', 'pos_transactions' => 'replaces_transaction_id'] as $table => $column) {
            DB::table($table)
                ->where('cooperative_id', $cooperative->id)
                ->whereNotNull($column)
                ->update([$column => null]);
        }
    }

    /**
     * Alamat milik akun yang dipertahankan dilepas dari anggota agar tidak ikut terhapus oleh database.
     */
    private function detachKeptAddresses(Cooperative $cooperative, CooperativeResetPlan $plan): void
    {
        DB::table('member_addresses')
            ->whereIn('member_id', DB::table('members')->where('cooperative_id', $cooperative->id)->select('id'))
            ->whereNotNull('user_id')
            ->where(fn (Builder $query) => $query->whereIntegerNotInRaw('user_id', $plan->memberOnlyUserIds()))
            ->update(['member_id' => null]);
    }
}
