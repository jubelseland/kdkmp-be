<?php

namespace App\Filament\Resources\Members\Widgets;

use App\Models\Member;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

class StatsMember extends StatsOverviewWidget
{
    use HasSkeletonPlaceholder;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $activeMembers = $this->activeMembersQuery();

        $totalMembers = (clone $activeMembers)->count();
        $totalMale = (clone $activeMembers)->where('gender', 'male')->count();
        $totalFemale = (clone $activeMembers)->where('gender', 'female')->count();

        return [
            Stat::make('Total Anggota Aktif', (string) $totalMembers)
                ->description('Status aktif')
                ->icon('heroicon-m-user-group'),
            Stat::make('Laki-laki', (string) $totalMale)
                ->description('Anggota aktif')
                ->icon('heroicon-m-user'),
            Stat::make('Perempuan', (string) $totalFemale)
                ->description('Anggota aktif')
                ->icon('heroicon-m-user'),
        ];
    }

    /**
     * @return Builder<Member>
     */
    private function activeMembersQuery(): Builder
    {
        return Member::query()->where('membership_status', 'active');
    }
}
