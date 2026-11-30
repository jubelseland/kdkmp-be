<x-layouts.auth title="Konfirmasi Kata Sandi">
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="__('Konfirmasi Kata Sandi')"
            :description="__('Ini area aman aplikasi. Konfirmasi kata sandi Anda untuk melanjutkan.')" />

        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('password.confirm.store') }}" class="flex flex-col gap-6">
            @csrf

            <flux:input
                name="password"
                :label="__('Kata Sandi')"
                type="password"
                required
                autocomplete="current-password"
                :placeholder="__('Kata Sandi')"
                viewable />

            <flux:button
                variant="primary"
                type="submit"
                class="w-full !bg-[#A72283] text-white shadow-sm hover:!bg-[#400D31] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#A72283]"
                data-test="confirm-password-button">
                {{ __('Konfirmasi') }}
            </flux:button>
        </form>
    </div>
</x-layouts.auth>