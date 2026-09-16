<?php

namespace App\Enums;

/**
 * Status tersimpan untuk tindak lanjut rekomendasi BA LHP.
 * "overdue" dihitung (open + lewat follow_up_due_at), tidak disimpan.
 */
enum FollowUpStatus: string
{
    case Open = 'open';
    case Done = 'done';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Belum selesai',
            self::Done => 'Selesai',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Done => 'success',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $status): array => [$status->value => $status->label()])
            ->all();
    }
}
