<?php

use App\Enums\Education;
use App\Enums\Occupation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * Ubah pekerjaan dan pendidikan yang tersimpan sebagai label atau teks bebas menjadi kode.
     * Nilai yang tidak bisa dicocokkan dibiarkan apa adanya dan dicatat di log.
     */
    public function up(): void
    {
        foreach (['occupation' => Occupation::class, 'education' => Education::class] as $column => $options) {
            $unknown = [];

            // Per baris, bukan per nilai unik: di MySQL "S1" dan "s1" dianggap sama oleh DISTINCT.
            DB::table('members')
                ->select(['id', $column])
                ->whereNotNull($column)
                ->where($column, '!=', '')
                ->chunkById(500, function ($members) use ($column, $options, &$unknown): void {
                    foreach ($members as $member) {
                        $value = $member->{$column};
                        $code = $options::fromInput($value)?->value;

                        if ($code === null) {
                            $unknown[$value] = $value;
                        } elseif ($code !== $value) {
                            DB::table('members')->where('id', $member->id)->update([$column => $code]);
                        }
                    }
                });

            if ($unknown !== []) {
                Log::warning("Nilai {$column} anggota tidak dikenal, tidak diubah.", ['values' => $unknown]);

                echo "  Nilai {$column} tidak dikenal (tidak diubah): ".implode(', ', $unknown).PHP_EOL;
            }
        }
    }

    /**
     * Teks asli tidak disimpan, jadi perubahan ini tidak bisa dibalik.
     */
    public function down(): void {}
};
