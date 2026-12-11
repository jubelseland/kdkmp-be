@php
  $app = config('app.mobile_apps.member');
  $roles = [
    ['Daftar Pengurus', 'Untuk pengurus yang mengelola koperasi.', ['Unduh aplikasi Koperasi Hub', 'Pilih daftar sebagai pengurus', 'Lengkapi data diri dan koperasi']],
    ['Daftar Anggota', 'Untuk anggota yang ingin memantau simpanan dan pinjaman.', ['Unduh aplikasi Koperasi Hub', 'Pilih daftar sebagai anggota', 'Lengkapi data diri Anda']],
  ];
@endphp
<section id="daftar" class="scroll-mt-24 bg-[#f3f8fe] px-4 py-16 sm:py-24" aria-labelledby="daftar-h">
  <div class="mx-auto max-w-6xl">
    <h2 id="daftar-h" class="text-3xl font-extrabold text-[#1d54a0] sm:text-4xl">Pendaftaran</h2>
    <p class="mt-3 max-w-2xl text-lg leading-8 text-slate-600">Pendaftaran dilakukan lewat aplikasi di ponsel. Pilih peran Anda.</p>
    <div class="mt-10 grid gap-5 md:grid-cols-2">
      @foreach($roles as [$title, $lead, $steps])
        <article class="flex flex-col rounded-3xl bg-white p-6 ring-1 ring-sky-100 sm:p-8">
          <h3 class="text-2xl font-extrabold text-[#2872c8]">{{ $title }}</h3>
          <p class="mt-2 text-base leading-7 text-slate-600">{{ $lead }}</p>
          <ol class="mt-6 space-y-3">
            @foreach($steps as $n => $st)
              <li class="flex items-center gap-3 text-base text-slate-700">
                <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-sky-100 text-sm font-bold text-[#1d54a0]">{{ $n + 1 }}</span>{{ $st }}
              </li>
            @endforeach
          </ol>
          <a href="{{ $app }}" target="_blank" rel="noopener" class="mt-8 inline-flex h-12 items-center justify-center gap-2 self-start rounded-full bg-[#2872c8] px-7 text-base font-bold text-white transition-colors hover:bg-[#1f62b4] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2872c8] max-sm:w-full">
            {{ $title }} di Aplikasi
            <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/></svg>
          </a>
        </article>
      @endforeach
    </div>
  </div>
</section>
