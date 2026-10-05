<?php

namespace App\Enums;

/**
 * Status tampilan tindak lanjut: open/done tersimpan; overdue dihitung.
 */
enum FollowUpDisplayStatus: string
{
    case Open = 'open';
    case Done = 'done';
    case Overdue = 'overdue';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Belum selesai',
            self::Done => 'Selesai',
            self::Overdue => 'Terlambat',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Done => 'success',
            self::Overdue => 'danger',
        };
    }

    public function meaning(): string
    {
        return match ($this) {
            self::Open => 'Perlu ditindaklanjuti',
            self::Done => 'Sudah ditutup',
            self::Overdue => 'Lewat batas waktu',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Open => 'heroicon-o-clock',
            self::Done => 'heroicon-o-check-circle',
            self::Overdue => 'heroicon-o-exclamation-triangle',
        };
    }

    /**
     * @return array{bg: string, badge: string, value: string, icon: string, bar: string, border: string}
     */
    public function cardTone(): array
    {
        return match ($this) {
            self::Open => [
                'bg' => 'bg-warning-50 dark:bg-warning-400/10',
                'badge' => 'text-warning-700 dark:text-warning-400',
                'value' => 'text-warning-700 dark:text-warning-300',
                'icon' => 'text-warning-600 dark:text-warning-400',
                'bar' => 'bg-warning-500',
                'border' => 'border-warning-100 dark:border-warning-400/20',
            ],
            self::Done => [
                'bg' => 'bg-success-50 dark:bg-success-400/10',
                'badge' => 'text-success-700 dark:text-success-400',
                'value' => 'text-success-700 dark:text-success-300',
                'icon' => 'text-success-600 dark:text-success-400',
                'bar' => 'bg-success-500',
                'border' => 'border-success-100 dark:border-success-400/20',
            ],
            self::Overdue => [
                'bg' => 'bg-danger-50 dark:bg-danger-400/10',
                'badge' => 'text-danger-700 dark:text-danger-400',
                'value' => 'text-danger-700 dark:text-danger-300',
                'icon' => 'text-danger-600 dark:text-danger-400',
                'bar' => 'bg-danger-500',
                'border' => 'border-danger-100 dark:border-danger-400/20',
            ],
        };
    }
}
