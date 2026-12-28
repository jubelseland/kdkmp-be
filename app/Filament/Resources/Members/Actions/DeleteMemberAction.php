<?php

namespace App\Filament\Resources\Members\Actions;

use App\Models\Member;
use App\Services\Consignment\ConsignmentAccess;
use App\Services\MemberCreditService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Notifications\Notification;
use RuntimeException;

/** Hapus anggota; ditahan dengan pesan jelas selama anggota masih punya tagihan belanja kredit atau titipan. */
class DeleteMemberAction
{
    public static function make(): DeleteAction
    {
        return DeleteAction::make()->before(self::guard(...));
    }

    public static function force(): ForceDeleteAction
    {
        return ForceDeleteAction::make()->before(self::guard(...));
    }

    private static function guard(Member $record, Action $action): void
    {
        try {
            app(MemberCreditService::class)->assertMemberCanBeDeleted($record);
            app(ConsignmentAccess::class)->assertMemberCanBeDeleted($record);
        } catch (RuntimeException $e) {
            Notification::make()->title('Anggota tidak dihapus')->body($e->getMessage())->danger()->send();
            $action->halt();
        }
    }
}
