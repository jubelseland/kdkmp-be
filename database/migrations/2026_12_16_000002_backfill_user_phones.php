<?php

use App\Support\PhoneNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * Mengisi nomor HP akun dari data anggota. Nomor yang dipakai lebih dari satu akun tidak diisikan.
     */
    public function up(): void
    {
        $usersByPhone = [];

        DB::table('members')
            ->join('users', 'users.id', '=', 'members.user_id')
            ->whereNull('members.deleted_at')
            ->whereNull('users.deleted_at')
            ->whereNull('users.phone')
            ->orderBy('members.id')
            ->select('members.user_id', 'members.phone')
            ->each(function (object $row) use (&$usersByPhone): void {
                if ($phone = PhoneNumber::normalize($row->phone)) {
                    $usersByPhone[$phone][$row->user_id] = $row->user_id;
                }
            });

        foreach ($usersByPhone as $phone => $userIds) {
            $phone = (string) $phone;

            if (count($userIds) > 1 || DB::table('users')->where('phone', $phone)->exists()) {
                Log::warning('Nomor HP ganda, tidak diisikan ke akun.', ['user_ids' => array_values($userIds)]);

                continue;
            }

            DB::table('users')->where('id', reset($userIds))->update(['phone' => $phone]);
        }
    }

    public function down(): void {}
};
