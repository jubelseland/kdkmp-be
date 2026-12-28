<?php

use App\Support\AuthPortal;
use Illuminate\Support\Facades\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth')] #[Title('Lupa Kata Sandi')] class extends Component {
    public string $email = '';

    /**
     * Disimpan di mount karena parameter ?portal= hilang saat Livewire update.
     */
    public string $authPortal = '';

    public function mount(): void
    {
        $this->authPortal = AuthPortal::fromRequest();
    }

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

@php
    $kdkmpAuth = $authPortal === 'kdkmp';
    $accentLink = $kdkmpAuth
        ? '!text-red-600 hover:!text-red-700'
        : '!text-[#0b3a6e] hover:!text-[#072845]';
@endphp

<div class="flex flex-col gap-6 text-zinc-900">
    <x-auth-header :title="__('Lupa kata sandi')" :description="__('Masukkan email Anda untuk menerima link reset kata sandi.')" :kdkmp="$kdkmpAuth" />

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
            class="w-full text-white shadow-sm focus-visible:outline-2 focus-visible:outline-offset-2 {{ $kdkmpAuth ? '!bg-red-600 hover:!bg-red-700 focus-visible:outline-red-600' : '!bg-[#0b3a6e] hover:!bg-[#072845] focus-visible:outline-[#0b3a6e]' }}"
            data-test="email-password-reset-link-button">
            {{ __('Kirim link reset kata sandi') }}
        </flux:button>
    </form>

    <div class="space-x-1 rtl:space-x-reverse text-center text-sm text-zinc-600">
        <span class="text-zinc-700">{{ __('Atau kembali ke') }}</span>
        <flux:link :href="\App\Support\AuthPortal::loginUrl($authPortal)" class="{{ $accentLink }}" wire:navigate>{{ __('halaman masuk') }}</flux:link>
    </div>
</div>