@php
$steps = [
    [
        'title' => 'Daftar akun',
        'body' => 'Mulai dari tombol Daftar Anggota. Siapkan NIP/NIK dan data kepegawaian di lingkungan Pemprov Banten.',
        'prep' => ['NIP atau NIK Anda', 'Data kepegawaian & unit kerja', 'Nomor HP yang aktif'],
    ],
    [
        'title' => 'Lengkapi berkas',
        'body' => 'Unggah dokumen yang diminta pengurus (identitas, surat keterangan, dan kelengkapan lain sesuai ketentuan).',
        'prep' => ['Foto atau scan identitas', 'Surat keterangan', 'Kelengkapan lain sesuai ketentuan'],
    ],
    [
        'title' => 'Verifikasi pengurus',
        'body' => 'Tim koperasi meninjau data. Status pendaftaran dapat dipantau setelah akun aktif.',
        'prep' => ['Data diperiksa pengurus', 'Status dapat dipantau di akun Anda', 'Anda cukup menunggu hasilnya'],
    ],
    [
        'title' => 'Aktif & ajukan layanan',
        'body' => 'Setelah disetujui, Anda dapat mengajukan simpan pinjam atau layanan lain melalui aplikasi maupun sekretariat.',
        'prep' => ['Ajukan simpan pinjam', 'Pantau simpanan lewat aplikasi', 'Atau datang langsung ke sekretariat'],
    ],
];
$total = count($steps);
@endphp

<section
  class="relative isolate overflow-x-clip bg-[#0b3a6e] text-white"
  id="alur"
  x-data="registrationStickySteps({{ $total }})"
  x-init="init()">
  {{-- Ornamen KORPRI satu tone di sudut layar. Holder menempel mengikuti gulir; overflow-clip (bukan hidden) agar sticky panggung tidak putus. --}}
  <div class="pointer-events-none absolute inset-0 -z-10 overflow-clip" aria-hidden="true">
    <div class="sticky top-0 h-screen overflow-clip">
      <img src="{{ asset('assets/images/ornamen-korpri.webp') }}" alt="" width="1000" height="989" loading="lazy"
        class="absolute -bottom-24 -right-24 w-[26rem] max-w-none opacity-50 sm:w-[34rem] lg:-bottom-40 lg:-right-24 lg:w-[44rem]">
      <img src="{{ asset('assets/images/ornamen-korpri.webp') }}" alt="" width="1000" height="989" loading="lazy"
        class="absolute -left-28 -top-28 hidden w-[28rem] max-w-none rotate-180 opacity-40 lg:block">
    </div>
  </div>
  <div class="mx-auto max-w-7xl px-6 pt-16 lg:px-8 lg:pt-24">
    <div data-reveal class="mx-auto max-w-3xl text-center">
      <h2 class="text-lg font-semibold leading-7 text-[#e8d48b]">Alur Pendaftaran</h2>
      <p class="mt-2 text-3xl font-bold tracking-tight sm:text-5xl">
        Empat langkah menjadi anggota
      </p>
      <p class="mt-6 text-lg leading-8 text-slate-200 sm:text-xl">
        Gulir pelan ke bawah. Tiap langkah muncul satu per satu, lengkap dengan apa yang perlu Anda siapkan.
      </p>
    </div>

    {{-- Mobile / tablet: daftar vertikal dengan garis penghubung --}}
    <ol class="relative mt-12 space-y-6 pb-4 lg:hidden">
      <span class="absolute bottom-6 left-[1.65rem] top-6 w-px bg-white/15" aria-hidden="true"></span>
      @foreach($steps as $index => $step)
      <li class="relative pl-16" data-reveal>
        <span class="absolute left-0 top-0 flex h-[3.3rem] w-[3.3rem] items-center justify-center rounded-full bg-[#c9a227] text-xl font-bold text-[#072845] shadow-[0_0_0_6px_#0b3a6e]">
          {{ $index + 1 }}
        </span>
        <div class="rounded-2xl border border-white/10 bg-white/5 p-5">
          <h3 class="text-xl font-semibold">{{ $step['title'] }}</h3>
          <p class="mt-2 text-base leading-7 text-slate-200">{{ $step['body'] }}</p>
          <ul class="mt-4 space-y-2 border-t border-white/10 pt-4 text-base text-slate-100">
            @foreach($step['prep'] as $item)
            <li class="flex items-start gap-3">
              <svg class="mt-1 h-4 w-4 shrink-0 text-[#e8d48b]" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
              {{ $item }}
            </li>
            @endforeach
          </ul>
        </div>
      </li>
      @endforeach
    </ol>

    <div data-reveal class="mt-10 pb-16 text-center lg:hidden">
      <a href="{{ route('register') }}"
        class="inline-flex min-h-12 items-center justify-center rounded-lg bg-[#c9a227] px-8 py-3 text-lg font-semibold text-[#072845] transition hover:bg-[#e8d48b]">
        Mulai Daftar
      </a>
    </div>
  </div>

  {{-- Desktop: panggung menempel (sticky), progres mengikuti gulir --}}
  <div
    class="relative hidden lg:block"
    x-ref="track"
    style="height: calc(100vh - 9rem + {{ $total }} * 75vh);">
    <div
      class="sticky top-28 mx-auto flex h-[calc(100vh-9rem)] min-h-[34rem] max-w-7xl items-center px-8"
      x-ref="stage">
      <div class="grid w-full grid-cols-[minmax(0,0.85fr)_minmax(0,1.15fr)] items-center gap-20">

        {{-- Kiri: daftar langkah + rel progres --}}
        <div>
          <div class="relative">
            <span class="absolute bottom-8 left-[1.65rem] top-8 w-0.5 rounded-full bg-white/15" aria-hidden="true"></span>
            <span
              class="absolute left-[1.65rem] top-8 w-0.5 origin-top rounded-full bg-[#c9a227]"
              style="bottom: 2rem; transform: scaleY(var(--steps-p, 0));"
              aria-hidden="true"
              data-rail></span>

            <ol class="relative space-y-3">
              @foreach($steps as $index => $step)
              <li>
                <button
                  type="button"
                  class="group flex w-full items-center gap-5 rounded-2xl px-0 py-3 pr-5 text-left transition-colors duration-300"
                  :class="active === {{ $index }} ? 'bg-white/10' : 'hover:bg-white/5'"
                  :aria-current="active === {{ $index }} ? 'step' : null"
                  @click="scrollToStep({{ $index }})">
                  <span
                    class="relative flex h-[3.3rem] w-[3.3rem] shrink-0 items-center justify-center rounded-full text-xl font-bold shadow-[0_0_0_6px_#0b3a6e] transition-all duration-300"
                    :class="active >= {{ $index }} ? 'scale-100 bg-[#c9a227] text-[#072845]' : 'scale-90 bg-[#16497f] text-slate-300'">
                    <span x-show="active <= {{ $index }}">{{ $index + 1 }}</span>
                    <svg x-show="active > {{ $index }}" x-cloak class="h-6 w-6" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                  </span>
                  <span
                    class="text-2xl font-semibold leading-tight transition-colors duration-300"
                    :class="active === {{ $index }} ? 'text-white' : 'text-slate-300/70 group-hover:text-slate-200'">
                    {{ $step['title'] }}
                  </span>
                </button>
              </li>
              @endforeach
            </ol>
          </div>

          <div class="mt-10">
            <a href="{{ route('register') }}"
              class="inline-flex min-h-12 items-center justify-center rounded-lg bg-[#c9a227] px-8 py-3 text-lg font-semibold text-[#072845] transition hover:bg-[#e8d48b]">
              Mulai Daftar
            </a>
          </div>
        </div>

        {{-- Kanan: kartu langkah, di-scrub mengikuti posisi gulir --}}
        <div class="relative h-[30rem]">
          <span
            class="pointer-events-none absolute -bottom-6 right-0 select-none text-[11rem] font-black leading-none text-white/[0.04]"
            aria-hidden="true"
            x-text="String(active + 1).padStart(2, '0')"></span>

          @foreach($steps as $index => $step)
          <article
            class="absolute inset-0 flex flex-col justify-center will-change-[opacity,transform]"
            data-step-card
            data-step-index="{{ $index }}"
            @if($index > 0) style="opacity: 0;" @endif
            :aria-hidden="active === {{ $index }} ? 'false' : 'true'">
            <p class="text-base font-semibold uppercase tracking-wider text-[#e8d48b]">
              Langkah {{ $index + 1 }} dari {{ $total }}
            </p>
            <h3 class="mt-3 text-5xl font-bold tracking-tight">{{ $step['title'] }}</h3>
            <p class="mt-5 max-w-xl text-xl leading-9 text-slate-100">{{ $step['body'] }}</p>

            <ul class="mt-8 max-w-xl space-y-3 rounded-3xl border border-white/10 bg-white/[0.06] p-6 backdrop-blur-sm">
              <li class="text-sm font-semibold uppercase tracking-wider text-slate-300">
                {{ $index <= 1 ? 'Yang perlu disiapkan' : ($index === 3 ? 'Yang bisa Anda lakukan' : 'Yang terjadi di langkah ini') }}
              </li>
              @foreach($step['prep'] as $item)
              <li class="flex items-center gap-4 text-lg text-white">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#c9a227]/20 text-[#e8d48b]">
                  <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                </span>
                {{ $item }}
              </li>
              @endforeach
            </ul>
          </article>
          @endforeach
        </div>
      </div>
    </div>
  </div>
</section>
