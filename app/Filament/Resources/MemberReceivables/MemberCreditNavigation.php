<?php

namespace App\Filament\Resources\MemberReceivables;

use App\Filament\Resources\MemberReceivablePayments\MemberReceivablePaymentResource;
use App\Models\User;
use App\Services\MemberCreditService;
use App\Support\SafePermission;
use Filament\Actions\Action;
use Illuminate\Support\Facades\Auth;

/** Tautan antar layar belanja kredit anggota di kepala halaman. */
final class MemberCreditNavigation
{
    /**
     * @return list<Action>
     */
    public static function actions(string $except): array
    {
        $links = [
            'index' => ['Tagihan', 'heroicon-o-receipt-percent', fn (): string => MemberReceivableResource::getUrl('index'), [MemberCreditService::PERMISSION_VIEW_REPORT, MemberCreditService::PERMISSION_RECEIVE_PAYMENT]],
            'payments' => ['Pelunasan', 'heroicon-o-banknotes', fn (): string => MemberReceivablePaymentResource::getUrl('index'), [MemberCreditService::PERMISSION_VIEW_REPORT, MemberCreditService::PERMISSION_RECEIVE_PAYMENT]],
            'limits' => ['Limit anggota', 'heroicon-o-adjustments-horizontal', fn (): string => MemberReceivableResource::getUrl('limits'), [MemberCreditService::PERMISSION_MANAGE_LIMIT, MemberCreditService::PERMISSION_VIEW_REPORT]],
            'payroll' => ['Potong gaji', 'heroicon-o-briefcase', fn (): string => MemberReceivableResource::getUrl('payroll'), [MemberCreditService::PERMISSION_MANAGE_PAYROLL]],
            'aging' => ['Umur piutang', 'heroicon-o-chart-bar', fn (): string => MemberReceivableResource::getUrl('aging'), [MemberCreditService::PERMISSION_VIEW_REPORT]],
        ];

        return collect($links)
            ->except($except)
            ->map(fn (array $link, string $key): Action => Action::make('goto_'.$key)
                ->label($link[0])
                ->icon($link[1])
                ->color('gray')
                ->url($link[2])
                ->visible(fn (): bool => ($user = Auth::user()) instanceof User && SafePermission::userCanAny($user, $link[3])))
            ->values()
            ->all();
    }
}
