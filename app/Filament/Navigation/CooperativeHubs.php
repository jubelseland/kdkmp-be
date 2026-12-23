<?php

namespace App\Filament\Navigation;

use App\Filament\Pages;
use App\Filament\Resources;
use Filament\Panel;
use Filament\Resources\Resource;

/**
 * Menu panel pengelola koperasi yang berupa halaman kartu: satu menu di sidebar, isinya
 * kartu menuju tiap halaman. Ubah kartu, urutan, dan penjelasannya di sini.
 */
final class CooperativeHubs
{
    /**
     * @return array<class-string, array{label: string, icon: string, cards: array<class-string, array{label: string, description: string, icon: string}>}>
     */
    public static function all(): array
    {
        return [
            Pages\BookkeepingHub::class => [
                'label' => 'Pembukuan',
                'icon' => 'heroicon-o-book-open',
                'cards' => [
                    Resources\JournalEntries\JournalEntryResource::class => [
                        'label' => 'Jurnal',
                        'description' => 'Catat dan periksa transaksi debit dan kredit.',
                        'icon' => 'heroicon-o-pencil-square',
                    ],
                    Resources\JournalFailures\JournalFailureResource::class => [
                        'label' => 'Jurnal Gagal',
                        'description' => 'Transaksi yang belum masuk laporan karena jurnalnya gagal dibuat.',
                        'icon' => 'heroicon-o-exclamation-triangle',
                    ],
                    Resources\FixedAssets\FixedAssetResource::class => [
                        'label' => 'Pembelian Aset Tetap',
                        'description' => 'Catat pembelian aset beserta penyusutannya.',
                        'icon' => 'heroicon-o-building-office',
                    ],
                    Resources\ShuPeriods\ShuPeriodResource::class => [
                        'label' => 'Periode SHU',
                        'description' => 'Atur periode perhitungan Sisa Hasil Usaha.',
                        'icon' => 'heroicon-o-calendar-days',
                    ],
                    Resources\ShuDistributions\ShuDistributionResource::class => [
                        'label' => 'Pembagian SHU',
                        'description' => 'Lihat pembagian SHU kepada anggota.',
                        'icon' => 'heroicon-o-gift',
                    ],
                    Resources\RatMeetings\RatMeetingResource::class => [
                        'label' => 'Rapat Anggota (RAT)',
                        'description' => 'Siapkan RAT, periksa kesiapan, dan bekukan bahan rapat.',
                        'icon' => 'heroicon-o-user-group',
                    ],
                ],
            ],
            Pages\FinancialReportsHub::class => [
                'label' => 'Laporan Keuangan',
                'icon' => 'heroicon-o-chart-bar',
                'cards' => [
                    Resources\GeneralLedgerReports\GeneralLedgerReportResource::class => [
                        'label' => 'Buku Besar',
                        'description' => 'Rincian mutasi dan saldo tiap kode akun.',
                        'icon' => 'heroicon-o-book-open',
                    ],
                    Resources\TrialBalanceReports\TrialBalanceReportResource::class => [
                        'label' => 'Neraca Saldo',
                        'description' => 'Periksa keseimbangan saldo debit dan kredit.',
                        'icon' => 'heroicon-o-scale',
                    ],
                    Pages\IncomeStatementReport::class => [
                        'label' => 'Laporan PHU',
                        'description' => 'Pendapatan, beban, dan hasil usaha koperasi.',
                        'icon' => 'heroicon-o-document-chart-bar',
                    ],
                    Pages\EquityStatementReport::class => [
                        'label' => 'Laporan Perubahan Ekuitas',
                        'description' => 'Perubahan modal koperasi selama satu periode.',
                        'icon' => 'heroicon-o-presentation-chart-line',
                    ],
                    Pages\BalanceSheetReport::class => [
                        'label' => 'Laporan Posisi Keuangan',
                        'description' => 'Aset, kewajiban, dan ekuitas pada tanggal tertentu.',
                        'icon' => 'heroicon-o-document-text',
                    ],
                    Resources\CashFlowReports\CashFlowReportResource::class => [
                        'label' => 'Laporan Arus Kas',
                        'description' => 'Uang masuk dan keluar menurut aktivitas.',
                        'icon' => 'heroicon-o-banknotes',
                    ],
                ],
            ],
        ];
    }

    /**
     * Semua kelas resource dan halaman yang tampil sebagai kartu.
     *
     * @return array<int, class-string>
     */
    public static function cardClasses(): array
    {
        return collect(self::all())
            ->flatMap(fn (array $hub): array => array_keys($hub['cards']))
            ->all();
    }

    /**
     * Kartu yang terdaftar di panel dan boleh diakses pengguna.
     *
     * @return array<class-string, array{label: string, description: string, icon: string}>
     */
    public static function availableCards(Panel $panel, string $hub): array
    {
        $registered = array_flip([...$panel->getResources(), ...$panel->getPages()]);

        return array_filter(
            self::all()[$hub]['cards'] ?? [],
            fn (string $class): bool => isset($registered[$class]) && $class::canAccess(),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * Pola nama rute sebuah resource atau halaman, untuk menandai menu yang sedang dibuka.
     */
    public static function routePattern(string $class, Panel $panel): string
    {
        return is_subclass_of($class, Resource::class)
            ? $class::getRouteBaseName($panel).'.*'
            : $class::getRouteName($panel);
    }

    /**
     * Remah roti menuju halaman kartu asal; kosong bila kelas itu tidak berasal dari kartu,
     * panelnya bukan panel pengelola, atau halaman kartunya tidak boleh diakses.
     *
     * @return array<string, string> alamat => nama
     */
    public static function breadcrumb(string $class): array
    {
        foreach (self::all() as $hub => $spec) {
            if (isset($spec['cards'][$class]) && $hub::canAccess()) {
                return [$hub::getUrl() => $spec['label']];
            }
        }

        return [];
    }
}
