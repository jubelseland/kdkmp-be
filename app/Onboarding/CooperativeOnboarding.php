<?php

namespace App\Onboarding;

use App\Models\Cooperative;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Wallacemartinss\FilamentOnboarding\Facades\Onboarding;
use Wallacemartinss\FilamentOnboarding\FilamentOnboardingPlugin;
use Wallacemartinss\FilamentOnboarding\Models\OnboardingStep;
use Wallacemartinss\FilamentOnboarding\Pages\OnboardingProgress;
use Wallacemartinss\FilamentOnboarding\States\FlowState;

/**
 * Susunan plugin onboarding untuk panel pengelola koperasi dan panel Dinas yang
 * menulis panduannya. Progres disimpan per pengguna per koperasi (tenant).
 */
final class CooperativeOnboarding
{
    public const PROGRESS_PAGE_SLUG = 'getting-started';

    public const PROGRESS_PAGE_LABEL = 'Persiapan Koperasi';

    /**
     * Tepat di bawah Dashboard (-40) dan di atas Kasir (-30); lihat CooperativeMenu::pinned().
     */
    public const PROGRESS_NAVIGATION_SORT = -35;

    public const AUTHORING_NAVIGATION_GROUP = 'Onboarding Koperasi';

    /**
     * Panel pengelola koperasi: daftar periksa melayang, panduan sorot, dan halaman progres.
     */
    public static function forCooperativePanel(): FilamentOnboardingPlugin
    {
        // Di halaman Kasir launcher menutupi tombol bayar; komponennya tidak dipasang sama sekali.
        $isOutsideCashier = fn (): bool => ! self::isCashierPage();

        return FilamentOnboardingPlugin::make()
            ->launcher($isOutsideCashier)
            ->tours($isOutsideCashier)
            ->welcome($isOutsideCashier)
            ->launcherPosition('bottom-right')
            // Menu bawaan plugin tetap tampil walau semua panduan sudah 100%; menunya diganti
            // progressNavigationItem() yang hilang sendiri. Halamannya tetap bisa dibuka lewat URL.
            ->progressPage(shouldRegisterNavigation: false)
            ->progressPageSlug(self::PROGRESS_PAGE_SLUG)
            ->progressPageNavigation(
                label: self::PROGRESS_PAGE_LABEL,
                icon: 'heroicon-o-rocket-launch',
            )
            // Operator platform membuka banyak koperasi dan bukan sasaran panduan; cek ini tanpa query.
            ->skipWhen(fn (Model $subject): bool => $subject instanceof User && $subject->isOps())
            // Agar panel Dinas bisa membaca isian formulir halaman koperasi saat menyusun panduan.
            ->targetsTenant(fn (): ?Cooperative => Cooperative::query()->oldest('id')->first());
    }

    /**
     * Menu "Persiapan Koperasi" di panel pengelola koperasi: tepat di bawah Dashboard selama
     * masih ada panduan yang belum selesai, lalu hilang agar tidak menempati posisi atas selamanya.
     */
    public static function progressNavigationItem(): NavigationItem
    {
        return NavigationItem::make(self::PROGRESS_PAGE_LABEL)
            ->icon('heroicon-o-rocket-launch')
            ->url(fn (): string => OnboardingProgress::getUrl())
            ->isActiveWhen(fn (): bool => request()->routeIs(OnboardingProgress::getRouteName()))
            ->sort(self::PROGRESS_NAVIGATION_SORT)
            ->visible(fn (): bool => self::hasJourneysToDo());
    }

    /**
     * Masih ada panduan yang belum selesai dan tidak disembunyikan pengguna di panel ini.
     */
    public static function hasJourneysToDo(): bool
    {
        $flows = Onboarding::current()?->flows(Filament::getCurrentPanel()?->getId());

        return $flows?->contains(fn (FlowState $flow): bool => ! $flow->isFinished() && ! $flow->isDismissed()) ?? false;
    }

    /**
     * Halaman Kasir tampil layar penuh tanpa topbar dan sidebar (lihat panel provider).
     */
    public static function isCashierPage(): bool
    {
        return request()->is('*/pos');
    }

    /**
     * Label tabel langkah di halaman ubah panduan. Paketnya tidak memberi label, jadi
     * Filament memakai nama kelas ("Ubah onboarding step"). Tabel lain tidak terpengaruh:
     * closure mengembalikan null dan label yang diatur tabel itu sendiri tetap menang.
     */
    public static function configureAuthoringLabels(): void
    {
        $isStepTable = fn (Table $table): bool => $table->getModel() === config('filament-onboarding.models.step', OnboardingStep::class);

        Table::configureUsing(fn (Table $table): Table => $table
            ->modelLabel(fn (Table $table): ?string => $isStepTable($table) ? 'langkah' : null)
            ->pluralModelLabel(fn (Table $table): ?string => $isStepTable($table) ? 'langkah' : null));
    }

    /**
     * Panel Ops: tempat menulis panduan dan kondisinya, tanpa daftar periksa sendiri.
     * Panduan berlaku untuk semua koperasi, jadi pengaturannya bagian dari platform.
     */
    public static function forAuthoringPanel(): FilamentOnboardingPlugin
    {
        return FilamentOnboardingPlugin::make()
            ->manageFlows()
            ->launcher(false)
            ->tours(false)
            ->navigationGroup(self::AUTHORING_NAVIGATION_GROUP);
    }
}
