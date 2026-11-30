<?php

namespace App\Onboarding;

use App\Models\Cooperative;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Wallacemartinss\FilamentOnboarding\FilamentOnboardingPlugin;

/**
 * Susunan plugin onboarding untuk panel pengelola koperasi dan panel Dinas yang
 * menulis panduannya. Progres disimpan per pengguna per koperasi (tenant).
 */
final class CooperativeOnboarding
{
    public const PROGRESS_PAGE_SLUG = 'persiapan';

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
            ->progressPage()
            ->progressPageSlug(self::PROGRESS_PAGE_SLUG)
            ->progressPageNavigation(
                label: 'Persiapan Koperasi',
                icon: 'heroicon-o-rocket-launch',
                sort: -5,
            )
            // Operator platform membuka banyak koperasi dan bukan sasaran panduan; cek ini tanpa query.
            ->skipWhen(fn (Model $subject): bool => $subject instanceof User && $subject->isOps())
            // Agar panel Dinas bisa membaca isian formulir halaman koperasi saat menyusun panduan.
            ->targetsTenant(fn (): ?Cooperative => Cooperative::query()->oldest('id')->first());
    }

    /**
     * Halaman Kasir tampil layar penuh tanpa topbar dan sidebar (lihat panel provider).
     */
    public static function isCashierPage(): bool
    {
        return request()->is('*/pos');
    }

    /**
     * Panel Dinas: tempat menulis panduan dan kondisinya, tanpa daftar periksa sendiri.
     */
    public static function forAuthoringPanel(): FilamentOnboardingPlugin
    {
        return FilamentOnboardingPlugin::make()
            ->manageFlows()
            ->launcher(false)
            ->tours(false)
            ->navigationGroup('Manajemen Koperasi')
            ->navigationSort(90);
    }
}
