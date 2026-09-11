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
