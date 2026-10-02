<?php

namespace App\Models;

use App\Enums\Quarter;
use App\Enums\ReportingPeriodStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master triwulan (Fase 0) — dasar semua fitur "per periode" di portal pimpinan
 * (input monitoring, snapshot, skor KKPKK). Lihat docs/product/portal-pimpinan.md.
 */
class ReportingPeriod extends Model
{
    protected $fillable = [
        'year',
        'quarter',
        'start_date',
        'end_date',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'quarter' => Quarter::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'status' => ReportingPeriodStatus::class,
        ];
    }

    public function label(): string
    {
        return $this->quarter->label().' '.$this->year;
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(CooperativePeriodSnapshot::class);
    }

    public function isOpen(): bool
    {
        return $this->status === ReportingPeriodStatus::Open;
    }

    public function isLocked(): bool
    {
        return $this->status === ReportingPeriodStatus::Locked;
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', ReportingPeriodStatus::Open->value);
    }

    public function scopeLocked(Builder $query): Builder
    {
        return $query->where('status', ReportingPeriodStatus::Locked->value);
    }

    /**
     * Periode yang mencakup tanggal hari ini, kalau ada.
     */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query
            ->whereDate('start_date', '<=', now())
            ->whereDate('end_date', '>=', now());
    }

    /**
     * Default filter dashboard: periode berjalan, atau triwulan terbuka terbaru.
     */
    public static function resolveDefault(): ?self
    {
        return static::query()->current()->orderByDesc('year')->orderByDesc('quarter')->first()
            ?? static::query()->open()->orderByDesc('year')->orderByDesc('quarter')->first();
    }

    /**
     * Triwulan sebelumnya secara kronologis (tahun + kuartal).
     */
    public function previous(): ?self
    {
        return static::query()
            ->where(function (Builder $query): void {
                $query
                    ->where('year', '<', $this->year)
                    ->orWhere(function (Builder $sameYear): void {
                        $sameYear
                            ->where('year', $this->year)
                            ->where('quarter', '<', $this->quarter->value);
                    });
            })
            ->orderByDesc('year')
            ->orderByDesc('quarter')
            ->first();
    }

    /**
     * Opsi select filter (id => label), terbaru dulu.
     *
     * @return array<int, string>
     */
    public static function optionsForSelect(): array
    {
        return static::query()
            ->orderByDesc('year')
            ->orderByDesc('quarter')
            ->get()
            ->mapWithKeys(fn (self $period): array => [$period->id => $period->label()])
            ->all();
    }
}
