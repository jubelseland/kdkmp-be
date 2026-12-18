<?php

namespace App\Filament\Resources\SavingAccounts\Pages;

use App\Filament\Resources\SavingAccounts\SavingAccountResource;
use App\Filament\Resources\SavingAccounts\Widgets\SavingAccounts;
use App\Models\Member;
use App\Models\SavingAccount;
use App\Models\SavingType;
use App\Support\SavingAccountAvailability;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class ListSavingAccounts extends ListRecords
{
    protected static string $resource = SavingAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Tambah Rekening Simpanan')
                ->icon(Heroicon::OutlinedPlusCircle)
                ->modalHeading('Tambah Rekening Simpanan')
                ->using(function (array $data): SavingAccount {
                    $member = Member::query()->findOrFail($data['member_id']);
                    $savingType = SavingType::query()->findOrFail($data['saving_type_id']);

                    if (! $savingType->is_active) {
                        throw ValidationException::withMessages([
                            'saving_type_id' => 'Jenis simpanan tidak aktif.',
                        ]);
                    }

                    if ($member->cooperative_id !== $savingType->cooperative_id) {
                        throw ValidationException::withMessages([
                            'saving_type_id' => 'Jenis simpanan tidak termasuk koperasi anggota ini.',
                        ]);
                    }

                    if (SavingAccountAvailability::memberHasAccount($member->id, $savingType->id)) {
                        throw ValidationException::withMessages([
                            'saving_type_id' => 'Anggota sudah memiliki rekening untuk jenis simpanan ini.',
                        ]);
                    }

                    return $member->createSavingAccount($savingType);
                }),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            SavingAccounts::class,
        ];
    }

    public function getTabs(): array
    {
        // Satu query GROUP BY untuk badge semua tab (sebelumnya satu COUNT per jenis simpanan).
        $counts = SavingAccount::query()
            ->selectRaw('saving_type_id, COUNT(*) as total')
            ->groupBy('saving_type_id')
            ->pluck('total', 'saving_type_id');

        $tabs = [
            'all' => Tab::make('Semua Rekening')
                ->icon('heroicon-m-rectangle-stack')
                ->badge((int) $counts->sum())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $query),
        ];

        // Jenis nonaktif hanya diberi tab bila masih punya rekening.
        $types = SavingType::query()->orderBy('name')->get(['id', 'name', 'is_active'])
            ->filter(fn (SavingType $type): bool => $type->is_active || (int) ($counts[$type->id] ?? 0) > 0);

        foreach ($types as $type) {
            $tabs['type_'.$type->id] = Tab::make($type->is_active ? $type->name : "{$type->name} (nonaktif)")
                ->badge((int) ($counts[$type->id] ?? 0))
                ->badgeColor('primary')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('saving_type_id', $type->id));
        }

        return $tabs;
    }
}
