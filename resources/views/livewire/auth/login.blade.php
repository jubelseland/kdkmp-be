<?php

use App\Models\User;
use App\Support\AuthPanelRedirect;
use App\Support\SafeIntendedUrl;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Features;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth')] #[Title('Masuk')] class extends Component {
    #[Validate('required|string|email')]
    public string $email = '';

    #[Validate('required|string')]
    public string $password = '';

    public bool $remember = false;

    /**
     * Tetap tampilkan spinner tombol sampai navigasi penuh ke panel selesai.
     */
    public bool $processing = false;

    /**
     * Brand portal ('kdkmp'|'general'|'') — disimpan di mount karena route name hilang saat Livewire update.
     */
    public string $authPortal = '';

    public function mount(): void
    {
        $this->authPortal = match (true) {
            request()->routeIs('portal.kdkmp.*') => 'kdkmp',
            request()->routeIs('portal.general.*') => 'general',
            default => '',
        };
    }

    /**
     * Handle an incoming authentication request.
     */
    public function login()
    {
        $this->processing = false;

        $this->validate();

        $this->ensureIsNotRateLimited();

        $user = $this->validateCredentials();

        if ($user->status !== User::STATUS_APPROVED) {
            throw ValidationException::withMessages([
                'email' => 'Akun Anda belum disetujui administrator.',
            ]);
        }

        if (Features::canManageTwoFactorAuthentication() && $user->hasEnabledTwoFactorAuthentication()) {
            Session::put([
                'login.id' => $user->getKey(),
                'login.remember' => $this->remember,
            ]);

            $this->redirect(route('two-factor.login'), navigate: true);

            return;
        }

        Auth::login($user, $this->remember);

        RateLimiter::clear($this->throttleKey());
        Session::regenerate();

        $url = SafeIntendedUrl::take(AuthPanelRedirect::urlFor(
            $user,
            authPortal: $this->authPortal !== '' ? $this->authPortal : null,
        ));

        // Jangan pakai redirect() Livewire: request AJAX selesai dulu (spinner hilang),
        // baru full-page load ke Filament — terasa loading dua kali. Render ulang dengan
        // spinner tetap aktif, lalu serahkan navigasi ke browser.
        $this->processing = true;
        $this->js('window.location.assign('.json_encode($url).')');
    }

    /**
     * Validate the user's credentials.
     */
    protected function validateCredentials(): User
    {
        $user = Auth::getProvider()->retrieveByCredentials(['email' => $this->email, 'password' => $this->password]);

        if (! $user || ! Auth::getProvider()->validateCredentials($user, ['password' => $this->password])) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        return $user;
    }

    /**
     * Ensure the authentication request is not rate limited.
     */
    protected function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout(request()));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the authentication rate limiting throttle key.
     */
    protected function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->email) . '|' . request()->ip());
    }
}; ?>

@php
    $kdkmpAuth = $authPortal === 'kdkmp';
    $withoutPortal = $authPortal === '';
    $isDigikop = \App\Support\Brand::isDigikop();
    $accentLink = $kdkmpAuth
        ? '!text-red-600 hover:!text-red-700'
        : ($withoutPortal ? '!text-brand hover:!text-brand-link' : '!text-brand hover:!text-brand-dark');
    $secondaryLink = $kdkmpAuth
        ? 'text-red-600 hover:text-red-700 font-semibold'
        : 'text-brand hover:text-brand-dark font-semibold';
    $submitButton = $kdkmpAuth
        ? 'bg-red-600 hover:bg-red-700 focus-visible:outline-red-600'
        : 'bg-brand hover:bg-brand-dark '.($withoutPortal ? 'focus-visible:outline-brand-focus' : 'focus-visible:outline-brand');
@endphp

<div class="flex flex-col gap-6 text-zinc-900">
    <x-auth-header
        title="Masuk ke akun Anda"
        :description="$isDigikop ? 'Masukkan email dan kata sandi untuk melanjutkan.' : 'Masukkan email dan kata sandi untuk melanjutkan ke dashboard.'"
        :kdkmp="$kdkmpAuth" />

    <!-- Session Status -->
    <x-auth-session-status
        class="{{ session('status') === 'Pengajuan registrasi berhasil dikirim. Tunggu persetujuan admin.' ? 'text-center text-green-600' : 'text-center text-zinc-700' }}"
        :status="session('status')" />

    <form method="POST" wire:submit="login" class="flex flex-col gap-6">
        <!-- Email Address -->
        <flux:input
            wire:model="email"
            label="Alamat Email"
            type="email"
            required
            autofocus
            autocomplete="email"
            placeholder="email@example.com" />

        <!-- Password -->
        <div class="relative">
            <flux:input
                wire:model="password"
                label="Kata Sandi"
                type="password"
                required
                autocomplete="current-password"
                placeholder="Kata sandi"
                viewable />

            @if (Route::has('password.request'))
            <flux:link class="absolute top-0 text-sm end-0 {{ $accentLink }}" :href="route('password.request', array_filter(['portal' => $authPortal]))" wire:navigate>
                Lupa kata sandi?
            </flux:link>
            @endif
        </div>

        <!-- Remember Me -->
        <flux:checkbox wire:model="remember" label="Ingat saya" class="text-zinc-700" />

        <div class="flex items-center justify-end">
            <button
                type="submit"
                class="inline-flex w-full items-center justify-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 disabled:pointer-events-none disabled:opacity-80 {{ $submitButton }}"
                data-test="login-button"
                @disabled($processing)
                wire:loading.attr="disabled"
                wire:target="login">
                @if ($processing)
                    <span class="inline-flex items-center gap-2" aria-hidden="true">
                        <flux:icon.loading class="size-4 text-white" />
                        Memproses...
                    </span>
                @else
                    <span wire:loading.flex wire:target="login" class="items-center" aria-hidden="true">
                        <flux:icon.loading class="size-4 text-white" />
                    </span>
                    <span wire:loading.remove wire:target="login">Masuk</span>
                    <span wire:loading wire:target="login">Memproses...</span>
                @endif
            </button>
        </div>
    </form>

    {{-- Halaman masuk DIGIKOP tidak menampilkan tautan daftar --}}
    @unless ($isDigikop)
        <div class="space-x-1 text-sm text-center rtl:space-x-reverse text-zinc-600">
            <span class="text-zinc-700">Belum punya akun?</span>
            @if ($authPortal === 'kdkmp')
                <a href="{{ route('portal.kdkmp.register') }}" class="{{ $secondaryLink }}" wire:navigate>Daftar sekarang</a>
            @elseif ($authPortal === 'general')
                <a href="{{ route('portal.general.register') }}" class="{{ $secondaryLink }}" wire:navigate>Daftar sekarang</a>
            @else
                <a href="{{ route('onboarding') }}" class="{{ $secondaryLink }}" wire:navigate>Daftar sekarang</a>
            @endif
        </div>
    @endunless
</div>
