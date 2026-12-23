<?php

use App\Enums\CooperativeType;
use App\Http\Controllers\JournalEntryPdfController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\PosOfflineCatalogController;
use App\Http\Controllers\PosOfflineTransactionController;
use App\Http\Controllers\RatMinutesPdfController;
use App\Models\Article;
use App\Models\User;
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
    // Ambil artikel unggulan terbaru yang sudah dipublikasikan untuk ditampilkan di homepage
    $articles = Article::published()
        ->featured()
        ->with('author:id,name')
        ->latest('published_at')
        ->take(6)
        ->get()
        ->map(function (Article $article) {
            return [
                'image' => $article->featured_image_url
                    ?? 'https://images.unsplash.com/photo-1554224155-8d04cb21cd6c?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=75',
                'date' => $article->published_at?->format('Y-m-d'),
                'date_display' => $article->formatted_published_date,
                'category' => $article->category,
                'title' => $article->title,
                'excerpt' => $article->excerpt,
                'author_name' => $article->author?->name ?? 'Penulis',
                'author_role' => 'Penulis',
                'author_image' => 'https://images.unsplash.com/photo-1519244703995-f4e0f30006d5?ixlib=rb-1.2.1&ixid=eyJhcHBfaWQiOjEyMDd9&auto=format&fit=facearea&facepad=2&w=256&h=256&q=80',
                'views' => $article->views,
                'link' => route('news.show', $article->slug),
            ];
        })
        ->toArray();

    return view('pages.home', compact('articles'));
})->name('home');

Route::get('/news', [NewsController::class, 'index'])->name('news.index');

// Cooperative portal onboarding (choose KDKMP vs general cooperative)
Route::get('/onboarding', fn () => view('pages.onboarding'))
    ->middleware('guest')
    ->name('onboarding');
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
