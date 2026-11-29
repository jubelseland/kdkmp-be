<?php

use Illuminate\Support\Facades\Password;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth')] class extends Component {
    public string $email = '';

    /**
     * Send a password reset link to the provided email address.
     */
    public function sendPasswordResetLink(): void
    {
        $this->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        Password::sendResetLink($this->only('email'));

        session()->flash('status', __('Jika akun terdaftar, link reset kata sandi akan dikirim.'));
    }
}; ?>

<div class="flex flex-col gap-6 text-zinc-900">
    <x-auth-header :title="__('Lupa kata sandi')" :description="__('Masukkan email Anda untuk menerima link reset kata sandi.')" />

    <!-- Session Status -->
    <x-auth-session-status class="text-center text-zinc-700" :status="session('status')" />

    <form method="POST" wire:submit="sendPasswordResetLink" class="flex flex-col gap-6">
        <!-- Email Address -->
        <flux:input
            wire:model="email"
            :label="__('Alamat Email')"
            label-class="text-zinc-900"
            type="email"
            required
            autofocus
            placeholder="email@example.com" />

        <flux:button
            variant="primary"
            type="submit"
            class="w-full bg-red-600 text-white shadow-sm hover:bg-red-500 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600"
            data-test="email-password-reset-link-button">
            {{ __('Kirim link reset kata sandi') }}
        </flux:button>
    </form>

    <div class="space-x-1 rtl:space-x-reverse text-center text-sm text-zinc-600">
        <span class="text-zinc-700">{{ __('Atau kembali ke') }}</span>
        <flux:link :href="route('login')" class="text-red-600 hover:text-red-500" wire:navigate>{{ __('halaman masuk') }}</flux:link>
    </div>
</div>