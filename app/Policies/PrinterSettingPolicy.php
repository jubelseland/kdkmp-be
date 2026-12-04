<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PrinterSetting;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class PrinterSettingPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:PrinterSetting');
    }

    public function view(AuthUser $authUser, PrinterSetting $printerSetting): bool
    {
        return $authUser->can('View:PrinterSetting');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:PrinterSetting');
    }

    public function update(AuthUser $authUser, PrinterSetting $printerSetting): bool
    {
        return $authUser->can('Update:PrinterSetting');
    }

    public function delete(AuthUser $authUser, PrinterSetting $printerSetting): bool
    {
        return $authUser->can('Delete:PrinterSetting');
    }

    public function restore(AuthUser $authUser, PrinterSetting $printerSetting): bool
    {
        return $authUser->can('Restore:PrinterSetting');
    }

    public function forceDelete(AuthUser $authUser, PrinterSetting $printerSetting): bool
    {
        return $authUser->can('ForceDelete:PrinterSetting');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:PrinterSetting');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:PrinterSetting');
    }

    public function replicate(AuthUser $authUser, PrinterSetting $printerSetting): bool
    {
        return $authUser->can('Replicate:PrinterSetting');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:PrinterSetting');
    }
}
