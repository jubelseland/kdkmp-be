<?php

use App\Enums\CooperativeType;
use App\Http\Controllers\JournalEntryPdfController;
use App\Http\Controllers\MarsController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\PosOfflineCatalogController;
use App\Http\Controllers\PosOfflineTransactionController;
use App\Http\Controllers\RatMinutesPdfController;
use App\Http\Controllers\SitemapController;
use App\Models\Article;
use App\Models\User;
use App\Support\Brand;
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
    $isDigikop = Brand::isDigikop();

    $articles = Article::published()
        ->with('author:id,name')
        // DIGIKOP menampilkan berita terbaru bila belum ada yang diunggulkan.
        ->when($isDigikop, fn ($query) => $query->orderByDesc('is_featured'), fn ($query) => $query->featured())
        ->latest('published_at')
        ->take(6)
        ->get()
        ->map(function (Article $article) {
            return [
                'image' => $article->featured_image_url ?? Brand::newsImage(),
                'date' => $article->published_at?->format('Y-m-d'),
                'date_display' => $article->formatted_published_date,
                'category' => $article->category,
                'title' => $article->title,
                'excerpt' => $article->excerpt,
                'author_name' => $article->author?->name ?? 'Penulis',
                'author_role' => 'Penulis',
                'author_image' => Brand::authorImage(),
                'views' => $article->views,
                'link' => route('news.show', $article->slug),
            ];
        })
        ->toArray();

    $stats = $isDigikop ? LandingStats::forHero() : [];

    return view('pages.home', compact('articles', 'stats'));
})->name('home');

if (Brand::isDigikop()) {
    Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
    Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');

    Route::view('/layanan', 'pages.layanan')->name('layanan');
    Route::view('/tentang', 'pages.tentang')->name('tentang');
    Route::view('/tentang/struktur-organisasi', 'pages.struktur')->name('tentang.struktur');
    Route::get('/tentang/mars-korpri', [MarsController::class, 'show'])->name('tentang.mars');
    Route::view('/kontak', 'pages.kontak')->name('kontak');
}

Route::get('/news', [NewsController::class, 'index'])->name('news.index');

// DIGIKOP tidak membuka pendaftaran lewat web; bawaan memilih portal KDKMP atau koperasi umum.
if (Brand::isDigikop()) {
    Route::redirect('/onboarding', '/login')->name('onboarding');
} else {
    Route::get('/onboarding', fn () => view('pages.onboarding'))
        ->middleware('guest')
        ->name('onboarding');
}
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

    Route::get('/rat-meetings/{ratMeeting}/berita-acara', [RatMinutesPdfController::class, 'show'])
        ->name('rat-meetings.minutes');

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
