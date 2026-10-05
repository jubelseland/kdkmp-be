<?php

namespace App\Console\Commands;

use App\Models\Cooperative;
use App\Models\Member;
use App\Support\MemberNumberGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RegenerateMemberNumbers extends Command
{
    protected $signature = 'members:regenerate-numbers
                            {--cooperative= : ID koperasi tertentu}
                            {--dry-run : Tampilkan rencana tanpa mengubah database}';

    protected $description = 'Regenerasi nomor anggota (status active saja) ke format 12 digit numerik';

    public function handle(): int
    {
        $cooperativeId = $this->option('cooperative');
        $dryRun = (bool) $this->option('dry-run');

        $cooperativeQuery = Cooperative::query()->orderBy('id');

        if ($cooperativeId !== null) {
            $cooperativeQuery->whereKey($cooperativeId);
        }

        $cooperatives = $cooperativeQuery->get();

        if ($cooperatives->isEmpty()) {
            $this->warn('Tidak ada koperasi yang diproses.');

            return self::FAILURE;
        }

        $totalUpdated = 0;

        foreach ($cooperatives as $cooperative) {
            $members = Member::query()
                ->where('cooperative_id', $cooperative->id)
                ->where('membership_status', 'active')
                ->orderBy('join_date')
                ->orderBy('id')
                ->get();

            if ($members->isEmpty()) {
                continue;
            }

            $this->line("Koperasi #{$cooperative->id} ({$cooperative->name}): {$members->count()} anggota active");

            if ($dryRun) {
                $sample = $members->first();
                $preview = MemberNumberGenerator::generate(
                    $cooperative->id,
                    MemberNumberGenerator::parseJoinDate($sample?->join_date),
                );
                $this->line("  [dry-run] contoh nomor pertama: {$preview}");
                $totalUpdated += $members->count();

                continue;
            }

            DB::transaction(function () use ($cooperative, $members, &$totalUpdated): void {
                Member::query()
                    ->where('cooperative_id', $cooperative->id)
                    ->where('membership_status', 'active')
                    ->update(['member_number' => null]);

                foreach ($members as $member) {
                    $member->member_number = MemberNumberGenerator::generate(
                        $cooperative->id,
                        MemberNumberGenerator::parseJoinDate($member->join_date),
                    );
                    $member->saveQuietly();
                    $totalUpdated++;
                }
            });
        }

        $suffix = $dryRun ? 'akan diproses (dry-run)' : 'berhasil diperbarui';
        $this->info("Selesai: {$totalUpdated} anggota {$suffix}.");

        return self::SUCCESS;
    }
}
