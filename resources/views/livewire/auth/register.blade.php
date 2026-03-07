<?php

use App\Models\User;
use App\Models\Cooperative;
use App\Filament\Superadmin\Resources\AdminVerifications\AdminVerificationResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Str;

new #[Layout('components.layouts.auth.split')] class extends Component {
    public string $name = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';
    public string $cooperative_id = '';
    public string $role_id = '';
    public array $cooperativeOptions = [];
    public array $roleOptions = [];
    public string $cooperativeSearch = '';
    public string $roleSearch = '';

    /**
     * Seed dropdown options.
     */
    public function mount(): void
    {
        $this->cooperativeOptions = Cooperative::query()
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();

        // Gunakan withoutGlobalScopes agar global roles (team_id = NULL atau 0)
        // selalu muncul meski tidak ada team context (unauthenticated request).
        $this->roleOptions = Role::withoutGlobalScopes()
            ->whereNull('team_id')
            ->orderBy('name')
            ->get()
            ->reject(fn(Role $role) => Str::lower($role->name) === 'super_admin')
            ->reject(fn(Role $role) => Str::lower($role->name) === 'panel_user')
            ->pluck('name', 'id')
            ->toArray();
    }

    public function getFilteredCooperativeOptionsProperty(): array
    {
        return $this->filterOptions($this->cooperativeOptions, $this->cooperativeSearch);
    }

    public function getFilteredRoleOptionsProperty(): array
    {
        return $this->filterOptions($this->roleOptions, $this->roleSearch);
    }

    protected function filterOptions(array $options, string $term): array
    {
        $term = trim(Str::lower($term));

        if ($term === '') {
            return $options;
        }

        return collect($options)
            ->filter(fn($label) => Str::contains(Str::lower($label), $term))
            ->toArray();
    }

    /**
     * Handle an incoming registration request.
     */
    public function register(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:' . User::class],
            'cooperative_id' => ['required', 'exists:cooperatives,id'],
            'role_id' => ['required', 'exists:roles,id'],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ]);

        $roleId = (int) $validated['role_id'];
        unset($validated['role_id']);

        $validated['password'] = Hash::make($validated['password']);
        $validated['cooperative_id'] = (int) $validated['cooperative_id'];
        $validated['status'] = User::STATUS_PENDING;

        event(new Registered(($user = User::create($validated))));

        // Assign role menggunakan direct DB insert untuk menghindari interferensi
        // Spatie global scope (roles di DB punya team_id = NULL).
        // Gunakan team_id = 0 agar konsisten dengan arsitektur global roles
        // dan agar User::roles() menemukannya di semua context tenant.
        DB::table(config('permission.table_names.model_has_roles'))->insert([
            'role_id'    => $roleId,
            'model_type' => $user->getMorphClass(),
            'model_id'   => $user->id,
            'team_id'    => 0,
        ]);

        // Flush permission cache agar perubahan langsung berlaku
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        // Kirim notifikasi ke superadmin bahwa ada pengajuan admin koperasi baru.
        try {
            $cooperativeName = Cooperative::query()
                ->whereKey($validated['cooperative_id'])
                ->value('name') ?? 'Koperasi';
            $roleName = Role::withoutGlobalScopes()
                ->whereKey($roleId)
                ->value('name') ?? 'Admin Koperasi';

            $superadmins = User::query()
                ->whereNull('cooperative_id')
                ->where('status', User::STATUS_APPROVED)
                ->get(['id', 'name', 'email']);

            foreach ($superadmins as $superadmin) {
                Notification::make()
                    ->title('Pengajuan Admin Koperasi Baru')
                    ->icon('heroicon-o-user-plus')
                    ->warning()
                    ->body("{$user->name} ({$roleName}) dari {$cooperativeName} menunggu verifikasi.")
                    ->actions([
                        Action::make('verify')
                            ->label('Verifikasi Sekarang')
                            ->icon('heroicon-o-check-badge')
                            ->color('warning')
                            ->url(AdminVerificationResource::getUrl(panel: 'superadmin'))
                            ->button()
                            ->markAsRead(),
                    ])
                    ->sendToDatabase($superadmin, isEventDispatched: true);
            }
        } catch (\Throwable $exception) {
            Log::error('Gagal kirim notifikasi pengajuan admin koperasi ke superadmin: ' . $exception->getMessage());
        }

        Session::flash('status', 'Pengajuan registrasi berhasil dikirim. Tunggu persetujuan admin.');

        $this->reset([
            'name',
            'email',
            'password',
            'password_confirmation',
            'cooperative_id',
            'role_id',
            'cooperativeSearch',
            'roleSearch',
        ]);

        $this->redirectRoute('login', navigate: true);
    }
}; ?>

<div
    x-data="{ registrationChoice: null }"
    class="flex flex-col gap-6">
    <div
        x-show="registrationChoice === null"
        x-cloak
        class="mx-auto w-full max-w-4xl space-y-6">
        <x-auth-header
            title="Pilih Jenis Registrasi"
            description="Sesuaikan tipe pendaftaran dengan peran Anda di Aplikasi KDKMP Kab. Tangerang." />

        <div class="mt-6 flex flex-col gap-3">
            <button
                type="button"
                x-on:click="registrationChoice = 'admin'"
                class="rounded-2xl border border-red-200 bg-white px-4 py-4 text-left shadow-sm transition hover:border-red-400 hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600">
                <p class="text-sm font-semibold text-red-600">Admin / Pengurus & Pengawas</p>
                <p class="mt-1 text-xs text-zinc-500">Mengelola operasional dan laporan koperasi.</p>
            </button>

            <button
                type="button"
                x-on:click="window.open('https://s.id/KDKMP-App', '_blank')"
                class="rounded-2xl border border-zinc-200 bg-zinc-50 px-4 py-4 text-left shadow-sm transition hover:border-red-200 hover:bg-white hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600">
                <p class="text-sm font-semibold text-zinc-700">Anggota Koperasi</p>
                <p class="mt-1 text-xs text-zinc-500">Daftar via aplikasi mobile resmi</p>
            </button>

            <button
                type="button"
                x-on:click="window.open('https://s.id/KDKMP-Kurir', '_blank')"
                class="rounded-2xl border border-zinc-200 bg-zinc-50 px-4 py-4 text-left shadow-sm transition hover:border-red-200 hover:bg-white hover:shadow-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600">
                <p class="text-sm font-semibold text-zinc-700">Mitra Kurir</p>
                <p class="mt-1 text-xs text-zinc-500">Hubungi admin koperasi untuk proses aktivasi.</p>
            </button>
        </div>

        <div class="mt-6 flex items-center gap-2 text-xs text-zinc-500">
            <span class="h-px flex-1 bg-zinc-200"></span>
            <span>Sudah punya akun admin?</span>
            <a
                href="{{ route('login') }}"
                class="text-red-600 hover:text-red-500 font-semibold"
                wire:navigate>
                Masuk ke akun admin
            </a>
            <span class="h-px flex-1 bg-zinc-200"></span>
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
            <!-- Cooperative -->
            <div class="space-y-3 relative" x-data="{ open: false }">
                <flux:label>Koperasi</flux:label>

                <button
                    type="button"
                    x-on:click="open = !open"
                    class="flex w-full items-center justify-between rounded-xl border border-zinc-200 bg-white px-4 py-2.5 text-left text-sm text-zinc-800 transition hover:border-red-400 focus-visible:outline-none"
                    x-bind:class="open ? 'border-red-400 ring-2 ring-red-100 shadow-sm' : 'shadow-xs'">
                    <span class="truncate">
                        {{ $cooperativeOptions[$cooperative_id] ?? __('Pilih koperasi') }}
                    </span>
                    <flux:icon.chevron-up-down class="size-4 shrink-0 text-zinc-400" />
                </button>

                <div
                    x-cloak
                    x-show="open"
                    x-transition
                    x-on:click.outside="open = false"
                    class="absolute z-20 mt-1 w-full overflow-hidden rounded-2xl border border-red-100 bg-white shadow-2xl">
                    <div class="border-b border-red-50/80 bg-red-50/40 p-3">
                        <flux:input
                            wire:model.live.debounce.200ms="cooperativeSearch"
                            :placeholder="__('Cari koperasi...')"
                            icon="magnifying-glass"
                            class="bg-white/90" />
                    </div>

                    <div class="max-h-60 overflow-y-auto divide-y divide-zinc-100">
                        @forelse ($this->filteredCooperativeOptions as $id => $coopName)
                        @php
                        $selected = (string) $cooperative_id === (string) $id;
                        @endphp
                        <button
                            type="button"
                            wire:key="coop-option-{{ $id }}"
                            wire:click="$set('cooperative_id', '{{ $id }}')"
                            x-on:click="open = false"
                            class="flex w-full items-center justify-between px-4 py-2.5 text-left text-sm transition hover:bg-red-50 {{ $selected ? 'bg-red-50/80 text-red-600 font-semibold' : 'text-zinc-700' }}">
                            <span class="truncate">{{ $coopName }}</span>
                            @if ($selected)
                            <flux:icon.check class="size-4 text-red-600" />
                            @endif
                        </button>
                        @empty
                        <p class="px-4 py-3 text-sm text-zinc-500">
                            {{ __('Tidak ada koperasi yang cocok.') }}
                        </p>
                        @endforelse
                    </div>
                </div>

                <flux:error name="cooperative_id" />
            </div>

            <!-- Name -->
            <flux:input
                wire:model="name"
                label="Nama Lengkap"
                type="text"
                required
                autofocus
                autocomplete="name"
                :placeholder="__('Full name')" />

            <!-- Email Address -->
            <flux:input
                wire:model="email"
                label="Alamat Email"
                type="email"
                required
                autocomplete="email"
                placeholder="email@example.com" />

            <!-- Password -->
            <flux:input
                wire:model="password"
                label="Kata Sandi"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Password')"
                viewable />

            <!-- Confirm Password -->
            <flux:input
                wire:model="password_confirmation"
                label="Konfirmasi Kata Sandi"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Confirm password')"
                viewable />

            <!-- Roles -->
            <div class="space-y-3 relative" x-data="{ open: false }">
                <flux:label>Jabatan</flux:label>

                <button
                    type="button"
                    x-on:click="open = !open"
                    class="flex w-full items-center justify-between rounded-xl border border-zinc-200 bg-white px-4 py-2.5 text-left text-sm text-zinc-800 transition hover:border-red-400 focus-visible:outline-none"
                    x-bind:class="open ? 'border-red-400 ring-2 ring-red-100 shadow-sm' : 'shadow-xs'">
                    <span class="truncate">
                        {{ $roleOptions[$role_id] ?? 'Pilih jabatan...' }}
                    </span>
                    <flux:icon.chevron-up-down class="size-4 shrink-0 text-zinc-400" />
                </button>

                <div
                    x-cloak
                    x-show="open"
                    x-transition
                    x-on:click.outside="open = false"
                    class="absolute z-20 bottom-full mb-1 w-full overflow-hidden rounded-2xl border border-red-100 bg-white shadow-2xl">
                    <div class="border-b border-red-50/80 bg-red-50/40 p-3">
                        <flux:input
                            wire:model.live.debounce.200ms="roleSearch"
                            placeholder="Cari jabatan..."
                            icon="magnifying-glass"
                            class="bg-white/90" />
                    </div>

                    <div class="max-h-60 overflow-y-auto divide-y divide-zinc-100">
                        @forelse ($this->filteredRoleOptions as $id => $roleName)
                        @php
                        $selected = (string) $role_id === (string) $id;
                        @endphp
                        <button
                            type="button"
                            wire:key="role-option-{{ $id }}"
                            wire:click="$set('role_id', '{{ $id }}')"
                            x-on:click="open = false"
                            class="flex w-full items-center justify-between px-4 py-2.5 text-left text-sm transition hover:bg-red-50 {{ $selected ? 'bg-red-50/80 text-red-600 font-semibold' : 'text-zinc-700' }}">
                            <span class="truncate">{{ $roleName }}</span>
                            @if ($selected)
                            <flux:icon.check class="size-4 text-red-600" />
                            @endif
                        </button>
                        @empty
                        <p class="px-4 py-3 text-sm text-zinc-500">
                            Tidak ada jabatan yang cocok.
                        </p>
                        @endforelse
                    </div>
                </div>

                <flux:error name="role_id" />
            </div>

            <div class="flex items-center justify-end">
                <flux:button
                    type="submit"
                    variant="primary"
                    class="w-full bg-red-600 text-white hover:bg-red-500"
                    data-test="register-user-button">
                    {{ __('Daftar') }}
                </flux:button>
            </div>
        </form>

        <div class="space-x-1 rtl:space-x-reverse text-center text-sm text-zinc-600">
            <span class="text-zinc-700">{{ __('Sudah punya akun?') }}</span>
            <flux:link :href="route('login')" class="text-red-600 hover:text-red-500" wire:navigate>{{ __('Masuk ke akun admin') }}</flux:link>
        </div>
    </div>
</div>