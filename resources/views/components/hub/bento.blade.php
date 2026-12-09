{{-- Bento grid: kartu dengan sorotan mengikuti kursor (pola Aceternity/Magic UI), animasi murni CSS + Alpine --}}
@php
  $card = 'group relative overflow-hidden rounded-3xl bg-white p-6 ring-1 ring-sky-100 transition-shadow duration-300 hover:shadow-xl hover:shadow-sky-900/10';
@endphp
<section id="tentang" class="relative isolate scroll-mt-24 bg-[#eaf3fd] px-4 py-24 sm:py-32" aria-labelledby="tentang-h">
  <div class="pointer-events-none absolute inset-x-0 top-0 -z-10 h-28 bg-gradient-to-b from-white to-transparent" aria-hidden="true"></div>
  <div class="pointer-events-none absolute inset-x-0 bottom-0 -z-10 h-28 bg-gradient-to-t from-white to-transparent" aria-hidden="true"></div>
  <div class="mx-auto max-w-6xl">
    <h2 id="tentang-h" data-reveal data-reveal-delay="60" class=" max-w-3xl text-3xl font-extrabold leading-tight text-[#1d54a0] sm:text-5xl">Semua kebutuhan koperasi, satu platform</h2>
    <p data-reveal data-reveal-delay="120" class="mt-4 max-w-2xl text-lg leading-8 text-slate-600">Koperasi Hub menghubungkan koperasi desa, kelurahan, dan umum. Pengurus mengelola, anggota memantau, masyarakat melihat.</p>

    <div class="mt-12 grid auto-rows-[minmax(15rem,auto)] gap-4 md:grid-cols-6">
      {{-- Keanggotaan --}}
      <div data-reveal x-data="{x:0,y:0}" @mousemove="x=$event.offsetX;y=$event.offsetY" class="{{ $card }} md:col-span-4">
        <div class="pointer-events-none absolute inset-0 opacity-0 transition-opacity duration-300 group-hover:opacity-100" :style="`background:radial-gradient(320px circle at ${x}px ${y}px, rgba(59,143,230,.16), transparent 70%)`"></div>
        <h3 class="text-xl font-bold text-[#1d54a0]">Keanggotaan yang tertib</h3>
        <p class="mt-2 max-w-md text-base leading-7 text-slate-600">Pendaftaran, data, dokumen, dan kartu anggota tercatat rapi dan bisa diverifikasi.</p>
        <div class="mt-6 flex items-center" aria-hidden="true">
          @foreach(['#2872c8','#3b8fe6','#f5b800','#e5392f','#6db3f3','#1d54a0','#f59e0b'] as $c)
            <span class="-ml-2 flex size-11 items-center justify-center rounded-full border-2 border-white text-sm font-bold text-white first:ml-0 transition-transform duration-300 group-hover:-translate-y-1" style="background:{{ $c }}; transition-delay: {{ $loop->index * 30 }}ms">{{ chr(65 + $loop->index * 3 % 26) }}</span>
          @endforeach
          <span class="ml-3 rounded-full bg-sky-100 px-3 py-1 text-sm font-semibold text-[#2872c8]">+ ribuan anggota</span>
        </div>
      </div>

      {{-- Aplikasi mobile (tinggi dua baris) --}}
      <div data-reveal data-reveal-delay="80" x-data="{x:0,y:0}" @mousemove="x=$event.offsetX;y=$event.offsetY" class="{{ $card }} flex flex-col bg-gradient-to-b from-[#3b8fe6] to-[#2872c8] text-white md:col-span-2 md:row-span-2 pb-0">
        <div class="pointer-events-none absolute inset-0 opacity-0 transition-opacity duration-300 group-hover:opacity-100" :style="`background:radial-gradient(280px circle at ${x}px ${y}px, rgba(255,255,255,.22), transparent 70%)`"></div>
        <h3 class="relative text-xl font-bold">Aplikasi di genggaman</h3>
        <p class="relative mt-2 text-base leading-7 text-white">Anggota cek simpanan, ajukan pinjaman, dan baca pengumuman dari ponsel.</p>
        <div class="relative -mx-6 mt-6 h-[21rem] min-h-[21rem] shrink-0 md:flex-1" aria-hidden="true">
          <x-landing.download.phone-frame plain side="right" class="absolute -left-4 top-10 z-0 w-[8.5rem] -rotate-6 transition-transform duration-500 group-hover:-translate-x-1 group-hover:-rotate-[8deg]">@include('components.hub.phones.loan')</x-landing.download.phone-frame>
          <x-landing.download.phone-frame plain side="left" class="absolute left-1/2 top-2 z-10 w-[10rem] -translate-x-1/2 transition-transform duration-500 group-hover:-translate-y-2">@include('components.hub.phones.home')</x-landing.download.phone-frame>
          <x-landing.download.phone-frame plain side="right" class="absolute -right-4 top-10 z-0 w-[8.5rem] rotate-6 transition-transform duration-500 group-hover:translate-x-1 group-hover:rotate-[8deg]">@include('components.hub.phones.news')</x-landing.download.phone-frame>
        </div>
      </div>

      {{-- Simpan pinjam --}}
      <div data-reveal x-data="{x:0,y:0}" @mousemove="x=$event.offsetX;y=$event.offsetY" class="{{ $card }} md:col-span-2">
        <div class="pointer-events-none absolute inset-0 opacity-0 transition-opacity duration-300 group-hover:opacity-100" :style="`background:radial-gradient(260px circle at ${x}px ${y}px, rgba(59,143,230,.16), transparent 70%)`"></div>
        <h3 class="relative text-xl font-bold text-[#1d54a0]">Simpan pinjam transparan</h3>
        <p class="relative mt-2 text-base leading-7 text-slate-600">Simpanan, pinjaman, dan jadwal angsuran jelas.</p>
        <div class="relative mt-5 space-y-3" aria-hidden="true">
          @foreach([['Simpanan pokok', 90], ['Simpanan wajib', 68], ['Angsuran lunas', 45]] as [$l, $w])
            <div><div class="flex justify-between text-xs font-semibold text-slate-500"><span>{{ $l }}</span><span>{{ $w }}%</span></div>
            <div class="mt-1 h-2 rounded-full bg-sky-100"><div class="h-2 w-0 rounded-full bg-gradient-to-r from-[#2872c8] to-[#6db3f3] transition-[width] duration-1000 group-hover:w-[var(--w)]" style="--w: {{ $w }}%; width: {{ $w * 0.55 }}%"></div></div></div>
          @endforeach
        </div>
      </div>

      {{-- Usaha dan kasir --}}
      <div data-reveal data-reveal-delay="80" x-data="{x:0,y:0}" @mousemove="x=$event.offsetX;y=$event.offsetY" class="{{ $card }} md:col-span-2">
        <div class="pointer-events-none absolute inset-0 opacity-0 transition-opacity duration-300 group-hover:opacity-100" :style="`background:radial-gradient(260px circle at ${x}px ${y}px, rgba(59,143,230,.16), transparent 70%)`"></div>
        <h3 class="relative text-xl font-bold text-[#1d54a0]">Usaha &amp; kasir</h3>
        <p class="relative mt-2 text-base leading-7 text-slate-600">Unit usaha, stok, dan penjualan harian lewat kasir.</p>
        <div class="relative mt-5 rotate-1 rounded-xl bg-[#dcebfb] p-3 text-xs text-slate-700 ring-1 ring-sky-200 transition-transform duration-300 group-hover:rotate-0" aria-hidden="true">
          @foreach([['Beras 5 kg', '68.000'], ['Minyak 2 L', '36.000'], ['Gula 1 kg', '17.500']] as [$n, $p])
            <div class="flex justify-between py-1"><span>{{ $n }}</span><span>{{ $p }}</span></div>
          @endforeach
          <div class="mt-1 flex justify-between border-t border-dashed border-[#6db3f3] pt-2 font-bold text-[#1d54a0]"><span>Total</span><span>Rp 121.500</span></div>
        </div>
      </div>

      {{-- Laporan dan SHU --}}
      <div data-reveal x-data="{x:0,y:0}" @mousemove="x=$event.offsetX;y=$event.offsetY" class="{{ $card }} md:col-span-2">
        <div class="pointer-events-none absolute inset-0 opacity-0 transition-opacity duration-300 group-hover:opacity-100" :style="`background:radial-gradient(260px circle at ${x}px ${y}px, rgba(59,143,230,.16), transparent 70%)`"></div>
        <h3 class="relative text-xl font-bold text-[#1d54a0]">Laporan &amp; SHU</h3>
        <p class="relative mt-2 text-base leading-7 text-slate-600">Buku besar dan pembagian SHU terhitung otomatis.</p>
        <div class="relative mt-5">
          <x-hub.donut compact label="Komposisi pembagian SHU" unit="Contoh" :segments="[
            ['label' => 'Jasa simpanan', 'value' => 45, 'color' => '#2872c8'],
            ['label' => 'Jasa usaha', 'value' => 30, 'color' => '#6db3f3'],
            ['label' => 'Cadangan', 'value' => 25, 'color' => '#f5b800'],
          ]" />
        </div>
      </div>

      {{-- Grafik pertumbuhan anggota --}}
      <div data-reveal data-reveal-delay="80" class="{{ $card }} md:col-span-4">
        <h3 class="text-xl font-bold text-[#1d54a0]">Pertumbuhan anggota</h3>
        <p class="mt-1 text-base leading-7 text-slate-600">Arahkan kursor atau sentuh grafik untuk melihat angka tiap bulan.</p>
        <div class="mt-4"><x-hub.growth-chart :data="\App\Support\HubLanding::memberGrowth()" :heading="false" /></div>
      </div>
    </div>
  </div>
</section>
