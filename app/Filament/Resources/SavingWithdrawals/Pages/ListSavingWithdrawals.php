<?php

namespace App\Filament\Resources\SavingWithdrawals\Pages;

use App\Filament\Resources\SavingWithdrawals\SavingWithdrawalResource;
use App\Models\SavingWithdrawal;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ListSavingWithdrawals extends ListRecords
{
    protected static string $resource = SavingWithdrawalResource::class;

    /** @var Collection<string, int>|null */
    private ?Collection $statusCounts = null;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Ajukan Penarikan')
                ->icon('heroicon-o-plus-circle')
                ->modalHeading('Ajukan Penarikan')
                ->mutateFormDataUsing(function (array $data): array {
                    if ($tenant = Filament::getTenant()) {
                        $data['cooperative_id'] = $tenant->getKey();
                    }

                    return $data;
                }),
        ];
    }

    /** Buka di tab "Permintaan" bila ada yang menunggu diproses. */
    public function getDefaultActiveTab(): string|int|null
    {
        return (int) ($this->statusCounts()['requested'] ?? 0) > 0 ? 'requested' : 'all';
    }

    /**
     * Satu query GROUP BY untuk badge semua tab dan penentuan tab awal.
     *
     * @return Collection<string, int>
     */
    private function statusCounts(): Collection
    {
        return $this->statusCounts ??= SavingWithdrawal::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
    }

    public function getTabs(): array
    {
        $counts = $this->statusCounts();

        return [
            'all' => Tab::make('Semua Penarikan')
                ->icon('heroicon-o-rectangle-stack')
                ->badge((int) $counts->sum())
                ->badgeColor('primary'),

            'requested' => Tab::make('Menunggu Persetujuan')
                ->icon('heroicon-o-clock')
                ->badge((int) ($counts['requested'] ?? 0))
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'requested')),

            'approved' => Tab::make('Disetujui')
                ->icon('heroicon-o-check-circle')
                ->badge((int) ($counts['approved'] ?? 0))
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'approved')),

            'rejected' => Tab::make('Ditolak')
                ->icon('heroicon-o-x-circle')
                ->badge((int) ($counts['rejected'] ?? 0))
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'rejected')),

            'disbursed' => Tab::make('Dicairkan')
                ->icon('heroicon-o-banknotes')
                ->badge((int) ($counts['disbursed'] ?? 0))
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'disbursed')),
        ];
    }
}
