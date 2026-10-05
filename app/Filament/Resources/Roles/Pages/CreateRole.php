<?php

declare(strict_types=1);

namespace App\Filament\Resources\Roles\Pages;

use App\Enums\RoleAudience;
use App\Filament\Resources\Roles\Concerns\SyncsRoleCooperatives;
use App\Filament\Resources\Roles\RoleResource;
use App\Models\Role;
use BezhanSalleh\FilamentShield\Support\Utils;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Collection;

class CreateRole extends CreateRecord
{
    use SyncsRoleCooperatives;

    public Collection $permissions;

    /** @var list<int> */
    public array $cooperativeIds = [];

    protected static string $resource = RoleResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->permissions = collect($data)
            ->filter(fn (mixed $permission, string $key): bool => ! in_array($key, [
                'name',
                'guard_name',
                'select_all',
                'audience',
                'cooperative_ids',
                Utils::getTenantModelForeignKey(),
            ], true))
            ->values()
            ->flatten()
            ->unique();

        $this->cooperativeIds = $this->extractCooperativeIds($data);

        return [
            'name' => $data['name'],
            'guard_name' => $data['guard_name'] ?? 'web',
            'audience' => $data['audience'] ?? RoleAudience::Cooperative->value,
        ];
    }

    protected function afterCreate(): void
    {
        /** @var Role $record */
        $record = $this->record;
        $guardName = (string) ($this->data['guard_name'] ?? 'web');

        $this->syncRolePermissions($record, $this->permissions, $guardName);
        $this->syncRoleCooperatives(
            $record,
            $this->resolveAudience($record->audience ?? $this->data['audience'] ?? null),
            $this->cooperativeIds,
        );
    }
}
