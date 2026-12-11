<?php

use App\Enums\CooperativeType;
use App\Http\Controllers\JournalEntryPdfController;
use App\Http\Controllers\MarsController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\PosOfflineCatalogController;
use App\Http\Controllers\PosOfflineTransactionController;
use App\Http\Controllers\SitemapController;
use App\Models\Article;
use App\Models\User;
use App\Support\LandingStats;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;
use Livewire\Volt\Volt;

Route::permanentRedirect('/superadmin/{path?}', '/dinas/{path?}')->where('path', '.*');

Route::get('/media/{path}', [MediaController::class, 'show'])
    ->where('path', '.+')
    ->name('media.show');

Route::get('/', function () {
    $articles = Article::published()
        ->with('author:id,name')
        ->orderByDesc('is_featured')
        ->latest('published_at')
        ->take(6)
        ->get()
        ->map(function (Article $article) {
            return [
                'image' => $article->featured_image_url
                    ?? asset('assets/images/og-hub.jpg'),
                'date' => $article->published_at?->format('Y-m-d'),
                'date_display' => $article->formatted_published_date,
                'category' => $article->category,
                'title' => $article->title,
                'excerpt' => $article->excerpt,
                'author_name' => $article->author?->name ?? 'Penulis',
                'author_role' => 'Penulis',
                'author_image' => asset('assets/logos/logo-koperasi.png'),
                'views' => $article->views,
                'link' => route('news.show', $article->slug),
            ];
        })
        ->toArray();

    $stats = \App\Support\HubLanding::stats();
    $tenants = \App\Support\HubLanding::tenants();

    return view('pages.hub.home', compact('articles', 'stats', 'tenants'));
})->name('home');

Route::get('/cari-koperasi', function (\Illuminate\Http\Request $request) {
    $q = trim((string) $request->query('q', ''));
    $tenants = $q === '' ? \App\Support\HubLanding::tenants() : \App\Support\HubLanding::search(mb_substr($q, 0, 60));

    return view('pages.hub.partials.tenant-grid', compact('tenants'));
})->middleware('throttle:60,1')->name('koperasi.search');

Route::get('/daftar-koperasi', function () {
    return view('pages.hub.koperasi', ['tenants' => \App\Support\HubLanding::tenants(60), 'stats' => \App\Support\HubLanding::stats()]);
})->name('koperasi.index');

Route::view('/tentang', 'pages.hub.tentang')->name('tentang');

Route::get('/portal/{slug}', function (string $slug) {
    $portal = \App\Models\Cooperative::query()
        ->where('status', 'active')
        ->where('slug', $slug)
        ->with('village.district')
        ->firstOrFail();

    $byGender = $portal->members()->where('membership_status', 'active')
        ->selectRaw('gender, COUNT(*) as total')->groupBy('gender')->pluck('total', 'gender');
    $male = (int) ($byGender['male'] ?? 0);
    $female = (int) ($byGender['female'] ?? 0);

    $articles = Article::published()->latest('published_at')->take(3)->get()->map(fn (Article $a) => [
        'image' => $a->featured_image_url ?? asset('assets/images/og-hub.jpg'),
        'date_display' => $a->formatted_published_date,
        'category' => $a->category,
        'title' => $a->title,
        'excerpt' => $a->excerpt,
        'link' => route('news.show', $a->slug),
    ])->all();

    return view('pages.hub.portal', [
        'portal' => $portal,
        'location' => collect([$portal->village?->name, $portal->village?->district?->name])->filter()->implode(', '),
        'members' => $male + $female,
        'male' => $male,
        'female' => $female,
        'units' => $portal->businessActivities()->get(),
        'pengurus' => $portal->pengurus()->get(),
        'pengawas' => $portal->pengawas()->get(),
        'monthly' => \App\Support\HubLanding::memberMonthly($portal),
        'gallery' => $portal->galleryPhotos()->take(6)->get(),
        'articles' => $articles,
    ]);
})->name('portal');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');

Route::view('/layanan', 'pages.layanan')->name('layanan');
Route::view('/tentang/struktur-organisasi', 'pages.struktur')->name('tentang.struktur');
Route::get('/tentang/mars-korpri', [MarsController::class, 'show'])->name('tentang.mars');
Route::view('/kontak', 'pages.kontak')->name('kontak');

Route::get('/news', [NewsController::class, 'index'])->name('news.index');

Route::redirect('/onboarding', '/register')->name('onboarding');
Route::get('/news/{slug}', [NewsController::class, 'show'])->name('news.show');

Route::view('/privacy-policy', 'pages.legal.privacy')->name('privacy.policy');
Route::view('/terms-of-service', 'pages.legal.terms')->name('terms.of.service');

Route::get('dashboard', function () {
    /** @var User|null $user */
    $user = Auth::user();

    if (! $user) {
        return redirect()->route('login');
    }

    if ($user->isPimpinan()) {
        return redirect(Filament::getPanel('pimpinan')->getUrl());
    }

    if ($user->isOps()) {
        return redirect(Filament::getPanel('ops')->getUrl());
    }

    if ($user->canAccessDinasWorkspace()) {
        return redirect(Filament::getPanel('superadmin')->getUrl());
    }

    return $user->cooperative?->type === CooperativeType::Umum
        ? redirect(Filament::getPanel('koperasi')->getUrl())
        : redirect(Filament::getPanel('admin')->getUrl());
})
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware(['auth'])->group(function () {
    Route::get('/journal-entries/{journalEntry}/pdf', [JournalEntryPdfController::class, 'show'])
        ->name('journal-entries.pdf');

    Route::get('/pos/offline-catalog', PosOfflineCatalogController::class)
        ->name('pos.offline-catalog');
    Route::post('/pos/offline-transactions', PosOfflineTransactionController::class)
        ->middleware('throttle:120,1')
        ->name('pos.offline-transactions.store');

    Route::redirect('settings', 'settings/profile');

    Volt::route('settings/profile', 'settings.profile')->name('profile.edit');
    Volt::route('settings/password', 'settings.password')->name('password.edit');
    Volt::route('settings/appearance', 'settings.appearance')->name('appearance.edit');

    Volt::route('settings/two-factor', 'settings.two-factor')
        ->middleware(
            when(
                Features::canManageTwoFactorAuthentication()
                    && Features::optionEnabled(Features::twoFactorAuthentication(), 'confirmPassword'),
                ['password.confirm'],
                [],
            ),
        )
        ->name('two-factor.show');
});

require __DIR__.'/auth.php';
