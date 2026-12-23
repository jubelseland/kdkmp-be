<?php

namespace App\Console\Commands;

use App\Models\Member;
use App\Support\PhoneNumber;
use Illuminate\Console\Command;

class SyncMemberPhones extends Command
{
    protected $signature = 'members:sync-phones {--apply : Simpan perubahan; tanpa ini hanya menampilkan jumlahnya}';

    protected $description = 'Samakan nomor HP data anggota dengan nomor login akunnya';

    public function handle(): int
    {
        $different = [];
        $formatOnly = 0;

        Member::withoutGlobalScopes()
            ->whereNotNull('user_id')
            ->with('user')
            ->chunkById(200, function ($members) use (&$different, &$formatOnly): void {
                foreach ($members as $member) {
                    $phone = $member->user?->phone;

                    if (! $phone || $member->phone === $phone) {
                        continue;
                    }

                    if (PhoneNumber::normalize($member->phone) === $phone) {
                        $formatOnly++;
                    } else {
                        $different[] = [$member->id, $member->cooperative_id, $member->phone, $phone];
                    }

                    if ($this->option('apply')) {
                        $member->update(['phone' => $phone]);
                    }
                }
            });

        if ($different !== []) {
            $this->table(['ID anggota', 'ID koperasi', 'Nomor anggota', 'Nomor login'], $different);
        }

        $this->info(count($different).' nomor berbeda, '.$formatOnly.' hanya beda format.');
        $this->info($this->option('apply')
            ? 'Semuanya sudah disamakan dengan nomor login.'
            : 'Belum ada yang diubah. Jalankan dengan --apply untuk menyamakan.');

        return self::SUCCESS;
    }
}
