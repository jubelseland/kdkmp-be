<?php

namespace App\Filament\Resources\Members\Pages;

use App\Filament\Resources\Members\Actions\ApproveMemberAction;
use App\Filament\Resources\Members\Actions\DeactivateMemberAction;
use App\Filament\Resources\Members\Actions\DeleteMemberAction;
use App\Filament\Resources\Members\Actions\GrantManagerAccessAction;
use App\Filament\Resources\Members\Actions\ReactivateMemberAction;
use App\Filament\Resources\Members\Actions\RejectMemberAction;
use App\Filament\Resources\Members\Actions\ResetMemberPaymentPinAction;
use App\Filament\Resources\Members\Actions\UnlockMemberPaymentPinAction;
use App\Filament\Resources\Members\MemberResource;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ViewMember extends ViewRecord
{
    protected static string $resource = MemberResource::class;

    /** Detail menjadi tab pertama, berdampingan dengan tab Dokumen, Rekening Bank, dan Alamat Pengiriman. */
    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Data Anggota';
    }

    public function getContentTabIcon(): string|BackedEnum|Htmlable|null
    {
        return Heroicon::OutlinedIdentification;
    }

    /**
     * Ubah sebagai tombol utama; akses pengelola dan hapus di menu titik tiga.
     * Setujui dan Tolak hanya muncul untuk anggota yang menunggu persetujuan.
     */
    protected function getHeaderActions(): array
    {
        return [
            ApproveMemberAction::make(),
            RejectMemberAction::make(),
            DeactivateMemberAction::make(),
            ReactivateMemberAction::make(),
            EditAction::make(),
            ActionGroup::make([
                GrantManagerAccessAction::make(),
                UnlockMemberPaymentPinAction::make(),
                ResetMemberPaymentPinAction::make(),
                DeleteMemberAction::make(),
            ])
                ->label('Lainnya')
                ->icon(Heroicon::EllipsisVertical)
                ->color('gray')
                ->button()
                ->hiddenLabel(),
        ];
    }
}
