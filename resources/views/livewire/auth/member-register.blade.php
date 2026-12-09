<?php

use App\Models\Cooperative;
use App\Models\Member;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth.asn')] #[Title('Daftar Anggota')] class extends Component {
    public int $step = 1;

    /** @var 'next'|'prev' */
    public string $direction = 'next';

    public string $name = '';

    public string $nik = '';

    public string $email = '';

    public string $phone = '';

    public string $gender = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $cooperative_id = '';

    public array $cooperativeOptions = [];

    public function mount(): void
    {
        $this->cooperativeOptions = Cooperative::query()
            ->orderBy('name')
            ->pluck('name', 'id')
            ->mapWithKeys(fn ($name, $id) => [(string) $id => $name])
            ->toArray();

        if (count($this->cooperativeOptions) === 1) {
            $this->cooperative_id = (string) array_key_first($this->cooperativeOptions);
        }
    }

    public function nextStep(): void
    {
        $this->validateStepOne();
        $this->direction = 'next';
        $this->step = 2;
    }

    public function prevStep(): void
    {
        $this->direction = 'prev';
        $this->step = 1;
    }

    public function goToStep(int $target): void
    {
        if ($target < 1 || $target > 2 || $target === $this->step) {
            return;
        }

        if ($target > $this->step) {
            $this->validateStepOne();
            $this->direction = 'next';
        } else {
            $this->direction = 'prev';
        }

        $this->step = $target;
    }

    protected function validateStepOne(): void
    {
        $this->validate([
            'nik' => [
                'required',
                'string',
                'digits:16',
                Rule::unique('members', 'nik')->where(
                    fn ($q) => $q->where('cooperative_id', (int) $this->cooperative_id)
                ),
            ],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20'],
            'gender' => ['required', 'in:male,female'],
            'cooperative_id' => ['required', 'exists:cooperatives,id'],
        ], [
            'nik.digits' => 'NIK harus 16 digit.',
            'nik.unique' => 'NIK sudah terdaftar di koperasi ini.',
            'gender.required' => 'Jenis kelamin wajib dipilih.',
        ]);
    }

    public function register(): void
    {
        $this->step = 2;

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'nik' => [
                'required',
                'string',
                'digits:16',
                Rule::unique('members', 'nik')->where(
                    fn ($q) => $q->where('cooperative_id', (int) $this->cooperative_id)
                ),
            ],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20'],
            'gender' => ['required', 'in:male,female'],
            'cooperative_id' => ['required', 'exists:cooperatives,id'],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ], [
            'nik.digits' => 'NIK harus 16 digit.',
            'nik.unique' => 'NIK sudah terdaftar di koperasi ini.',
            'gender.required' => 'Jenis kelamin wajib dipilih.',
        ]);

        DB::transaction(function () use ($validated): void {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'cooperative_id' => (int) $validated['cooperative_id'],
                'status' => User::STATUS_PENDING,
            ]);

            Member::create([
                'cooperative_id' => (int) $validated['cooperative_id'],
                'user_id' => $user->id,
                'nik' => $validated['nik'],
                'full_name' => $validated['name'],
                'phone' => $validated['phone'],
                'gender' => $validated['gender'],
                'membership_status' => 'pending',
                'join_date' => now()->toDateString(),
            ]);

            event(new Registered($user));
        });

        Session::flash('status', 'Pendaftaran anggota berhasil dikirim. Tunggu verifikasi pengurus.');

        $this->redirectRoute('login', navigate: true);
    }
}; ?>

@php
    $steps = [
        1 => 'Data diri',
        2 => 'Kata sandi',
    ];
@endphp

<div class="flex flex-col gap-4 text-zinc-900">
    <style>
        @keyframes asn-step-in-next {
            from { opacity: 0; transform: translateX(18px); }
            to { opacity: 1; transform: translateX(0); }
        }
        @keyframes asn-step-in-prev {
            from { opacity: 0; transform: translateX(-18px); }
            to { opacity: 1; transform: translateX(0); }
        }
        .asn-step-panel-next {
            animation: asn-step-in-next 0.28s cubic-bezier(0.22, 1, 0.36, 1) both;
        }
        .asn-step-panel-prev {
            animation: asn-step-in-prev 0.28s cubic-bezier(0.22, 1, 0.36, 1) both;
        }
        @media (prefers-reduced-motion: reduce) {
            .asn-step-panel-next,
            .asn-step-panel-prev {
                animation: none;
            }
        }
    </style>

    <x-auth-header
        title="Daftar sebagai Anggota"
        description="Isi data diri ASN/pegawai untuk pengajuan keanggotaan KPRI KORPRI Banten."
        :asn="true"
        :kdkmp="false" />

    <x-auth-session-status class="text-center text-green-700" :status="session('status')" />

    <nav aria-label="Langkah pendaftaran" class="rounded-2xl bg-slate-100/90 p-1.5 shadow-sm">
        <ol class="grid grid-cols-2 gap-1">
            @foreach ($steps as $num => $label)
                <li>
                    <button
                        type="button"
                        wire:click="goToStep({{ $num }})"
                        @class([
                            'flex w-full items-center justify-center gap-2 rounded-xl px-3 py-2.5 text-sm font-semibold transition duration-200',
                            'bg-white text-[#2872c8] shadow-sm' => $step === $num,
                            'text-zinc-500 hover:text-zinc-700' => $step !== $num,
                        ])
                        @if ($step === $num) aria-current="step" @endif>
                        <span @class([
                            'inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold transition',
                            'bg-[#2872c8] text-white' => $step === $num,
                            'bg-[#c9a227] text-[#1d54a0]' => $step !== $num && $step > $num,
                            'bg-zinc-200 text-zinc-500' => $step !== $num && $step < $num,
                        ])>
                            @if ($step > $num)
                                ✓
                            @else
                                {{ $num }}
                            @endif
                        </span>
                        <span>{{ $label }}</span>
                    </button>
                </li>
            @endforeach
        </ol>
    </nav>

    <form
        method="POST"
        @if ($step === 1)
            wire:submit.prevent="nextStep"
        @else
            wire:submit="register"
        @endif
        class="flex flex-col gap-3.5">

        <div
            wire:key="register-step-{{ $step }}-{{ $direction }}"
            @class([
                'asn-step-panel-next' => $direction === 'next',
                'asn-step-panel-prev' => $direction === 'prev',
            ])>

            @if ($step === 1)
                <div class="grid gap-3.5 sm:grid-cols-2">
                    <flux:input wire:model="nik" label="NIK / NIP identitas" type="text" required autofocus inputmode="numeric" maxlength="16" placeholder="16 digit NIK" />
                    <flux:input wire:model="name" label="Nama lengkap" type="text" required autocomplete="name" placeholder="Nama sesuai KTP" />
                    <flux:input wire:model="email" label="Alamat email" type="email" required autocomplete="email" placeholder="email@example.com" />
                    <flux:input wire:model="phone" label="Nomor WhatsApp / HP" type="tel" required autocomplete="tel" placeholder="08xxxxxxxxxx" />
                </div>

                <div class="mt-3.5">
                    <flux:radio.group wire:model="gender" label="Jenis kelamin" required>
                        <flux:radio value="male" label="Laki-laki" />
                        <flux:radio value="female" label="Perempuan" />
                    </flux:radio.group>
                </div>

                @if (count($cooperativeOptions) > 1)
                    <div class="mt-3.5">
                        <flux:select wire:model="cooperative_id" label="Koperasi" required>
                            <option value="">Pilih koperasi</option>
                            @foreach ($cooperativeOptions as $id => $label)
                                <option value="{{ $id }}">{{ $label }}</option>
                            @endforeach
                        </flux:select>
                    </div>
                @else
                    <input type="hidden" wire:model="cooperative_id" />
                @endif
            @else
                <flux:input wire:model="password" label="Kata sandi" type="password" required autofocus autocomplete="new-password" viewable />
                <div class="mt-3.5">
                    <flux:input wire:model="password_confirmation" label="Konfirmasi kata sandi" type="password" required autocomplete="new-password" viewable />
                </div>
            @endif
        </div>

        <div class="mt-1 flex items-center justify-between gap-3">
            @if ($step > 1)
                <button
                    type="button"
                    wire:click="prevStep"
                    class="inline-flex items-center justify-center rounded-lg border border-zinc-200 bg-white px-4 py-2.5 text-sm font-semibold text-zinc-700 transition hover:bg-zinc-50">
                    ← Kembali
                </button>
            @else
                <span></span>
            @endif

            @if ($step === 1)
                <button
                    type="submit"
                    class="inline-flex items-center justify-center rounded-lg bg-[#2872c8] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#1f62b4] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#c9a227]"
                    wire:loading.attr="disabled"
                    wire:target="nextStep">
                    <span wire:loading.remove wire:target="nextStep">Lanjut →</span>
                    <span wire:loading wire:target="nextStep">Memeriksa...</span>
                </button>
            @else
                <button
                    type="submit"
                    class="inline-flex items-center justify-center rounded-lg bg-[#2872c8] px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#1f62b4] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#c9a227]"
                    wire:loading.attr="disabled"
                    wire:target="register">
                    <span wire:loading.remove wire:target="register">Kirim pendaftaran</span>
                    <span wire:loading wire:target="register">Mengirim...</span>
                </button>
            @endif
        </div>
    </form>

    <p class="text-center text-sm text-zinc-600">
        Sudah punya akun?
        <a href="{{ route('login') }}" class="font-semibold text-[#2872c8] hover:text-[#1f62b4]" wire:navigate>Masuk</a>
    </p>
</div>
