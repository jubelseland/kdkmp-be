<?php

namespace App\Filament\Resources\Loans\Pages;

use App\Filament\Resources\Loans\LoanResource;
use App\Filament\Resources\LoanTypes\LoanTypeResource;
use App\Models\Loan;
use App\Support\LoanStatusPresenter;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ListLoans extends ListRecords
{
    protected static string $resource = LoanResource::class;

    /** @var Collection<string, int>|null */
    private ?Collection $statusCounts = null;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Ajukan Pinjaman')
                ->icon('heroicon-o-plus-circle')
                ->modalHeading('Pengajuan Pinjaman'),
            Action::make('collectibilityReport')
                ->label('Kolektibilitas')
                ->icon('heroicon-o-chart-bar')
                ->color('gray')
                ->url(fn (): string => LoanResource::getUrl('collectibility')),
            Action::make('manageLoanTypes')
                ->label('Atur Jenis Pinjaman')
                ->icon('heroicon-o-cog-6-tooth')
                ->color('gray')
                ->url(fn (): string => LoanTypeResource::getUrl('index'))
                ->visible(fn (): bool => in_array(LoanTypeResource::class, Filament::getCurrentPanel()?->getResources() ?? [], true)
                    && LoanTypeResource::canAccess()),
        ];
    }

    /** Buka di tab "Menunggu Persetujuan" bila ada pengajuan yang perlu diproses. */
    public function getDefaultActiveTab(): string|int|null
    {
        return (int) ($this->statusCounts()['pending'] ?? 0) > 0 ? 'pending' : 'all';
    }

    /**
     * Satu query GROUP BY untuk badge semua tab dan penentuan tab awal.
     *
     * @return Collection<string, int>
     */
    private function statusCounts(): Collection
    {
        return $this->statusCounts ??= Loan::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
    }

    public function getTabs(): array
    {
        $counts = $this->statusCounts();

        $statusTab = fn (string $status, string $icon, string $color): Tab => Tab::make(LoanStatusPresenter::label($status))
            ->icon($icon)
            ->badge((int) ($counts[$status] ?? 0))
            ->badgeColor($color)
            ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status));

        return [
            'all' => Tab::make('Semua')
                ->icon('heroicon-o-list-bullet')
                ->badge((int) $counts->sum()),

            'pending' => $statusTab('pending', 'heroicon-o-clock', 'warning'),
            'approved' => $statusTab('approved', 'heroicon-o-check-circle', 'info'),
            'active' => $statusTab('active', 'heroicon-o-banknotes', 'info'),
            'defaulted' => $statusTab('defaulted', 'heroicon-o-exclamation-triangle', 'danger'),
            'completed' => $statusTab('completed', 'heroicon-o-check-circle', 'success'),
            'rejected' => $statusTab('rejected', 'heroicon-o-x-circle', 'danger'),
        ];
    }
}
