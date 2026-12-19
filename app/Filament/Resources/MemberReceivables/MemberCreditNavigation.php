<?php

namespace App\Filament\Resources\MemberReceivables;

use App\Filament\Resources\MemberReceivablePayments\MemberReceivablePaymentResource;
use App\Models\User;
use App\Services\MemberCreditService;
use App\Support\SafePermission;
use Filament\Actions\Action;
use Illuminate\Support\Facades\Auth;

/**
 * Menu antar layar belanja kredit anggota di kepala halaman.
 * Semua menu selalu tampil dengan urutan tetap; menu halaman yang sedang dibuka disorot.
 */
final class MemberCreditNavigation
{
    /**
     * @return list<Action>
     */
    public static function actions(string $current): array
    {
        $links = [
            'index' => ['Tagihan', 'heroicon-o-receipt-percent', fn (): string => MemberReceivableResource::getUrl('index'), [MemberCreditService::PERMISSION_VIEW_REPORT, MemberCreditService::PERMISSION_RECEIVE_PAYMENT]],
            'payments' => ['Pelunasan', 'heroicon-o-banknotes', fn (): string => MemberReceivablePaymentResource::getUrl('index'), [MemberCreditService::PERMISSION_VIEW_REPORT, MemberCreditService::PERMISSION_RECEIVE_PAYMENT]],
            'limits' => ['Limit anggota', 'heroicon-o-adjustments-horizontal', fn (): string => MemberReceivableResource::getUrl('limits'), [MemberCreditService::PERMISSION_MANAGE_LIMIT, MemberCreditService::PERMISSION_VIEW_REPORT]],
            'payroll' => ['Potong gaji', 'heroicon-o-briefcase', fn (): string => MemberReceivableResource::getUrl('payroll'), [MemberCreditService::PERMISSION_MANAGE_PAYROLL]],
            'aging' => ['Umur piutang', 'heroicon-o-chart-bar', fn (): string => MemberReceivableResource::getUrl('aging'), [MemberCreditService::PERMISSION_VIEW_REPORT]],
        ];

        $menu = collect($links)
            ->map(fn (array $link, string $key): Action => Action::make('goto_'.$key)
                ->label($link[0])
                ->icon($link[1])
                ->color($key === $current ? 'primary' : 'gray')
                ->outlined($key !== $current)
                ->url($key === $current ? null : $link[2])
                ->extraAttributes($key === $current ? ['aria-current' => 'page', 'style' => 'pointer-events:none'] : [])
                ->visible(fn (): bool => ($user = Auth::user()) instanceof User && SafePermission::userCanAny($user, $link[3])))
            ->values()
            ->all();

        // Tagihan adalah layar utama; layar lain punya panah kembali ke halaman sebelumnya.
        if ($current === 'index') {
            return $menu;
        }

        return [
            Action::make('goto_back')
                ->label('Kembali')
                ->hiddenLabel()
                ->tooltip('Kembali ke halaman sebelumnya')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url('#')
                ->extraAttributes(['x-on:click.prevent' => 'window.history.length > 1 ? window.history.back() : window.location = '.json_encode($links['index'][2]())]),
            ...$menu,
        ];
    }
}
