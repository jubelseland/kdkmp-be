<?php

namespace App\Filament\Resources\MemberReceivables\Widgets;

use App\Models\MemberReceivable;
use App\Models\MemberReceivablePayment;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

/** Ringkasan piutang anggota: siapa berutang, berapa, dan berapa yang sudah lewat jatuh tempo. */
class MemberReceivableOverview extends StatsOverviewWidget
{
    use HasSkeletonPlaceholder;

    /** Tanpa polling: angka diperbarui saat halaman dibuka ulang, agar tidak membebani server. */
    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $cooperativeId = Filament::getTenant()?->getKey();
        $open = MemberReceivable::query()->where('cooperative_id', $cooperativeId)->open();
        $rupiah = fn (float $amount): string => 'Rp '.number_format($amount, 0, ',', '.');

        $pendingTransfers = MemberReceivablePayment::query()
            ->where('cooperative_id', $cooperativeId)
            ->where('status', MemberReceivablePayment::STATUS_PENDING)
            ->count();

        return [
            Stat::make('Total piutang', $rupiah((float) (clone $open)->sum('outstanding_amount')))
                ->description((clone $open)->distinct('member_id')->count('member_id').' anggota berutang'),
            Stat::make('Menunggak', $rupiah((float) (clone $open)->whereDateBefore('due_date', today())->sum('outstanding_amount')))
                ->description((clone $open)->whereDateBefore('due_date', today())->distinct('member_id')->count('member_id').' anggota lewat jatuh tempo')
                ->color('danger'),
            Stat::make('Transfer menunggu konfirmasi', (string) $pendingTransfers)
                ->color($pendingTransfers > 0 ? 'warning' : 'gray'),
        ];
    }
}
