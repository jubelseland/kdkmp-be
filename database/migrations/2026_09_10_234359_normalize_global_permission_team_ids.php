<?php

use App\Models\Role;
use App\Models\User;
use App\Support\PermissionTeam;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $roleTable = (new Role)->getTable();
        $pivotTable = config('permission.table_names.model_has_roles');
        $userMorph = (new User)->getMorphClass();
        $teamKey = config('permission.column_names.team_foreign_key');

        $nullRoles = DB::table($roleTable)->whereNull($teamKey)->orderBy('id')->get();

        foreach ($nullRoles as $role) {
            $global = DB::table($roleTable)
                ->where('name', $role->name)
                ->where('guard_name', $role->guard_name)
                ->where($teamKey, PermissionTeam::GLOBAL_ID)
                ->first();

            if ($global) {
                $this->deletePivotRowsAlreadyAssigned($pivotTable, $teamKey, $role->id, $global->id);

                DB::table($pivotTable)
                    ->where('role_id', $role->id)
                    ->update(['role_id' => $global->id]);

                $permissionIds = DB::table('role_has_permissions')
                    ->where('role_id', $global->id)
                    ->pluck('permission_id');

                DB::table('role_has_permissions')
                    ->where('role_id', $role->id)
                    ->whereNotIn('permission_id', $permissionIds)
                    ->update(['role_id' => $global->id]);

                DB::table('role_has_permissions')->where('role_id', $role->id)->delete();
                DB::table($roleTable)->where('id', $role->id)->delete();

                continue;
            }

            DB::table($roleTable)
                ->where('id', $role->id)
                ->update([$teamKey => PermissionTeam::GLOBAL_ID]);
        }

        $this->deleteGlobalRowsAlreadyScopedToCooperative($pivotTable, $teamKey, $userMorph);

        DB::table($pivotTable)
            ->join('users', function ($join) use ($pivotTable, $userMorph): void {
                $join->on('users.id', '=', $pivotTable.'.model_id')
                    ->where($pivotTable.'.model_type', $userMorph);
            })
            ->whereNotNull('users.cooperative_id')
            ->where($pivotTable.'.'.$teamKey, PermissionTeam::GLOBAL_ID)
            ->update([
                $pivotTable.'.'.$teamKey => DB::raw('users.cooperative_id'),
            ]);
    }

    /**
     * Hapus assignment role lama yang pemiliknya sudah punya role pengganti di team yang sama,
     * supaya pemindahan role_id tidak bentrok dengan primary key model_has_roles.
     */
    private function deletePivotRowsAlreadyAssigned(string $pivotTable, string $teamKey, int $fromRoleId, int $toRoleId): void
    {
        $duplicates = DB::table($pivotTable.' as source')
            ->join($pivotTable.' as target', function ($join) use ($teamKey, $toRoleId): void {
                $join->on('target.model_id', '=', 'source.model_id')
                    ->on('target.model_type', '=', 'source.model_type')
                    ->on('target.'.$teamKey, '=', 'source.'.$teamKey)
                    ->where('target.role_id', $toRoleId);
            })
            ->where('source.role_id', $fromRoleId)
            ->get(['source.model_id', 'source.model_type', 'source.'.$teamKey.' as team']);

        foreach ($duplicates as $row) {
            DB::table($pivotTable)
                ->where('role_id', $fromRoleId)
                ->where('model_id', $row->model_id)
                ->where('model_type', $row->model_type)
                ->where($teamKey, $row->team)
                ->delete();
        }
    }

    /**
     * Hapus assignment global (team 0) milik user koperasi bila role yang sama sudah ada
     * di team koperasinya — baris global itu duplikat dan akan bentrok saat dipindah.
     */
    private function deleteGlobalRowsAlreadyScopedToCooperative(string $pivotTable, string $teamKey, string $userMorph): void
    {
        $duplicates = DB::table($pivotTable.' as global')
            ->join('users', function ($join) use ($userMorph): void {
                $join->on('users.id', '=', 'global.model_id')
                    ->where('global.model_type', $userMorph);
            })
            ->join($pivotTable.' as scoped', function ($join) use ($teamKey): void {
                $join->on('scoped.role_id', '=', 'global.role_id')
                    ->on('scoped.model_id', '=', 'global.model_id')
                    ->on('scoped.model_type', '=', 'global.model_type')
                    ->on('scoped.'.$teamKey, '=', 'users.cooperative_id');
            })
            ->whereNotNull('users.cooperative_id')
            ->where('global.'.$teamKey, PermissionTeam::GLOBAL_ID)
            ->get(['global.role_id', 'global.model_id', 'global.model_type']);

        foreach ($duplicates as $row) {
            DB::table($pivotTable)
                ->where('role_id', $row->role_id)
                ->where('model_id', $row->model_id)
                ->where('model_type', $row->model_type)
                ->where($teamKey, PermissionTeam::GLOBAL_ID)
                ->delete();
        }
    }

    public function down(): void
    {
        $pivotTable = config('permission.table_names.model_has_roles');
        $userMorph = (new User)->getMorphClass();
        $teamKey = config('permission.column_names.team_foreign_key');

        DB::table($pivotTable)
            ->join('users', function ($join) use ($pivotTable, $userMorph): void {
                $join->on('users.id', '=', $pivotTable.'.model_id')
                    ->where($pivotTable.'.model_type', $userMorph);
            })
            ->whereNotNull('users.cooperative_id')
            ->whereColumn($pivotTable.'.'.$teamKey, 'users.cooperative_id')
            ->update([
                $pivotTable.'.'.$teamKey => PermissionTeam::GLOBAL_ID,
            ]);

        DB::table((new Role)->getTable())
            ->where($teamKey, PermissionTeam::GLOBAL_ID)
            ->update([$teamKey => null]);
    }
};
