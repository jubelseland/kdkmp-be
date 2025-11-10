<?php

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth.split')] class extends Component {
    public string $name = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';

    /**
     * Handle an incoming registration request.
     */
    public function register(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:' . User::class],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ]);

        $validated['password'] = Hash::make($validated['password']);

        event(new Registered(($user = User::create($validated))));

        Auth::login($user);

        Session::regenerate();

        $this->redirectIntended(route('dashboard', absolute: false), navigate: true);
    }
}; ?>

<div
    x-data="{ registrationChoice: null }"
    class="flex flex-col gap-6">
    <div
        x-show="registrationChoice === null"
        x-cloak
        class="mx-auto w-full max-w-3xl rounded-3xl border border-red-100 bg-white/95 p-8 shadow-xl shadow-red-200/50 backdrop-blur-sm dark:border-red-900/60 dark:bg-zinc-900/90">
        <div class="space-y-3 text-center">
            <p class="text-sm font-semibold uppercase tracking-wide text-red-600 dark:text-red-400">Pilih Jenis Akun</p>
            <h2 class="text-2xl font-bold text-zinc-900 dark:text-white">Silakan pilih tipe pendaftaran</h2>
            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                Portal web ini diperuntukkan bagi admin dan pengurus koperasi. Untuk anggota koperasi, silakan daftar melalui aplikasi mobile resmi koperasi.
            </p>
        </div>
        <div class="mt-6 flex flex-col gap-3 sm:flex-row">
            <button
                type="button"
                x-on:click="registrationChoice = 'admin'"
                class="w-full rounded-lg bg-red-600 px-2 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-red-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600">
                Daftar sebagai Admin/Pengurus
            </button>
            <button
                type="button"
                x-on:click="window.open('https://play.google.com/store/apps', '_blank')"
                class="w-full rounded-lg border border-red-200 px-4 py-2.5 text-sm font-semibold text-red-600 transition-colors hover:border-red-400 hover:text-red-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600 dark:border-red-900 dark:text-red-400 dark:hover:border-red-600 dark:hover:text-red-300">
                Daftar Anggota via Aplikasi
            </button>
        </div>
    </div>

    <div
        x-show="registrationChoice === 'admin'"
        x-cloak
        class="flex flex-col gap-6">
        <x-auth-header :title="__('Daftar Admin Koperasi')" :description="__('Lengkapi data admin atau pengurus koperasi untuk melanjutkan')" />

        <div class="flex justify-end">
            <button
                type="button"
                x-on:click="registrationChoice = null"
                class="flex items-center gap-2 rounded-md px-3 py-1.5 text-xs font-medium text-zinc-500 transition hover:text-red-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600 dark:text-zinc-400">
                <svg xmlns="http://www.w3.org/2000/svg" class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15.75 19.5 8.25 12l7.5-7.5" />
                </svg>
                Kembali ke pilihan pendaftaran
            </button>
        </div>

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" wire:submit="register" class="flex flex-col gap-6">
            <!-- Name -->
            <flux:input
                wire:model="name"
                :label="__('Name')"
                type="text"
                required
                autofocus
                autocomplete="name"
                :placeholder="__('Full name')" />

            <!-- Email Address -->
            <flux:input
                wire:model="email"
                :label="__('Email address')"
                type="email"
                required
                autocomplete="email"
                placeholder="email@example.com" />

            <!-- Password -->
            <flux:input
                wire:model="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Password')"
                viewable />

            <!-- Confirm Password -->
            <flux:input
                wire:model="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Confirm password')"
                viewable />

            <div class="flex items-center justify-end">
                <flux:button
                    type="submit"
                    variant="primary"
                    class="w-full bg-red-600 text-white hover:bg-red-500"
                    data-test="register-user-button">
                    {{ __('Create account') }}
                </flux:button>
            </div>
        </form>

        <div class="space-x-1 rtl:space-x-reverse text-center text-sm text-zinc-600">
            <span class="text-zinc-700">{{ __('Already have an account?') }}</span>
            <flux:link :href="route('login')" class="text-red-600 hover:text-red-500" wire:navigate>{{ __('Log in') }}</flux:link>
        </div>
    </div>
</div>