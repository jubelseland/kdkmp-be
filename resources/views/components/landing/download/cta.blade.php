<section class="overflow-visible bg-slate-50" id="unduh">
  <div class="mx-auto max-w-7xl overflow-visible px-4 py-16 sm:px-6 sm:py-24 lg:px-8">
    <div class="relative overflow-visible rounded-[1.75rem] bg-[#072845] shadow-xl sm:rounded-[2rem]">
      <div
        class="pointer-events-none absolute inset-0 rounded-[1.75rem] bg-[radial-gradient(ellipse_at_top_left,_rgba(201,162,39,0.16),_transparent_55%)] sm:rounded-[2rem]"
        aria-hidden="true"></div>

      {{-- Panggung: dipotong oleh sudut kartu (kanan & bawah), HP tetap boleh keluar di atas --}}
      <div class="pointer-events-none absolute inset-0 overflow-hidden rounded-[1.75rem] sm:rounded-[2rem]" aria-hidden="true">
        <img
          src="{{ asset('assets/images/beton-img.png') }}"
          alt=""
          width="1839"
          height="855"
          class="absolute -bottom-[6%] left-1/2 w-[112%] max-w-none -translate-x-1/2 select-none drop-shadow-[0_14px_24px_rgba(0,0,0,0.4)] lg:-right-[2%] lg:-bottom-[25%] lg:left-auto lg:w-[54%] lg:translate-x-0"
          loading="lazy"
          decoding="async">
      </div>

      <div class="relative z-10 grid lg:grid-cols-2">
        <div data-reveal class="px-6 py-12 text-center sm:px-10 sm:py-14 lg:px-14 lg:py-20 lg:pr-8 lg:text-left">
          <h2 class="text-3xl font-bold tracking-tight text-white sm:text-4xl">
            Pusat layanan digital untuk anggota KPRI
          </h2>
          <p class="mx-auto mt-5 max-w-xl text-base leading-7 text-slate-200 sm:text-lg sm:leading-8 lg:mx-0">
            Pantau simpanan, cek status keanggotaan, dan akses pengumuman koperasi dari aplikasi mobile. Daftar dulu di web, lalu lanjut kelola lewat app.
          </p>

          <div class="mt-8 flex flex-col items-center gap-3 sm:flex-row sm:justify-center lg:justify-start">
            <a href="{{ route('register') }}"
              class="inline-flex h-12 items-center justify-center rounded-md bg-[#c9a227] px-6 text-base font-semibold text-[#072845] transition hover:bg-[#e8d48b]">
              Daftar Anggota
            </a>
            <x-landing.download.play-store-badge
              :href="config('app.mobile_apps.member')"
              size="md"
              loading="lazy"
              label="Unduh aplikasi anggota di Google Play"
            />
          </div>
        </div>

        {{-- Ruang untuk mock di bawah teks (mobile) / di kanan (desktop) --}}
        <div class="h-[440px] lg:h-[500px]" aria-hidden="true"></div>
      </div>

      {{-- HP: tinggi mengikuti kartu, HP belakang sedikit keluar di atas kartu --}}
      <div
        data-reveal data-reveal-delay="150"
        class="pointer-events-none absolute inset-x-0 bottom-0 z-20 h-[440px] lg:inset-y-0 lg:left-auto lg:right-0 lg:h-auto lg:w-[54%]"
        role="img"
        aria-label="Tampilan ilustrasi aplikasi KPRI Mobile: beranda anggota dengan ringkasan simpanan, dan daftar pengumuman koperasi.">

        {{-- HP belakang: pengumuman (di belakang HP depan) --}}
        <x-landing.download.phone-frame
          side="right"
          class="absolute bottom-[22%] right-[2%] z-10 h-[82%] [transform:perspective(1400px)_rotateY(-9deg)] lg:right-[16%]">
<div class="bg-[#0b3a6e] px-[6cqw] pb-[5cqw] pt-[12.5cqw]">
        <p class="text-[4cqw] font-medium text-[#e8d48b]">KPRI Mobile</p>
        <p class="mt-[0.8cqw] text-[7.4cqw] font-bold leading-none text-white">Pengumuman</p>
      </div>

      <div class="space-y-[3cqw] px-[4.5cqw] pt-[4cqw]">
        @foreach([
          ['Terbaru', 'Rapat Anggota Tahunan', 'Undangan dan bahan rapat untuk seluruh anggota.'],
          [null, 'Pendaftaran anggota baru', 'Daftar lewat web, pantau statusnya di aplikasi.'],
          [null, 'Layanan pengadaan', 'Pengajuan pengadaan barang dan jasa melalui koperasi.'],
          [null, 'Info simpan pinjam', 'Ketentuan terbaru dari pengurus koperasi.'],
          [null, 'Kepemilikan kendaraan', 'Skema kepemilikan kendaraan melalui koperasi.'],
        ] as [$badge, $title, $text])
        <div class="rounded-[4cqw] bg-white p-[3.5cqw] shadow-sm ring-1 ring-slate-200">
          @if($badge)
          <span class="inline-block rounded-full bg-[#c9a227]/20 px-[2.4cqw] py-[0.6cqw] text-[3.2cqw] font-semibold text-[#8a6d0f]">{{ $badge }}</span>
          @endif
          <p class="{{ $badge ? 'mt-[1.6cqw] ' : '' }}text-[4.6cqw] font-bold leading-tight text-[#0b3a6e]">{{ $title }}</p>
          <p class="mt-[1cqw] text-[3.4cqw] leading-snug text-slate-500">{{ $text }}</p>
        </div>
        @endforeach
      </div>
      <div class="absolute inset-x-0 bottom-0 bg-white/95 pb-[2.4cqw] pt-[2.2cqw] shadow-[0_-1px_0_rgba(15,23,42,0.06)]">
        <div class="flex items-center justify-around px-[4cqw]">
          <span class="h-[2.4cqw] w-[10cqw] rounded-full bg-slate-200"></span>
          <span class="h-[2.4cqw] w-[10cqw] rounded-full bg-[#0b3a6e]"></span>
          <span class="h-[2.4cqw] w-[10cqw] rounded-full bg-slate-200"></span>
        </div>
        <div class="mt-[2.4cqw] flex justify-center">
          <span class="h-[1.2cqw] w-[28cqw] rounded-full bg-slate-900/70"></span>
        </div>
      </div>
        </x-landing.download.phone-frame>

        {{-- HP depan: beranda anggota --}}
        <x-landing.download.phone-frame
          side="left"
          class="absolute bottom-[1.5%] left-[3%] z-20 h-[92%] [transform:perspective(1400px)_rotateY(9deg)] lg:left-[26%]">
      <div class="bg-[#0b3a6e] px-[6cqw] pb-[14cqw] pt-[12.5cqw]">
        <p class="text-[4.2cqw] text-slate-200">Selamat datang,</p>
        <p class="mt-[0.6cqw] text-[7.6cqw] font-bold leading-none text-white">Anggota KPRI</p>
      </div>

      <div class="-mt-[10cqw] px-[4.5cqw]">
        <div class="rounded-[5cqw] bg-gradient-to-br from-[#c9a227] to-[#e8d48b] p-[4.5cqw] text-[#072845] shadow-[0_8px_16px_rgba(7,40,69,0.3)]">
          <div class="flex items-center justify-between">
            <p class="text-[3.6cqw] font-semibold uppercase tracking-wide">Total simpanan</p>
            <span class="rounded-full bg-[#072845] px-[2.4cqw] py-[0.6cqw] text-[3cqw] font-semibold text-[#e8d48b]">Aktif</span>
          </div>
          <p class="mt-[1.6cqw] text-[9cqw] font-extrabold leading-none tracking-tight">Rp 12.450.000</p>
          <p class="mt-[2cqw] text-[3.2cqw] font-medium opacity-80">Contoh tampilan</p>
        </div>
      </div>

      <div class="mt-[4.5cqw] px-[4.5cqw]">
        <div class="divide-y divide-slate-100 rounded-[4cqw] bg-white px-[4cqw] shadow-sm ring-1 ring-slate-200">
          @foreach([['Simpanan Pokok', 'Rp 500.000'], ['Simpanan Wajib', 'Rp 6.450.000'], ['Simpanan Sukarela', 'Rp 5.500.000']] as [$label, $value])
          <div class="flex items-center justify-between py-[2.8cqw]">
            <span class="text-[3.6cqw] text-slate-500">{{ $label }}</span>
            <span class="text-[3.8cqw] font-bold text-[#0b3a6e]">{{ $value }}</span>
          </div>
          @endforeach
        </div>
      </div>

      <div class="mt-[4.5cqw] grid grid-cols-4 gap-[2cqw] px-[4.5cqw] text-center">
        @foreach(['Simpanan', 'Pinjaman', 'Berita', 'Bantuan'] as $menu)
        <div>
          <div class="mx-auto flex aspect-square w-full items-center justify-center rounded-[3.4cqw] bg-[#0b3a6e]/10">
            <span class="h-[4.4cqw] w-[4.4cqw] rounded-[1.2cqw] bg-[#0b3a6e]"></span>
          </div>
          <p class="mt-[1.2cqw] text-[3.2cqw] font-medium text-slate-600">{{ $menu }}</p>
        </div>
        @endforeach
      </div>

      <div class="mt-[4.5cqw] px-[4.5cqw]">
        <p class="text-[3.8cqw] font-bold text-[#0b3a6e]">Pengajuan pinjaman</p>
        <div class="mt-[2cqw] rounded-[4cqw] bg-white p-[3.5cqw] shadow-sm ring-1 ring-slate-200">
          <div class="flex items-center gap-[1.4cqw]">
            <span class="h-[1.6cqw] flex-1 rounded-full bg-[#c9a227]"></span>
            <span class="h-[1.6cqw] flex-1 rounded-full bg-[#c9a227]"></span>
            <span class="h-[1.6cqw] flex-1 rounded-full bg-slate-200"></span>
          </div>
          <p class="mt-[2cqw] text-[3.6cqw] font-semibold text-slate-800">Sedang diverifikasi pengurus</p>
        </div>
      </div>

      <div class="mt-[4.5cqw] px-[4.5cqw]">
        <p class="text-[3.8cqw] font-bold text-[#0b3a6e]">Aktivitas terakhir</p>
        <div class="mt-[2cqw] flex items-center gap-[3cqw] rounded-[4cqw] bg-white p-[3cqw] shadow-sm ring-1 ring-slate-200">
          <span class="flex h-[8cqw] w-[8cqw] shrink-0 items-center justify-center rounded-full bg-emerald-100">
            <svg class="h-[4.4cqw] w-[4.4cqw] text-emerald-600" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
          </span>
          <div class="min-w-0">
            <p class="text-[3.6cqw] font-semibold leading-tight text-slate-800">Simpanan wajib tercatat</p>
            <p class="mt-[0.6cqw] text-[3cqw] text-slate-500">Bulan ini</p>
          </div>
        </div>
      </div>

      <div class="absolute inset-x-0 bottom-0 bg-white/95 pb-[2.4cqw] pt-[2.2cqw] shadow-[0_-1px_0_rgba(15,23,42,0.06)]">
        <div class="flex items-center justify-around px-[4cqw]">
          <span class="h-[2.4cqw] w-[10cqw] rounded-full bg-[#0b3a6e]"></span>
          <span class="h-[2.4cqw] w-[10cqw] rounded-full bg-slate-200"></span>
          <span class="h-[2.4cqw] w-[10cqw] rounded-full bg-slate-200"></span>
        </div>
        <div class="mt-[2.4cqw] flex justify-center">
          <span class="h-[1.2cqw] w-[28cqw] rounded-full bg-slate-900/70"></span>
        </div>
      </div>
        </x-landing.download.phone-frame>
      </div>
    </div>
  </div>
</section>
