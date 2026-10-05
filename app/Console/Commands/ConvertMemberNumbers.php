<?php

namespace App\Console\Commands;

use App\Models\Member;
use App\Support\MemberNumberGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ConvertMemberNumbers extends Command
{
    protected $signature = 'members:convert-numbers
                            {--dry-run : Tampilkan rencana tanpa mengubah database}
                            {--reassign : Beri nomor baru untuk anggota yang bentrok atau formatnya tidak dikenali}';

    protected $description = 'Konversi nomor anggota format lama (KMP./KOP. bertitik) ke format 12 digit tanpa mengubah urutan';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $reassign = (bool) $this->option('reassign');

        $members = Member::withTrashed()
            ->whereNotNull('member_number')
            ->orderBy('id')
            ->get(['id', 'cooperative_id', 'member_number', 'join_date', 'deleted_at']);

        $plan = $this->buildPlan($members);

        $this->table(['Kategori', 'Jumlah'], [
            ['Sudah format baru', $plan['unchanged']->count()],
            ['Dikonversi', $plan['converted']->count()],
            ['Bentrok', $plan['conflicts']->count()],
            ['Format tidak dikenali', $plan['unrecognized']->count()],
        ]);

        $this->reportProblems('Bentrok (nomor hasil konversi sudah dipakai anggota lain)', $plan['conflicts']);
        $this->reportProblems('Format tidak dikenali', $plan['unrecognized']);

        $needsReassign = $plan['conflicts']->merge($plan['unrecognized']);

        if ($dryRun) {
            $this->info('[dry-run] Tidak ada perubahan yang disimpan.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($plan, $needsReassign, $reassign): void {
            foreach ($plan['converted'] as $row) {
                Member::withTrashed()->whereKey($row['id'])->update(['member_number' => $row['to']]);
            }

            if (! $reassign) {
                return;
            }

            Member::withTrashed()
                ->whereKey($needsReassign->pluck('id'))
                ->update(['member_number' => null]);

            foreach ($needsReassign as $row) {
                $member = Member::withTrashed()->findOrFail($row['id']);
                $member->member_number = MemberNumberGenerator::generate(
                    $member->cooperative_id,
                    MemberNumberGenerator::parseJoinDate($member->join_date),
                );
                $member->saveQuietly();
            }
        });

        $this->info("Selesai: {$plan['converted']->count()} nomor dikonversi.");

        if ($needsReassign->isNotEmpty()) {
            $reassign
                ? $this->info("{$needsReassign->count()} anggota mendapat nomor baru.")
                : $this->warn("{$needsReassign->count()} anggota belum dikonversi. Jalankan ulang dengan --reassign untuk memberi nomor baru.");
        }

        return self::SUCCESS;
    }

    /**
     * Nomor yang sudah format baru diprioritaskan, lalu urutan id terkecil; sisanya dianggap bentrok.
     *
     * @param  Collection<int, Member>  $members
     * @return array{
     *     unchanged: Collection<int, array{id: int, from: string, to: string}>,
     *     converted: Collection<int, array{id: int, from: string, to: string}>,
     *     conflicts: Collection<int, array{id: int, from: string, to: string|null}>,
     *     unrecognized: Collection<int, array{id: int, from: string, to: string|null}>
     * }
     */
    private function buildPlan(Collection $members): array
    {
        $unchanged = collect();
        $converted = collect();
        $conflicts = collect();
        $unrecognized = collect();
        $takenNumbers = [];

        $candidates = $members
            ->map(fn (Member $member): array => [
                'id' => $member->id,
                'from' => (string) $member->member_number,
                'to' => self::convert((string) $member->member_number),
            ])
            ->sortBy(fn (array $row): string => ($row['from'] === $row['to'] ? '0' : '1').str_pad((string) $row['id'], 12, '0', STR_PAD_LEFT));

        foreach ($candidates as $row) {
            if ($row['to'] === null) {
                $unrecognized->push($row);

                continue;
            }

            if (isset($takenNumbers[$row['to']])) {
                $conflicts->push($row);

                continue;
            }

            $takenNumbers[$row['to']] = true;
            $row['from'] === $row['to'] ? $unchanged->push($row) : $converted->push($row);
        }

        return compact('unchanged', 'converted', 'conflicts', 'unrecognized');
    }

    public static function convert(string $memberNumber): ?string
    {
        if (MemberNumberGenerator::isValid($memberNumber)) {
            return $memberNumber;
        }

        $converted = match (true) {
            (bool) preg_match('/^KMP\.(\d{2})\.(\d{4})\.(\d{2})\.(\d{4})$/', $memberNumber, $matches) => $matches[1].$matches[2].$matches[3].$matches[4],
            (bool) preg_match('/^(?:KMP|KOP)\.(\d{5})\.(\d{2})\.(\d{4})$/', $memberNumber, $matches) => MemberNumberGenerator::NO_VILLAGE_PREFIX.$matches[1].$matches[2].$matches[3],
            default => null,
        };

        return MemberNumberGenerator::isValid($converted) ? $converted : null;
    }

    /**
     * @param  Collection<int, array{id: int, from: string, to: string|null}>  $rows
     */
    private function reportProblems(string $title, Collection $rows): void
    {
        if ($rows->isEmpty()) {
            return;
        }

        $this->warn($title.':');
        $this->table(
            ['Member ID', 'Nomor lama', 'Hasil konversi'],
            $rows->take(50)->map(fn (array $row): array => [$row['id'], $row['from'], $row['to'] ?? '-'])->all(),
        );

        if ($rows->count() > 50) {
            $this->line('  ... dan '.($rows->count() - 50).' lainnya.');
        }
    }
}
