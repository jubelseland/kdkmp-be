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
        // Satu query GROUP BY untuk total dan jenis kelamin (sebelumnya tiga COUNT).
        $byGender = $this->activeMembersQuery()
            ->selectRaw('gender, COUNT(*) as total')
            ->groupBy('gender')
            ->pluck('total', 'gender');

        $totalMembers = (int) $byGender->sum();
        $totalMale = (int) ($byGender['male'] ?? 0);
        $totalFemale = (int) ($byGender['female'] ?? 0);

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
