<?php

declare(strict_types=1);

namespace App\Filament\Pimpinan\Widgets;

use App\Filament\Pimpinan\Widgets\Concerns\ResolvesPimpinanDashboardFilters;
use App\Support\Pimpinan\CooperativeDrilldownUrl;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;
use MortalKiller\FilamentSkeletonLoading\Concerns\HasSkeletonPlaceholder;

class PimpinanKdkmpStats extends StatsOverviewWidget
{
    use HasSkeletonPlaceholder;
    use InteractsWithPageFilters;
    use ResolvesPimpinanDashboardFilters;

    protected static bool $isDiscovered = false;

    protected static ?int $sort = 1;

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Kondisi KDKMP';

    protected int|string|array $columnSpan = 'full';

    protected function getDescription(): ?string
    {
        $summary = $this->dashboardSummary();
        $period = $summary['period'] ?? null;

        if (! is_array($period)) {
            return 'Menampilkan data terkini semua periode. Klik kartu untuk membuka daftar KDKMP.';
        }

        $start = Carbon::parse($period['start_date'])->translatedFormat('d M Y');
        $end = Carbon::parse($period['end_date'])->translatedFormat('d M Y');
        $modeNote = ($period['data_mode'] ?? 'live') === 'snapshot'
            ? 'Angka sudah dikunci untuk periode ini, aman dipakai membandingkan antar triwulan.'
            : 'Volume usaha mengikuti rentang periode; data profil koperasi masih mengikuti kondisi terkini.';

        return "Periode {$period['label']} ({$start} – {$end}). {$modeNote} Klik kartu untuk membuka daftar KDKMP.";
    }

    protected function getStats(): array
    {
        $summary = $this->dashboardSummary();
        $districtId = $this->dashboardDistrictId();
        $period = $this->dashboardPeriod();

        $allUrl = CooperativeDrilldownUrl::all($districtId);
        $officialTotal = (int) $summary['pengurus'] + (int) $summary['pengawas'];

        $stats = [
            Stat::make('Total KDKMP terdaftar', number_format((int) $summary['total'], 0, ',', '.'))
                ->description('/ '.number_format((int) $summary['target'], 0, ',', '.').' target')
                ->descriptionIcon(Heroicon::OutlinedBuildingOffice2)
                ->url($allUrl)
                ->color('primary'),
            Stat::make('KDKMP Aktif', number_format((int) $summary['active'], 0, ',', '.'))
                ->description(number_format((int) $summary['inactive'], 0, ',', '.').' tidak aktif')
                ->descriptionIcon(Heroicon::OutlinedCheckCircle)
                ->url(CooperativeDrilldownUrl::status('active', $districtId))
                ->color('success'),
            Stat::make('KDKMP Tidak Aktif', number_format((int) $summary['inactive'], 0, ',', '.'))
                ->description(number_format((int) $summary['active'], 0, ',', '.').' aktif')
                ->descriptionIcon(Heroicon::OutlinedXCircle)
                ->url(CooperativeDrilldownUrl::status('not_active', $districtId))
                ->color('gray'),
            Stat::make('Total Anggota', number_format((int) $summary['members'], 0, ',', '.'))
                ->description('Dari KDKMP di filter saat ini')
                ->descriptionIcon(Heroicon::OutlinedUsers)
                ->url($allUrl)
                ->color('info'),
            Stat::make(
                'Pengurus / Pengawas',
                number_format((int) $summary['pengurus'], 0, ',', '.')
                    .' / '.number_format((int) $summary['pengawas'], 0, ',', '.')
            )
                ->description('Data pengurus SIMKOPDES')
                ->descriptionIcon(Heroicon::OutlinedUserGroup)
                ->url($allUrl)
                ->color('info'),
            Stat::make(
                'Total Volume Usaha',
                'Rp '.number_format((float) $summary['business_volume'], 0, ',', '.')
            )
                ->description($period
                    ? 'Omset POS + marketplace dalam periode terpilih'
                    : 'Omset POS + marketplace tercatat di sistem')
                ->descriptionIcon(Heroicon::OutlinedBanknotes)
                ->url($allUrl)
                ->color('success'),
            Stat::make(
                'Pengurus/Pengawas dengan Akun',
                number_format((int) $summary['officials_with_account'], 0, ',', '.')
                    .' / '.number_format($officialTotal, 0, ',', '.')
            )
                ->description('Sudah punya akun SIMERAHPUTIH')
                ->descriptionIcon(Heroicon::OutlinedKey)
                ->url($allUrl)
                ->color('warning'),
            Stat::make(
                'Arsip Dokumen',
                number_format((int) $summary['documents_uploaded'], 0, ',', '.').' Dokumen'
            )
                ->description(number_format((float) $summary['documents_completeness'], 0, ',', '.').'% lengkap dari dokumen wajib')
                ->descriptionIcon(Heroicon::OutlinedDocumentText)
                ->url($allUrl)
                ->color('primary'),
        ];

        if ($period !== null) {
            $stats[] = Stat::make(
                'Monitoring Periode',
                number_format((int) $summary['monitoring_done'], 0, ',', '.').' sudah'
            )
                ->description(number_format((int) $summary['monitoring_not_reported'], 0, ',', '.').' belum dimonitor')
                ->descriptionIcon(Heroicon::OutlinedClipboardDocumentCheck)
                ->url(CooperativeDrilldownUrl::monitoring('sudah', $period->id, $districtId))
                ->color('warning');
        }

        return $stats;
    }
}
