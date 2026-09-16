<?php

declare(strict_types=1);

namespace App\Filament\Resources\Roles\Pages;

use App\Enums\RoleAudience;
use App\Filament\Resources\Roles\Concerns\SyncsRoleCooperatives;
use App\Filament\Resources\Roles\RoleResource;
use App\Models\Cooperative;
use App\Models\Role;
use BezhanSalleh\FilamentShield\Support\Utils;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Collection;

class EditRole extends EditRecord
{
    use SyncsRoleCooperatives;

    public Collection $permissions;

    /** @var list<int> */
    public array $cooperativeIds = [];

    protected static string $resource = RoleResource::class;

    protected function getActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Role $record */
        $record = $this->getRecord();

        $data['cooperative_ids'] = $record->cooperatives()
            ->pluck((new Cooperative)->getTable().'.id')
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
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

    protected function afterSave(): void
    {
        /** @var Role $record */
        $record = $this->record;
        $guardName = (string) ($this->data['guard_name'] ?? 'web');

        $audience = $this->resolveAudience($record->audience ?? $this->data['audience'] ?? null);

        $this->syncRolePermissions(
            $record,
            $this->permissions,
            $guardName,
            $this->preservedHiddenPermissionNames($record, $audience),
        );
        $this->syncRoleCooperatives(
            $record,
            $audience,
            $this->cooperativeIds,
        );
    }
}
