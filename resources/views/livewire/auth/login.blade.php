<?php

use App\Enums\CooperativeType;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Features;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth')] class extends Component {
    #[Validate('required|string|email')]
    public string $email = '';

    #[Validate('required|string')]
    public string $password = '';

    public bool $remember = false;

    /**
     * Handle an incoming authentication request.
     */
    public function login()
    {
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

        return redirect()->intended($this->resolvePanelRedirect($user));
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

    protected function resolvePanelRedirect(User $user): string
    {
        if ($user->isSuperAdmin() || $user->hasRole('super_admin')) {
            return Filament::getPanel('superadmin')->getUrl();
        }

        // Logged in from KDKMP-branded auth → admin panel
        if (request()->routeIs('portal.kdkmp.*')) {
            return Filament::getPanel('admin')->getUrl();
        }

        // Logged in from general-cooperative-branded auth → koperasi panel
        if (request()->routeIs('portal.general.*')) {
            return Filament::getPanel('koperasi')->getUrl();
        }

        // Fallback: gunakan tipe koperasi
        return $user->cooperative?->type === CooperativeType::Umum
            ? Filament::getPanel('koperasi')->getUrl()
            : Filament::getPanel('admin')->getUrl();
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
    $kdkmpAuth = request()->routeIs('portal.kdkmp.*');
    $accentLink = $kdkmpAuth
        ? '!text-red-600 hover:!text-red-700'
        : '!text-[#A72283] hover:!text-[#400D31]';
    $secondaryLink = $kdkmpAuth
        ? 'text-red-600 hover:text-red-700 font-semibold'
        : 'text-[#A72283] hover:text-[#400D31] font-semibold';
@endphp

<div class="flex flex-col gap-6 text-zinc-900">
    <x-auth-header title="Masuk ke akun Anda" description="Masukkan email dan kata sandi untuk melanjutkan ke dashboard." />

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
            <flux:link class="absolute top-0 text-sm end-0 {{ $accentLink }}" :href="route('password.request')" wire:navigate>
                Lupa kata sandi?
            </flux:link>
            @endif
        </div>

        <!-- Remember Me -->
        <flux:checkbox wire:model="remember" label="Ingat saya" class="text-zinc-700" />

        <div class="flex items-center justify-end">
            <button
                type="submit"
                class="inline-flex w-full items-center justify-center rounded-lg px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors focus-visible:outline-2 focus-visible:outline-offset-2
                    {{ request()->routeIs('portal.kdkmp.*') ? 'bg-red-600 hover:bg-red-700 focus-visible:outline-red-600' : 'bg-[#A72283] hover:bg-[#400D31] focus-visible:outline-[#A72283]' }}"
                data-test="login-button">
                Masuk
            </button>
        </div>
    </form>

    <div class="space-x-1 text-sm text-center rtl:space-x-reverse text-zinc-600">
        <span class="text-zinc-700">Belum punya akun?</span>
        @if (request()->routeIs('portal.kdkmp.*'))
            <a href="{{ route('portal.kdkmp.register') }}" class="{{ $secondaryLink }}" wire:navigate>Daftar sekarang</a>
        @elseif (request()->routeIs('portal.general.*'))
            <a href="{{ route('portal.general.register') }}" class="{{ $secondaryLink }}" wire:navigate>Daftar sekarang</a>
        @else
            <a href="{{ route('onboarding') }}" class="{{ $secondaryLink }}" wire:navigate>Daftar sekarang</a>
        @endif
    </div>
</div>