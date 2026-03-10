<?php

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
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
        return $user->isSuperAdmin() || $user->hasRole('super_admin')
            ? '/superadmin'
            : '/admin';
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
            <flux:link class="absolute top-0 text-sm end-0 text-red-600 hover:text-red-500" :href="route('password.request')" wire:navigate>
                Lupa kata sandi?
            </flux:link>
            @endif
        </div>

        <!-- Remember Me -->
        <flux:checkbox wire:model="remember" label="Ingat saya" class="text-zinc-700" />

        <div class="flex items-center justify-end">
            <flux:button
                variant="primary"
                type="submit"
                class="w-full bg-red-600 text-white shadow-sm hover:bg-red-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600"
                data-test="login-button">
                Masuk
            </flux:button>
        </div>
    </form>

    @if (Route::has('register'))
    <div class="space-x-1 text-sm text-center rtl:space-x-reverse text-zinc-600">
        <span class="text-zinc-700">Belum punya akun?</span>
        <flux:link :href="route('register')" class="text-red-600 hover:text-red-500" wire:navigate>Daftar sekarang</flux:link>
    </div>
    @endif
</div>