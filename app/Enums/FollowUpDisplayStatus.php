<?php

namespace App\Enums;

/**
 * Status tampilan tindak lanjut: open/done tersimpan; overdue dihitung.
 */
enum FollowUpDisplayStatus: string
{
    case Open = 'open';
    case Submitted = 'submitted';
    case Done = 'done';
    case Overdue = 'overdue';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Belum selesai',
            self::Submitted => 'Menunggu verifikasi',
            self::Done => 'Selesai',
            self::Overdue => 'Terlambat',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Submitted => 'info',
            self::Done => 'success',
            self::Overdue => 'danger',
        };
    }

    public function meaning(): string
    {
        return match ($this) {
            self::Open => 'Perlu ditindaklanjuti',
            self::Submitted => 'Bukti koperasi masuk',
            self::Done => 'Sudah ditutup',
            self::Overdue => 'Lewat batas waktu',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Open => 'heroicon-o-clock',
            self::Submitted => 'heroicon-o-inbox-arrow-down',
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
            self::Submitted => [
                'bg' => 'bg-info-50 dark:bg-info-400/10',
                'badge' => 'text-info-700 dark:text-info-400',
                'value' => 'text-info-700 dark:text-info-300',
                'icon' => 'text-info-600 dark:text-info-400',
                'bar' => 'bg-info-500',
                'border' => 'border-info-100 dark:border-info-400/20',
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
