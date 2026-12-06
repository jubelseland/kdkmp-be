@extends('layouts.app')

@section('title', 'Kontak - KPRI KORPRI Banten')
@section('meta_description', 'Hubungi sekretariat KPRI KORPRI Banten via WhatsApp dan kanal resmi untuk layanan anggota ASN.')

@section('content')
@php
$field = 'mt-2 block w-full rounded-lg border border-[#b9cfea] bg-white px-4 py-3 text-lg text-slate-900 placeholder:text-slate-500 focus:border-[#0b3a6e] focus:outline-2 focus:outline-offset-2 focus:outline-[#c9a227]';
$statuses = [
    ['Calon anggota', 'Ingin mendaftar atau menanyakan syarat keanggotaan.'],
    ['Anggota', 'Menanyakan simpanan, pinjaman, atau layanan lain.'],
];
@endphp

<section class="relative isolate overflow-hidden bg-[#eaf1f9] pb-16 pt-28 sm:pb-24 sm:pt-32">
  <img src="{{ asset('assets/images/ornamen-korpri.webp') }}" alt="" width="1000" height="989" loading="lazy"
    class="pointer-events-none absolute -z-10 max-w-none -left-32 bottom-0 w-[32rem] rotate-180 opacity-[0.13]" aria-hidden="true">

  <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
    <div data-reveal class="grid overflow-hidden rounded-3xl bg-white ring-1 ring-[#cfdced] lg:grid-cols-2">
      {{-- Formulir --}}
      <div class="p-6 sm:p-10 lg:p-14">
        <h1 class="text-balance text-4xl font-bold tracking-tight text-[#0b3a6e] sm:text-5xl sm:leading-[1.1]">
          Hubungi <span class="scribble">pengurus</span> kami
        </h1>
        <p class="mt-5 text-lg leading-8 text-slate-700">
          Tulis pertanyaan Anda. Pesan akan terbuka di WhatsApp dan langsung dikirim ke sekretariat KPRI KORPRI Banten.
        </p>

        <form x-data="contactForm('6281188092890')" @submit.prevent="send($event.target)" class="mt-8 space-y-5">
          <div>
            <label for="nama" class="text-base font-semibold text-slate-900">Nama lengkap</label>
            <input id="nama" name="nama" type="text" required autocomplete="name" placeholder="Nama sesuai KTP" class="{{ $field }}">
          </div>
          <div>
            <label for="instansi" class="text-base font-semibold text-slate-900">Instansi / unit kerja</label>
            <input id="instansi" name="instansi" type="text" required placeholder="Contoh: Dinas Pendidikan dan Kebudayaan" class="{{ $field }}">
          </div>
          <div>
            <label for="telepon" class="text-base font-semibold text-slate-900">Nomor WhatsApp</label>
            <input id="telepon" name="telepon" type="tel" required inputmode="tel" autocomplete="tel" placeholder="08xx-xxxx-xxxx" class="{{ $field }}">
          </div>

          <fieldset>
            <legend class="text-base font-semibold text-slate-900">Anda adalah</legend>
            <div class="mt-2 space-y-3">
              @foreach($statuses as [$label, $hint])
              <label class="flex cursor-pointer items-start gap-4 rounded-xl p-4 ring-1 ring-[#b9cfea] transition has-[:checked]:bg-[#eaf1f9] has-[:checked]:ring-2 has-[:checked]:ring-[#0b3a6e] has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-[#c9a227]">
                <input type="radio" name="status" value="{{ $label }}" required @checked($loop->first) class="mt-1.5 size-5 accent-[#0b3a6e]">
                <span>
                  <span class="block text-lg font-bold text-[#0b3a6e]">{{ $label }}</span>
                  <span class="mt-0.5 block text-base leading-6 text-slate-700">{{ $hint }}</span>
                </span>
              </label>
              @endforeach
            </div>
          </fieldset>

          <div>
            <label for="pesan" class="text-base font-semibold text-slate-900">Pesan <span class="font-normal text-slate-600">(boleh dikosongkan)</span></label>
            <textarea id="pesan" name="pesan" rows="4" placeholder="Tulis pertanyaan Anda di sini" class="{{ $field }}"></textarea>
          </div>

          <button type="submit"
            class="inline-flex h-14 w-full items-center justify-center rounded-md bg-[#c9a227] px-6 text-lg font-semibold text-[#072845] transition hover:bg-[#e8d48b] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0b3a6e]">
            Kirim lewat WhatsApp
          </button>
          <p class="text-center text-base text-slate-700">
            Atau daftar langsung:
            <a href="{{ route('register') }}" class="font-semibold text-[#1a5fad] underline underline-offset-4 hover:text-[#0b3a6e]">Daftar Anggota</a>
          </p>
        </form>
      </div>

      {{-- Kanal resmi --}}
      <aside class="relative isolate flex flex-col overflow-hidden bg-[#0b3a6e] text-white">
        <img src="{{ asset('assets/images/ornamen-korpri.webp') }}" alt="" width="1000" height="989" loading="lazy"
          class="pointer-events-none absolute -bottom-24 -right-24 -z-10 w-[34rem] max-w-none opacity-60" aria-hidden="true">

        <div class="flex-1 p-6 sm:p-10 lg:p-14">
          <h2 class="text-3xl font-bold tracking-tight">Kanal resmi sekretariat</h2>
          <p class="mt-3 text-lg leading-8 text-slate-100">Pilih cara yang paling nyaman. Pengurus akan membalas pada jam kerja.</p>

          <dl class="mt-10 divide-y divide-white/20 border-y border-white/20">
            <div class="py-5">
              <dt class="text-base font-semibold text-[#e8d48b]">WhatsApp</dt>
              <dd class="mt-1">
                <a href="https://wa.me/6281188092890" target="_blank" rel="noopener noreferrer" class="text-2xl font-bold hover:underline">0811-8809-2890</a>
              </dd>
            </div>
            <div class="py-5">
              <dt class="text-base font-semibold text-[#e8d48b]">Telepon</dt>
              <dd class="mt-1">
                <a href="tel:+622547823993" class="text-2xl font-bold hover:underline">(0254) 7823993</a>
              </dd>
            </div>
            <div class="py-5">
              <dt class="text-base font-semibold text-[#e8d48b]">Alamat</dt>
              <dd class="mt-1 text-lg leading-8">
                <address class="not-italic">
                  Gedung DP KORPRI Provinsi Banten<br>
                  Jl. Raya Petir, Kelurahan Cilaku, Kecamatan Curug, Kota Serang, Banten 42171
                </address>
                <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode('Gedung KORPRI Provinsi Banten, Jl. Raya Petir, Cilaku, Curug, Kota Serang') }}"
                  target="_blank" rel="noopener noreferrer"
                  class="mt-3 inline-flex font-semibold text-[#e8d48b] underline underline-offset-4 hover:text-white">
                  Buka di aplikasi Google Maps
                </a>
              </dd>
            </div>
          </dl>

          <iframe title="Peta lokasi Gedung KORPRI Provinsi Banten" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"
            src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d264779.98814912076!2d105.87453659453126!3d-6.16537629999999!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x2e421fe7c59de47f%3A0x368260c14d9ec1a!2sGedung%20KORPRI%20Provinsi%20Banten!5e1!3m2!1sid!2sid!4v1796558076805!5m2!1sid!2sid"
            class="mt-8 h-72 w-full rounded-xl border-0 sm:h-80"></iframe>
        </div>

        <x-landing.ornament.batik-band variant="3" class="h-16 shrink-0 sm:h-20" />
      </aside>
    </div>
  </div>
</section>
@endsection
