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
        $tabs = [
            'all' => Tab::make('Semua Rekening')
                ->icon('heroicon-m-rectangle-stack')
                ->badge(SavingAccount::query()->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $query),
        ];

        $types = SavingType::query()->orderBy('name')->get(['id', 'name']);

        foreach ($types as $type) {
            $tabs['type_'.$type->id] = Tab::make($type->name)
                ->badge(SavingAccount::query()->where('saving_type_id', $type->id)->count())
                ->badgeColor('primary')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('saving_type_id', $type->id));
        }

        return $tabs;
    }
}
